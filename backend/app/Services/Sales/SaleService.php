<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Terminal;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Support\Audit;
use App\Support\ListSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Sales and refunds (pos-domain → sales-payments.md, ph-compliance.md).
// - complete(): the register's sale, in ONE transaction: the terminal row locked (its invoice counter
//   and accumulated total move), amounts recomputed here from current prices (SaleCalculator) and
//   compared with what the register showed, lines + payments + stock movements written. Idempotent on
//   client_id: the same sale sent twice is stored once.
// - refund(): a new document (type refund) for part or all of what is left of a sale, its own number
//   series per terminal, money back in one method, goods back to stock unless told otherwise.
// Nothing here ever updates or deletes a stored sale.
class SaleService
{
    public const SORTS = ['number', 'completed_at', 'total'];

    public function __construct(private readonly InventoryService $inventory) {}

    // ── reading ──────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * @param  array<string, mixed>  $filters  type?, terminal_id?, location_id?, user_id?, date_from?, date_to?, statutory?, search?
     * @return Builder<Sale>
     */
    public function query(array $filters): Builder
    {
        $query = Sale::query()
            ->with(['terminal:id,code,name', 'location:id,code,name', 'user:id,name'])
            ->withCount('lines')
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['terminal_id'] ?? null, fn ($q, $id) => $q->where('terminal_id', $id))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['date_from'] ?? null, fn ($q, $d) => $q->whereDate('completed_at', '>=', $d))
            ->when($filters['date_to'] ?? null, fn ($q, $d) => $q->whereDate('completed_at', '<=', $d))
            ->when(! empty($filters['statutory']), fn ($q) => $q->whereNotNull('statutory_type'))
            ->when($filters['search'] ?? null, function ($q, $s) {
                // an invoice number in any form (SI-000000124, 124) or the SC/PWD holder's name
                $digits = ltrim(preg_replace('/\D/', '', $s), '0');
                $q->where(fn ($q) => $q->where('statutory_name', 'like', "%{$s}%")
                    ->when($digits !== '', fn ($q) => $q->orWhere('number', (int) $digits)));
            })
            ->orderByDesc('completed_at')->orderByDesc('id');

        return ListSort::apply($query, $filters, array_combine(self::SORTS, self::SORTS));
    }

    public function show(Sale $sale): Sale
    {
        return $sale->load([
            'terminal:id,code,name,machine_id,serial_no,ptu_no', 'location:id,code,name,address', 'user:id,name',
            'lines' => fn ($q) => $q->orderBy('id'),
            'lines.refundLines:id,original_line_id,quantity',
            'payments',
            'original:id,type,number,terminal_id,completed_at',
            'refunds' => fn ($q) => $q->orderBy('id'),
            'refunds.user:id,name',
        ]);
    }

    // ── a sale from the register ─────────────────────────────────

    /**
     * @param  array<string, mixed>  $data  validated CompleteSaleRequest
     * @return array{0: Sale, 1: bool} the sale, and whether it was created now (false: a replay)
     */
    public function complete(array $data, User $user): array
    {
        if ($existing = $this->replay($data, $user)) {
            return [$existing, false];
        }

        $pct = (int) bcmul((string) ($data['discount_pct'] ?? 0), '100', 0);
        $statutory = $data['statutory'] ?? null;
        if ($statutory && $pct > 0) {
            throw new BusinessRuleException('A senior citizen / PWD discount can’t be combined with another discount.');
        }
        if ($pct > 0 && ! $user->can('sale-discount')) {
            throw new BusinessRuleException('You are not allowed to give discounts.', 403);
        }
        $statutoryRule = $statutory ? config('pos.statutory_discounts.'.$statutory['type']) : null;

        try {
            return DB::transaction(function () use ($data, $user, $pct, $statutory, $statutoryRule) {
                $terminal = $this->lockedTerminal($data['terminal_id']);

                $products = Product::whereIn('id', array_column($data['lines'], 'product_id'))->get()->keyBy('id');
                $input = [];
                foreach ($data['lines'] as $i => $line) {
                    $product = $products[$line['product_id']] ?? null;
                    if (! $product || ! $product->active) {
                        throw new BusinessRuleException(($product->name ?? 'A product').' is no longer sold: reload the register.');
                    }
                    $input[$i] = [
                        'unit_price' => $product->price,
                        'quantity' => bcadd((string) $line['quantity'], '0', 3),
                        'tax_class' => $product->tax_class,
                        'eligible' => $statutory !== null && $product->sc_pwd_eligible,
                    ];
                }
                if ($statutory && ! array_filter(array_column($input, 'eligible'))) {
                    throw new BusinessRuleException('No item in this sale qualifies for the senior citizen / PWD discount.');
                }

                $vatRate = (int) config('pos.vat_rate_bp');
                $calc = SaleCalculator::compute($input, $vatRate, $pct, $statutoryRule);
                $totals = $calc['totals'];
                if ($totals['total'] !== (int) $data['expected_total']) {
                    throw new BusinessRuleException('Prices changed since the register loaded them: reload the register and try again.');
                }

                $paid = array_sum(array_column($data['payments'], 'amount'));
                $nonCash = array_sum(array_map(fn ($p) => $p['method'] === 'cash' ? 0 : $p['amount'], $data['payments']));
                if ($paid < $totals['total']) {
                    throw new BusinessRuleException('The payments don’t cover the total.');
                }
                if ($nonCash > $totals['total']) {
                    throw new BusinessRuleException('Card and e-wallet payments can’t be more than the total: only cash gives change.');
                }

                $terminal->forceFill([
                    'last_invoice_no' => $terminal->last_invoice_no + 1,
                    'accumulated_sales' => $terminal->accumulated_sales + $totals['total'],
                ])->save();

                $sale = Sale::create([
                    'client_id' => $data['client_id'],
                    'type' => 'sale',
                    'number' => $terminal->last_invoice_no,
                    'terminal_id' => $terminal->id,
                    'location_id' => $terminal->location_id,
                    'user_id' => $user->id,
                    'vat_rate_bp' => $vatRate,
                    'discount_pct' => bcdiv((string) $pct, '100', 2),
                    ...$totals,
                    'paid_amount' => $paid,
                    'change_amount' => $paid - $totals['total'],
                    'statutory_type' => $statutory['type'] ?? null,
                    'statutory_name' => $statutory['name'] ?? null,
                    'statutory_id_no' => $statutory['id_no'] ?? null,
                    'statutory_tin' => $statutory['tin'] ?? null,
                    'note' => $data['note'] ?? null,
                    'completed_at' => now(),
                ]);

                $stock = [];
                foreach ($data['lines'] as $i => $line) {
                    $product = $products[$line['product_id']];
                    $sale->lines()->create([
                        'product_id' => $product->id,
                        'sku' => $product->sku,
                        'name' => $product->name,
                        'unit' => $product->unit,
                        'tax_class' => $product->tax_class,
                        'quantity' => $input[$i]['quantity'],
                        'unit_price' => $product->price,
                        ...$calc['lines'][$i],
                    ]);
                    $stock[] = ['product_id' => $product->id, 'quantity' => bcmul($input[$i]['quantity'], '-1', 3)];
                }
                foreach ($data['payments'] as $payment) {
                    $sale->payments()->create([
                        'method' => $payment['method'],
                        'amount' => $payment['amount'],
                        'reference' => $payment['reference'] ?? null,
                    ]);
                }
                usort($stock, fn ($a, $b) => $a['product_id'] <=> $b['product_id']);   // lock order: no deadlock between tills
                $this->inventory->postSale('sale', $sale->id, $sale->displayNumber(), $terminal->location_id, $user->id, $stock);

                return [$this->show($sale), true];
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $e) {
            // the same sale raced in from a retry: answer with the stored one
            if ($existing = $this->replay($data, $user)) {
                return [$existing, false];
            }
            throw $e;
        }
    }

    // ── a refund ─────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data  validated RefundSaleRequest
     */
    public function refund(Sale $sale, array $data, User $user): Sale
    {
        if ($sale->type !== 'sale') {
            throw new BusinessRuleException('Only a sale can be refunded.');
        }

        return DB::transaction(function () use ($sale, $data, $user) {
            // one refund of a sale at a time: what is "left to refund" must not be counted twice
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $terminal = $this->lockedTerminal($data['terminal_id']);
            if ($terminal->location_id !== $sale->location_id) {
                // stock goes back where it left, and the refund counts on that store's tills
                throw new BusinessRuleException('Refund this sale at a terminal of the store that sold it.');
            }
            $sold = $sale->lines()->with('refundLines')->get()->keyBy('id');

            $lines = [];
            foreach ($data['lines'] as $req) {
                $qty = bcadd((string) $req['quantity'], '0', 3);
                if (bccomp($qty, '0', 3) <= 0) {
                    continue;
                }
                $line = $sold[$req['sale_line_id']] ?? throw new BusinessRuleException('A line is not part of this sale.');
                $left = bcsub((string) $line->quantity, self::refundedQuantity($line), 3);
                if (bccomp($qty, $left, 3) > 0) {
                    throw new BusinessRuleException("Only {$this->qty($left)} of {$line->name} can still be refunded.");
                }
                $lines[] = $this->refundLine($line, $qty, bccomp($qty, $left, 3) === 0);
            }
            if (! $lines) {
                throw new BusinessRuleException('Choose at least one item to refund.');
            }

            $sum = fn (string $f, ?string $class = null) => array_sum(array_map(
                fn ($l) => $class === null || $l['invoice_class'] === $class ? $l[$f] : 0, $lines));
            $total = $sum('net_amount');
            $discount = $sum('discount_amount');

            $terminal->forceFill([
                'last_refund_no' => $terminal->last_refund_no + 1,
                'accumulated_refunds' => $terminal->accumulated_refunds + $total,
            ])->save();

            $restock = (bool) ($data['restock'] ?? true);
            $refund = Sale::create([
                'client_id' => (string) Str::ulid(),
                'type' => 'refund',
                'number' => $terminal->last_refund_no,
                'terminal_id' => $terminal->id,
                'location_id' => $terminal->location_id,
                'user_id' => $user->id,
                'original_sale_id' => $sale->id,
                'vat_rate_bp' => $sale->vat_rate_bp,
                'discount_pct' => $sale->discount_pct,
                'subtotal' => $sum('gross_amount'),
                'discount_amount' => $sale->statutory_type ? 0 : $discount,
                'sc_pwd_discount_amount' => $sale->statutory_type ? $discount : 0,
                'vat_exempt_amount' => $sum('vat_exempt_amount'),
                'total' => $total,
                'vatable_sales' => $sum('net_amount', 'vatable') - $sum('vat_amount', 'vatable'),
                'vat_amount' => $sum('vat_amount'),
                'vat_exempt_sales' => $sum('net_amount', 'exempt'),
                'zero_rated_sales' => $sum('net_amount', 'zero_rated'),
                'paid_amount' => $total,
                'change_amount' => 0,
                'statutory_type' => $sale->statutory_type,
                'statutory_name' => $sale->statutory_name,
                'statutory_id_no' => $sale->statutory_id_no,
                'statutory_tin' => $sale->statutory_tin,
                'reason' => $data['reason'],
                'restocked' => $restock,
                'note' => $data['note'] ?? null,
                'completed_at' => now(),
            ]);
            foreach ($lines as $line) {
                $refund->lines()->create($line);
            }
            $refund->payments()->create(['method' => $data['method'], 'amount' => $total, 'reference' => $data['reference'] ?? null]);

            if ($restock) {
                $back = array_map(fn ($l) => ['product_id' => $l['product_id'], 'quantity' => $l['quantity']], $lines);
                usort($back, fn ($a, $b) => $a['product_id'] <=> $b['product_id']);
                $this->inventory->postSale('refund', $refund->id, $refund->displayNumber(), $terminal->location_id, $user->id, $back);
            }

            // a sensitive action (pos-domain invariant 5): on the sale's own history
            Audit::record($sale, 'refunded', [
                'refund' => $refund->displayNumber(), 'total' => $total, 'reason' => $data['reason'], 'restocked' => $restock,
            ], [], 'Sales');

            return $this->show($refund);
        }, attempts: 3);
    }

    // ── internals ────────────────────────────────────────────────

    /**
     * The stored sale when this is a retry of it: same client_id, cashier, terminal and total.
     * The same client_id with anything else is refused, never answered with the old sale.
     *
     * @param  array<string, mixed>  $data
     */
    private function replay(array $data, User $user): ?Sale
    {
        $existing = Sale::where('client_id', $data['client_id'])->first();
        if (! $existing) {
            return null;
        }
        if ($existing->type !== 'sale' || $existing->user_id !== $user->id
            || $existing->terminal_id !== (int) $data['terminal_id'] || $existing->total !== (int) $data['expected_total']) {
            throw new BusinessRuleException('This sale ID is already used by another sale.');
        }

        return $this->show($existing);
    }

    private function lockedTerminal(int $id): Terminal
    {
        $terminal = Terminal::with('location')->whereKey($id)->lockForUpdate()->firstOrFail();
        if (! $terminal->active || ! $terminal->location->active) {
            throw new BusinessRuleException("Terminal {$terminal->code} is inactive.");
        }

        return $terminal;
    }

    /**
     * The refunded part of a sold line. Refunding everything that is left takes exactly what is left
     * (so a sale refunded in pieces adds back up to the centavo); a part is proportional, never more
     * than what is left.
     *
     * @return array<string, mixed>
     */
    private function refundLine(SaleLine $line, string $qty, bool $rest): array
    {
        $soldMilli = (int) bcmul((string) $line->quantity, '1000', 0);
        $qtyMilli = (int) bcmul($qty, '1000', 0);
        $amounts = [];
        foreach (['gross_amount', 'discount_amount', 'vat_exempt_amount', 'vat_amount'] as $f) {
            $left = $line->{$f} - (int) $line->refundLines->sum($f);
            $amounts[$f] = $rest ? $left : min($left, SaleCalculator::rdiv($line->{$f} * $qtyMilli, $soldMilli));
        }
        $amounts['discount_amount'] = min($amounts['discount_amount'], $amounts['gross_amount'] - $amounts['vat_exempt_amount']);

        return [
            'original_line_id' => $line->id,
            'product_id' => $line->product_id,
            'sku' => $line->sku,
            'name' => $line->name,
            'unit' => $line->unit,
            'tax_class' => $line->tax_class,
            'invoice_class' => $line->invoice_class,
            'sc_pwd_applied' => $line->sc_pwd_applied,
            'quantity' => $qty,
            'unit_price' => $line->unit_price,
            ...$amounts,
            'net_amount' => $amounts['gross_amount'] - $amounts['discount_amount'] - $amounts['vat_exempt_amount'],
        ];
    }

    /** what has been refunded of a sold line, summed exactly (decimal strings, not floats) */
    public static function refundedQuantity(SaleLine $line): string
    {
        return $line->refundLines->reduce(fn (string $sum, SaleLine $r) => bcadd($sum, (string) $r->quantity, 3), '0');
    }

    private function qty(string $q): string
    {
        return rtrim(rtrim($q, '0'), '.');
    }
}
