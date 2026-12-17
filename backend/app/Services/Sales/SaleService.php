<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\Location;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Models\StockLot;
use App\Models\StoreSetting;
use App\Models\Terminal;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Support\Money;
use App\Support\Tx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Sales and returns (pos-domain → sales-payments, money-tax, ph-compliance).
 *
 * complete(): ONE transaction: the terminal row locked (gap-free invoice number + grand total), an open
 * shift required, amounts computed by SaleCalculator from the products' CURRENT prices (the register's
 * totals are a preview, never trusted), payments checked (only cash may exceed what's owed), lines
 * snapshotted, stock moved (may go negative), loyalty points updated, a held ticket removed.
 * The id is the register's ULID: a retry with the same id returns the sale already written.
 *
 * void(): a status, only while the sale's shift is open and before any return; stock goes back (VOD
 * document) and points are undone. Amounts and the number stay (BIR journal).
 *
 * createReturn(): a new document against the sale; each line refunds its slice of what was paid for
 * it (the last slice takes the remainder, so returns never refund more than was paid).
 */
class SaleService
{
    public function __construct(private readonly InventoryService $inventory) {}

    // ── reading ──────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $filters  search?, type?, status?, terminal_id?, location_id?, user_id?, customer_id?, shift_id?, date_from?, date_to?
     * @return Builder<Sale>
     */
    public function query(array $filters): Builder
    {
        return Sale::query()
            ->with(['terminal:id,code,name', 'user:id,name', 'customer:id,code,name'])
            ->withCount('lines')
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")
                ->orWhere('statutory_name', 'like', "%{$s}%")->orWhere('statutory_id_no', $s)))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['statutory'] ?? null, fn ($q) => $q->whereNotNull('statutory_type'))
            ->when($filters['terminal_id'] ?? null, fn ($q, $id) => $q->where('terminal_id', $id))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['shift_id'] ?? null, fn ($q, $id) => $q->where('shift_id', $id))
            ->when($filters['date_from'] ?? null, fn ($q, $d) => $q->where('completed_at', '>=', LocalDay::start($d)))
            ->when($filters['date_to'] ?? null, fn ($q, $d) => $q->where('completed_at', '<', LocalDay::end($d)))
            ->orderByDesc('completed_at')->orderByDesc('number');
    }

    public function load(Sale $sale): Sale
    {
        return $sale->load([
            'lines' => fn ($q) => $q->orderBy('id'), 'payments' => fn ($q) => $q->orderBy('id'),
            'terminal:id,code,name,machine_id,serial_no,ptu_number', 'location:id,code,name,address', 'user:id,name', 'approver:id,name',
            'voider:id,name', 'customer:id,code,name,tin,address,points', 'original:id,number,completed_at',
            'returns' => fn ($q) => $q->select('id', 'number', 'original_sale_id', 'total', 'completed_at')->orderBy('completed_at'),
        ]);
    }

    // ── completing a sale ────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data  id, terminal_id, customer_id?, discount_pct?, statutory?{type,id_no,name},
     *                                      lines[{product_id, quantity}], payments[{method, amount, reference?}], note?, held_sale_id?
     */
    public function complete(array $data, User $user): Sale
    {
        if ($existing = Sale::find($data['id'])) {
            return $this->load($existing);   // the register retried: same id = same sale
        }

        return Tx::run(function () use ($data, $user) {
            $settings = StoreSetting::current();
            $terminal = Terminal::lockForUpdate()->findOrFail($data['terminal_id']);
            if ($existing = Sale::find($data['id'])) {
                return $this->load($existing);
            }
            $this->usableTerminal($terminal);
            $shift = $this->openShift($terminal);

            $pct = (string) ($data['discount_pct'] ?? '0');
            $approver = null;
            if (bccomp($pct, bcdiv((string) $settings->max_discount_bp, '100', 2), 2) > 0) {
                $approver = ManagerOverride::approve($data['override_pin'] ?? null, 'sale-discount-override', $user,
                    'A discount above '.($settings->max_discount_bp / 100).'%');
            }

            // the products as they are now: price, tax class and eligibility come from the catalog
            $products = Product::whereIn('id', collect($data['lines'])->pluck('product_id'))
                ->with(['modifierGroups.modifiers', 'units'])->withCount(['variants' => fn ($q) => $q->where('active', true)])->get()->keyBy('id');
            $lines = [];
            foreach ($data['lines'] as $line) {
                $product = $products[$line['product_id']] ?? null;
                if (! $product || ! $product->active) {
                    throw new BusinessRuleException(($product->name ?? 'A product').' is not for sale.');
                }
                if ($product->variants_count > 0) {
                    throw new BusinessRuleException("Choose a variant of {$product->name}.");
                }
                $modifiers = $this->chosenModifiers($product, $line['modifier_ids'] ?? []);
                // a selling unit (pack, box): its price; stock moves quantity × its factor in the base unit
                $unit = null;
                if (! empty($line['unit_id'])) {
                    $unit = $product->units->firstWhere('id', (int) $line['unit_id']);
                    if (! $unit || ! $unit->active) {
                        throw new BusinessRuleException("That unit of {$product->name} is not for sale.");
                    }
                }
                $lines[] = ['product' => $product, 'unit' => $unit, 'price' => ($unit ? $unit->priceFrom($product->price) : $product->price) + array_sum(array_column($modifiers, 'price')),
                    'modifiers' => $modifiers ?: null, 'quantity' => (string) $line['quantity'], 'serials' => $line['serials'] ?? [],
                    'tax_class' => $product->tax_class, 'sc_pwd_eligible' => $product->sc_pwd_eligible];
            }

            $statutory = $data['statutory'] ?? null;
            if ($statutory && ! collect($lines)->contains('sc_pwd_eligible', true)) {
                throw new BusinessRuleException('No item on this sale qualifies for the senior / PWD discount.');
            }

            $calc = SaleCalculator::compute($lines, $pct, (bool) $statutory, $settings->only(['vat_registered', 'vat_rate_bp', 'sc_pwd_discount_bp']));
            $totals = $calc['totals'];
            $customer = ! empty($data['customer_id']) ? Customer::lockForUpdate()->findOrFail($data['customer_id']) : null;
            [$payments, $paid, $change, $pointsRedeemed] = $this->checkPayments($data['payments'], $totals['total'], $customer, $settings);

            $pointsEarned = 0;
            if ($customer && $settings->loyalty_enabled && $settings->points_earn_per > 0) {
                $pointsEarned = intdiv($totals['total'] - $pointsRedeemed * $settings->point_value, $settings->points_earn_per);
            }

            $number = $terminal->code.'-'.str_pad((string) $terminal->next_invoice_no, 8, '0', STR_PAD_LEFT);
            $terminal->next_invoice_no++;
            $terminal->grand_total += $totals['total'];
            $terminal->save();

            $sale = Sale::create($totals + [
                'id' => $data['id'], 'number' => $number, 'type' => 'sale',
                'terminal_id' => $terminal->id, 'location_id' => $terminal->location_id, 'shift_id' => $shift->id,
                'user_id' => $user->id, 'approved_by' => $approver && $approver->id !== $user->id ? $approver->id : null,
                'customer_id' => $customer?->id, 'status' => 'completed',
                'vat_registered' => $settings->vat_registered, 'discount_pct' => $pct,
                'issuer' => $settings->issuerFor(Location::find($terminal->location_id)),
                'statutory_type' => $statutory['type'] ?? null, 'statutory_id_no' => $statutory['id_no'] ?? null,
                'statutory_name' => $statutory['name'] ?? null,
                'paid_amount' => $paid, 'change_amount' => $change,
                'points_earned' => $pointsEarned, 'points_redeemed' => $pointsRedeemed,
                'note' => $data['note'] ?? null, 'completed_at' => now(),
            ]);

            $out = $saleLines = [];
            foreach ($lines as $i => $l) {
                $p = $l['product'];
                $saleLines[$i] = SaleLine::create($calc['lines'][$i] + [
                    'sale_id' => $sale->id, 'product_id' => $p->id, 'sku' => $p->sku, 'name' => $p->name,
                    'unit' => $l['unit']?->name ?? $p->unit, 'unit_id' => $l['unit']?->id, 'unit_factor' => $l['unit'] ? (string) $l['unit']->factor : '1',
                    'tax_class' => $p->tax_class, 'sc_pwd_eligible' => $p->sc_pwd_eligible, 'price' => $l['price'],
                    'modifiers' => $l['modifiers'], 'quantity' => $l['quantity'],
                ]);
                $out[$i] = ['product_id' => $p->id, 'quantity' => bcmul(self::base($l['quantity'], $l['unit'] ? (string) $l['unit']->factor : '1'), '-1', 3), 'track' => ['serials' => $l['serials']], 'sale_line_id' => $saleLines[$i]->id];
            }
            foreach ($payments as $payment) {
                SalePayment::create($payment + ['sale_id' => $sale->id]);
            }

            [$doc, $pieces] = $this->inventory->postLines('sale', $terminal->location_id, $user->id, $out, ['sale_id' => $sale->id, 'reference' => $number]);
            $this->keepAllocations($saleLines, $pieces);
            if ($doc) {
                $sale->update(['stock_document_id' => $doc->id]);
            }
            if ($customer && ($pointsEarned || $pointsRedeemed)) {
                $customer->forceFill(['points' => $customer->points + $pointsEarned - $pointsRedeemed])->save();   // points: not mass-assignable
            }
            if (! empty($data['held_sale_id'])) {
                HeldSale::whereKey($data['held_sale_id'])->delete();
            }

            return $this->load($sale);
        });
    }

    /**
     * Tenders → payment rows. Card / e-wallet / points can't exceed what's still owed; cash may (the
     * excess is the change, taken off the last cash tender). Points: whole points, enough on the card.
     *
     * @param  array<int, array{method:string, amount:int, reference?:string|null}>  $tenders
     * @return array{0: array<int, array<string, mixed>>, 1: int, 2: int, 3: int}
     */
    private function checkPayments(array $tenders, int $total, ?Customer $customer, StoreSetting $settings): array
    {
        $rows = [];
        $owed = $total;
        $points = 0;
        foreach ($tenders as $t) {
            $amount = (int) $t['amount'];
            if ($t['method'] !== 'cash' && $amount > $owed) {
                throw new BusinessRuleException('Only cash can be more than the balance due.');
            }
            if ($t['method'] === 'points') {
                if (! $customer || ! $settings->loyalty_enabled) {
                    throw new BusinessRuleException('Points need a customer on the sale (and loyalty switched on).');
                }
                if ($settings->point_value <= 0 || $amount % $settings->point_value !== 0) {
                    throw new BusinessRuleException('Points pay in whole points.');
                }
                $points += intdiv($amount, $settings->point_value);
                if ($points > $customer->points) {
                    throw new BusinessRuleException("{$customer->name} has {$customer->points} points.");
                }
            }
            $rows[] = ['method' => $t['method'], 'provider' => $t['method'] === 'ewallet' ? ($t['provider'] ?? null) : null, 'amount' => $amount,
                'tendered' => $t['method'] === 'cash' ? $amount : null, 'reference' => $t['reference'] ?? null];
            $owed = max(0, $owed - $amount);
        }

        $paid = array_sum(array_column($rows, 'amount'));
        if ($paid < $total) {
            throw new BusinessRuleException('The payments don\'t cover the total.');
        }
        $change = $paid - $total;
        // the change comes out of the cash: the last cash tender's applied amount shrinks by it
        for ($i = count($rows) - 1, $left = $change; $i >= 0 && $left > 0; $i--) {
            if ($rows[$i]['method'] === 'cash') {
                $take = min($left, $rows[$i]['amount']);
                $rows[$i]['amount'] -= $take;
                $left -= $take;
            }
        }

        return [$rows, $paid, $change, $points];
    }

    // ── void ─────────────────────────────────────────────────────

    public function void(Sale $sale, string $reason, User $user): Sale
    {
        return Tx::run(function () use ($sale, $reason, $user) {
            $sale = Sale::lockForUpdate()->findOrFail($sale->id);
            if ($sale->isReturn()) {
                throw new BusinessRuleException('A return can\'t be voided.');
            }
            if ($sale->status === 'voided') {
                throw new BusinessRuleException("{$sale->number} is already voided.");
            }
            if (! $sale->shift_id || ! Shift::whereKey($sale->shift_id)->where('status', 'open')->exists()) {
                throw new BusinessRuleException('Only a sale of a shift that is still open can be voided: make a return instead.');
            }
            if ($sale->returns()->exists()) {
                throw new BusinessRuleException('Items of this sale were returned: it can\'t be voided.');
            }

            // lock order as in complete() and createReturn(): customer, then stock levels (no deadlock cycle)
            if ($sale->customer_id && ($sale->points_earned || $sale->points_redeemed)) {
                $customer = Customer::lockForUpdate()->find($sale->customer_id);
                $customer?->forceFill(['points' => $customer->points - $sale->points_earned + $sale->points_redeemed])->save();
            }

            $back = [];
            foreach ($sale->lines as $line) {
                $back[] = ['product_id' => $line->product_id, 'quantity' => self::base((string) $line->quantity, (string) $line->unit_factor),
                    'track' => ['serials' => $line->serials ?? [], 'lots' => $line->lots ?? []]];
            }
            $this->inventory->postSystem('void', $sale->location_id, $user->id, $back, ['sale_id' => $sale->id, 'reference' => $sale->number, 'note' => $reason]);

            $sale->update(['status' => 'voided', 'voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason]);
            activity('Sales')->event('voided')->withProperties(['sale_id' => $sale->id, 'number' => $sale->number, 'total' => $sale->total, 'reason' => $reason])
                ->log("Voided sale {$sale->number}: {$reason}");

            return $this->load($sale);
        });
    }

    // ── returns ──────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data  id, terminal_id, reason, refund_method, reference?, lines[{sale_line_id, quantity, restock}]
     */
    public function createReturn(Sale $original, array $data, User $user): Sale
    {
        if ($existing = Sale::find($data['id'])) {
            return $this->load($existing);
        }

        return Tx::run(function () use ($original, $data, $user) {
            $approver = ManagerOverride::approve($data['override_pin'] ?? null, 'sale-return', $user, 'A return');
            $original = Sale::lockForUpdate()->findOrFail($original->id);
            if ($original->isReturn() || $original->status !== 'completed') {
                throw new BusinessRuleException('Only a completed sale can take a return.');
            }
            $terminal = Terminal::lockForUpdate()->findOrFail($data['terminal_id']);
            $this->usableTerminal($terminal);
            $shift = $this->openShift($terminal);

            $soldLines = SaleLine::where('sale_id', $original->id)->lockForUpdate()->get()->keyBy('id');
            $amountFields = ['gross', 'discount_amount', 'statutory_discount', 'vat_exemption', 'vat_amount', 'net_total'];
            $rows = $kinds = [];
            $back = [];
            foreach ($data['lines'] as $i => $req) {
                $sold = $soldLines[$req['sale_line_id']] ?? throw new BusinessRuleException('A line is not on this sale.');
                $qty = (string) $req['quantity'];
                $left = bcsub((string) $sold->quantity, (string) $sold->returned_quantity, 3);
                if (bccomp($qty, '0', 3) <= 0 || bccomp($qty, $left, 3) > 0) {
                    throw new BusinessRuleException("Only {$this->qty($left)} of {$sold->name} can be returned.");
                }

                $amounts = [];
                if (bccomp($qty, $left, 3) === 0) {
                    // the last of the line: what was paid less what earlier returns refunded
                    $before = SaleLine::where('original_line_id', $sold->id)->selectRaw(implode(', ', array_map(fn ($f) => "COALESCE(SUM({$f}), 0) as {$f}", $amountFields)))->first();
                    foreach ($amountFields as $f) {
                        $amounts[$f] = $sold->{$f} - (int) $before->{$f};
                    }
                } else {
                    foreach ($amountFields as $f) {
                        $amounts[$f] = Money::mulDiv($sold->{$f}, Money::thousandths($qty), Money::thousandths((string) $sold->quantity));
                    }
                }
                $serials = $this->returnedSerials($sold, $qty, $req['serials'] ?? []);
                $lots = $sold->lots ? $this->lotsBack($sold, $qty) : [];
                $rows[$i] = ['sold' => $sold, 'quantity' => $qty, 'restock' => (bool) ($req['restock'] ?? true), 'amounts' => $amounts,
                    'serials' => $serials, 'lots' => $lots];
                $kinds[$i] = ['tax_class' => $sold->tax_class, 'statutory' => $original->statutory_type !== null && $sold->sc_pwd_eligible];
                $sold->update(['returned_quantity' => bcadd((string) $sold->returned_quantity, $qty, 3)]);
                if ($rows[$i]['restock']) {
                    $back[] = ['product_id' => $sold->product_id, 'quantity' => self::base($qty, (string) $sold->unit_factor), 'track' => ['serials' => $serials ?? [], 'lots' => $lots]];
                }
            }

            $totals = SaleCalculator::totals(array_map(fn ($r) => $r['amounts'], $rows), $kinds, $original->vat_registered);
            $settings = StoreSetting::current();
            $customer = $original->customer_id ? Customer::lockForUpdate()->find($original->customer_id) : null;
            $pointsBack = 0;
            if ($customer && $original->points_earned > 0 && $settings->points_earn_per > 0) {
                $pointsBack = min($customer->points, intdiv($totals['total'], $settings->points_earn_per));
            }

            $number = $terminal->code.'-R'.str_pad((string) $terminal->next_return_no, 8, '0', STR_PAD_LEFT);
            $terminal->increment('next_return_no');

            $return = Sale::create($totals + [
                'id' => $data['id'], 'number' => $number, 'type' => 'return', 'original_sale_id' => $original->id,
                'terminal_id' => $terminal->id, 'location_id' => $terminal->location_id, 'shift_id' => $shift->id,
                'user_id' => $user->id, 'approved_by' => $approver->id !== $user->id ? $approver->id : null,
                'customer_id' => $original->customer_id, 'status' => 'completed',
                'vat_registered' => $original->vat_registered, 'discount_pct' => $original->discount_pct,
                // the return slip is issued by the branch where it's made, under today's registration
                'issuer' => StoreSetting::current()->issuerFor(Location::find($terminal->location_id)),
                'statutory_type' => $original->statutory_type, 'statutory_id_no' => $original->statutory_id_no,
                'statutory_name' => $original->statutory_name,
                'paid_amount' => $totals['total'], 'points_redeemed' => $pointsBack,
                'reason' => $data['reason'], 'completed_at' => now(),
            ]);
            foreach ($rows as $r) {
                $s = $r['sold'];
                SaleLine::create($r['amounts'] + [
                    'sale_id' => $return->id, 'product_id' => $s->product_id, 'original_line_id' => $s->id,
                    'sku' => $s->sku, 'name' => $s->name, 'unit' => $s->unit, 'unit_id' => $s->unit_id, 'unit_factor' => $s->unit_factor, 'tax_class' => $s->tax_class,
                    'sc_pwd_eligible' => $s->sc_pwd_eligible, 'price' => $s->price, 'modifiers' => $s->modifiers,
                    'lots' => $r['lots'] ?: null, 'serials' => $r['serials'],
                    'quantity' => $r['quantity'], 'restock' => $r['restock'],
                ]);
            }
            SalePayment::create(['sale_id' => $return->id, 'method' => $data['refund_method'], 'amount' => $totals['total'], 'reference' => $data['reference'] ?? null]);

            $doc = $this->inventory->postSystem('return', $terminal->location_id, $user->id, $back, ['sale_id' => $return->id, 'reference' => $number, 'note' => $data['reason']]);
            if ($doc) {
                $return->update(['stock_document_id' => $doc->id]);
            }
            if ($customer && $pointsBack) {
                $customer->forceFill(['points' => $customer->points - $pointsBack])->save();
            }
            activity('Sales')->event('returned')->withProperties(['sale_id' => $return->id, 'number' => $number, 'original' => $original->number, 'total' => $totals['total']])
                ->log("Return {$number} against {$original->number}: {$data['reason']}");

            return $this->load($return);
        });
    }

    // ── held tickets ─────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data  id, terminal_id, label?, payload, total
     */
    public function hold(array $data, User $user): HeldSale
    {
        $terminal = Terminal::findOrFail($data['terminal_id']);

        return HeldSale::updateOrCreate(['id' => $data['id']], [
            'location_id' => $terminal->location_id, 'terminal_id' => $terminal->id, 'user_id' => $user->id,
            'label' => $data['label'] ?? null, 'payload' => $data['payload'], 'total' => $data['total'],
        ])->load(['user:id,name', 'terminal:id,code']);
    }

    /**
     * Tickets held at the terminal's store, newest first.
     *
     * @return Collection<int, HeldSale>
     */
    public function heldAt(Terminal $terminal): Collection
    {
        return HeldSale::with(['user:id,name', 'terminal:id,code'])->where('location_id', $terminal->location_id)->orderByDesc('created_at')->get();
    }

    // ── internals ────────────────────────────────────────────────

    /**
     * Store which lots / serials each sold line took (the stock pieces of the sale document).
     *
     * @param  array<int, SaleLine>  $saleLines
     * @param  array<int|string, array<int, array{lot_id: ?int, quantity: string, serials: ?array<int, string>}>>  $pieces
     */
    private function keepAllocations(array $saleLines, array $pieces): void
    {
        $tracking = Product::whereIn('id', collect($saleLines)->pluck('product_id'))->pluck('tracking', 'id');
        $lots = StockLot::whereIn('id', collect($pieces)->flatten(1)->pluck('lot_id')->filter()->unique())->get()->keyBy('id');
        foreach ($pieces as $i => $list) {
            $line = $saleLines[$i];
            match ($tracking[$line->product_id] ?? 'none') {
                'serial' => $line->update(['serials' => collect($list)->pluck('serials')->filter()->flatten()->values()->all()]),
                // every piece, including one beyond the lots (lot_id null), so a return puts back exactly what left
                'batch' => $line->update(['lots' => collect($list)->map(fn ($p) => [
                    'lot_id' => $p['lot_id'], 'lot_no' => $lots[$p['lot_id']]->lot_no ?? null,
                    'expiry_date' => isset($lots[$p['lot_id']]) ? $lots[$p['lot_id']]->expiry_date?->toDateString() : null,
                    'quantity' => bcmul($p['quantity'], '-1', 3),
                ])->values()->all()]),
                default => null,
            };
        }
    }

    /**
     * Which serials come back: required for a serial line (one per unit, sold on this line, not returned yet).
     *
     * @param  array<int, string>  $given
     * @return array<int, string>|null
     */
    private function returnedSerials(SaleLine $sold, string $qty, array $given): ?array
    {
        if (! $sold->serials) {
            return null;
        }
        $already = SaleLine::where('original_line_id', $sold->id)->pluck('serials')->filter()->flatten()->all();
        $open = array_values(array_diff($sold->serials, $already));
        $given = array_values(array_unique(array_map('trim', $given)));
        if (count($given) !== (int) $qty || array_diff($given, $open)) {
            throw new BusinessRuleException("Choose which serial number(s) of {$sold->name} come back.");
        }

        return $given;
    }

    /**
     * Put returned units back into the lots the sale took them from, the last-taken first, never more per lot
     * than it gave minus what earlier returns put back.
     *
     * @return array<int, array{lot_id: ?int, lot_no: ?string, expiry_date: ?string, quantity: string}>
     */
    private function lotsBack(SaleLine $sold, string $qty): array
    {
        $given = [];
        foreach (SaleLine::where('original_line_id', $sold->id)->pluck('lots')->filter() as $lots) {
            foreach ($lots as $l) {
                $given[$l['lot_id'] ?? 0] = bcadd($given[$l['lot_id'] ?? 0] ?? '0', (string) $l['quantity'], 3);
            }
        }
        $out = [];
        $need = $qty;
        foreach (array_reverse($sold->lots) as $l) {
            if (bccomp($need, '0', 3) <= 0) {
                break;
            }
            $room = bcsub((string) $l['quantity'], $given[$l['lot_id'] ?? 0] ?? '0', 3);
            if (bccomp($room, '0', 3) <= 0) {
                continue;
            }
            $take = bccomp($room, $need, 3) < 0 ? $room : $need;
            $out[] = ['lot_id' => $l['lot_id'], 'lot_no' => $l['lot_no'], 'expiry_date' => $l['expiry_date'], 'quantity' => $take];
            $need = bcsub($need, $take, 3);
        }

        return $out;
    }

    /**
     * The options picked for a line, checked against the product's active groups (each group's min / max)
     * and snapshotted with today's names and prices.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{id:int, group:string, name:string, price:int}>
     */
    private function chosenModifiers(Product $product, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $out = [];
        foreach ($product->modifierGroups->where('active', true) as $group) {
            $picked = $group->modifiers->where('active', true)->whereIn('id', $ids);
            $n = $picked->count();
            if ($n < $group->min_select) {
                throw new BusinessRuleException("Choose {$group->name} for {$product->name}.");
            }
            if ($group->max_select > 0 && $n > $group->max_select) {
                throw new BusinessRuleException("At most {$group->max_select} {$group->name} for {$product->name}.");
            }
            foreach ($picked as $m) {
                $out[] = ['id' => $m->id, 'group' => $group->name, 'name' => $m->name, 'price' => $m->price];
            }
        }
        if (count($out) !== count($ids)) {
            throw new BusinessRuleException("An option isn't available for {$product->name}.");
        }

        return $out;
    }

    private function usableTerminal(Terminal $terminal): void
    {
        if (! $terminal->active) {
            throw new BusinessRuleException("{$terminal->name} is inactive.");
        }
    }

    private function openShift(Terminal $terminal): Shift
    {
        return Shift::where('terminal_id', $terminal->id)->where('status', 'open')->first()
            ?? throw new BusinessRuleException("Open a shift on {$terminal->name} first.");
    }

    private function qty(string $q): string
    {
        return rtrim(rtrim($q, '0'), '.') ?: '0';
    }

    /** A quantity sold in a unit → base units (what stock moves), 3 decimals. */
    private static function base(string $quantity, string $factor): string
    {
        return bcmul($quantity, $factor, 3);
    }
}
