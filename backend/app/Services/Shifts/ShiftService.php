<?php

namespace App\Services\Shifts;

use App\Exceptions\BusinessRuleException;
use App\Models\CashMovement;
use App\Models\Location;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Models\StoreSetting;
use App\Models\Terminal;
use App\Models\User;
use App\Services\Erp\ErpSyncService;
use App\Support\ListSort;
use App\Support\Tx;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

// Cash drawer sessions (pos-domain → shifts-audit). One open shift per terminal (the terminal row is
// locked while opening). The X reading is the live report of an open shift; closing it computes the
// same report once more, freezes it in `summary` with a per-terminal Z number, and records the count.
// Expected cash = opening float + cash taken on sales − cash refunded on returns + pay-ins − pay-outs
// (voided sales left out).
class ShiftService
{
    public const SORTS = ['opened_at', 'closed_at'];

    /**
     * @param  array<string, mixed>  $filters  terminal_id?, user_id?, status?, date_from?, date_to?
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Shift::query()
            ->with(['terminal:id,code,name', 'user:id,name', 'closer:id,name'])
            ->when($filters['terminal_id'] ?? null, fn ($q, $id) => $q->where('terminal_id', $id))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['date_from'] ?? null, fn ($q, $d) => $q->whereDate('opened_at', '>=', $d))
            ->when($filters['date_to'] ?? null, fn ($q, $d) => $q->whereDate('opened_at', '<=', $d))
            ->orderByDesc('id');

        return ListSort::apply($query, $filters, array_combine(self::SORTS, self::SORTS))
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    public function load(Shift $shift): Shift
    {
        return $shift->load(['terminal:id,code,name,location_id', 'terminal.location:id,code,name', 'user:id,name', 'closer:id,name',
            'cashMovements' => fn ($q) => $q->orderBy('id'), 'cashMovements.user:id,name']);
    }

    public function open(int $terminalId, int $openingFloat, User $user): Shift
    {
        return Tx::run(function () use ($terminalId, $openingFloat, $user) {
            $terminal = Terminal::lockForUpdate()->findOrFail($terminalId);
            if (! $terminal->active) {
                throw new BusinessRuleException("{$terminal->name} is inactive.");
            }
            if (Shift::where('terminal_id', $terminal->id)->where('status', 'open')->exists()) {
                throw new BusinessRuleException("{$terminal->name} already has an open shift.");
            }

            $shift = Shift::create([
                'terminal_id' => $terminal->id, 'user_id' => $user->id, 'status' => 'open',
                'opening_float' => $openingFloat, 'opened_at' => now(),
            ]);
            activity('Shifts')->event('opened')->withProperties(['terminal' => $terminal->code, 'opening_float' => $openingFloat])
                ->log("Opened shift #{$shift->id} on {$terminal->code}");

            return $this->load($shift);
        });
    }

    public function cash(Shift $shift, string $type, ?int $amount, string $reason, User $user): Shift
    {
        $amount = $type === 'no_sale' ? 0 : (int) $amount;

        return Tx::run(function () use ($shift, $type, $amount, $reason, $user) {
            $shift = Shift::lockForUpdate()->findOrFail($shift->id);
            if (! $shift->isOpen()) {
                throw new BusinessRuleException('This shift is closed.');
            }
            if ($type === 'pay_out' && $amount > $this->expectedCash($shift)) {
                throw new BusinessRuleException('Not that much cash in the drawer.');   // says nothing of how much (blind close)
            }
            CashMovement::create(['shift_id' => $shift->id, 'type' => $type, 'amount' => $amount, 'reason' => $reason, 'user_id' => $user->id]);
            $label = ['pay_in' => 'Pay-in', 'pay_out' => 'Pay-out', 'no_sale' => 'No-sale drawer opening'][$type];
            activity('Shifts')->event($type)->withProperties(['shift_id' => $shift->id, 'amount' => $amount, 'reason' => $reason])
                ->log("{$label} on shift #{$shift->id}: {$reason}");

            return $this->load($shift);
        });
    }

    /**
     * Close the shift: freeze the Z reading, record the count.
     */
    /**
     * @param  array<int, array{value: int, pieces: int}>|null  $cashCount  the drawer by bill and coin; its total is the count
     */
    public function close(Shift $shift, ?int $countedCash, ?string $notes, User $user, ?array $cashCount = null): Shift
    {
        if ($cashCount !== null) {
            $cashCount = Shift::normalizeCount($cashCount);
            $total = Shift::countTotal($cashCount);
            if ($countedCash !== null && $countedCash !== $total) {
                throw new BusinessRuleException('The counted cash doesn\'t match the count by bill and coin.');
            }
            $countedCash = $total;
        }
        if ($countedCash === null) {
            throw new BusinessRuleException('Enter the counted cash.');
        }

        return Tx::run(function () use ($shift, $countedCash, $cashCount, $notes, $user) {
            $shift = Shift::lockForUpdate()->findOrFail($shift->id);
            if (! $shift->isOpen()) {
                throw new BusinessRuleException('This shift is already closed.');
            }
            $terminal = Terminal::lockForUpdate()->findOrFail($shift->terminal_id);
            $shift->closed_at = now();
            $summary = $this->summary($shift, $terminal);
            $zNumber = $terminal->next_z_no;
            $terminal->increment('next_z_no');

            $shift->fill([
                'status' => 'closed',
                'closed_by' => $user->id,
                'expected_cash' => $summary['cash']['expected'],
                'counted_cash' => $countedCash,
                'cash_count' => $cashCount ?: null,
                'cash_difference' => $countedCash - $summary['cash']['expected'],
                'z_number' => $zNumber,
                'summary' => $summary + ['z_number' => $zNumber, 'counted_cash' => $countedCash, 'cash_count' => $cashCount ?: null,
                    'cash_difference' => $countedCash - $summary['cash']['expected']],
                'notes' => $notes,
            ])->save();
            app(ErpSyncService::class)->queue($shift);   // waits for the ERP (sent after the response / by erp:sync)
            activity('Shifts')->event('closed')
                ->withProperties(['shift_id' => $shift->id, 'z_number' => $zNumber, 'expected' => $summary['cash']['expected'], 'counted' => $countedCash])
                ->log("Closed shift #{$shift->id} on {$terminal->code} (Z {$zNumber})");

            return $this->load($shift);
        });
    }

    /**
     * The shift's reading: frozen for a closed shift (Z), live for an open one (X).
     *
     * @return array<string, mixed>
     */
    public function report(Shift $shift): array
    {
        if (! $shift->isOpen() && $shift->summary) {
            return $shift->summary + ['kind' => 'Z'];
        }

        return $this->summary($shift, $shift->terminal()->firstOrFail()) + ['kind' => 'X'];
    }

    public function expectedCash(Shift $shift): int
    {
        return $this->summary($shift, $shift->terminal()->firstOrFail())['cash']['expected'];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Shift $shift, Terminal $terminal): array
    {
        $sales = Sale::where('shift_id', $shift->id)->get();
        $completed = $sales->where('type', 'sale')->where('status', 'completed');
        $voided = $sales->where('type', 'sale')->where('status', 'voided');
        $returns = $sales->where('type', 'return');
        $sum = fn ($rows, $field) => (int) $rows->sum($field);
        $net = fn ($field) => $sum($completed, $field) - $sum($returns, $field);

        $payments = SalePayment::whereIn('sale_id', $completed->pluck('id'))->selectRaw('method, SUM(amount) as amount, COUNT(*) as count')
            ->groupBy('method')->get()->mapWithKeys(fn ($r) => [$r->method => ['amount' => (int) $r->amount, 'count' => (int) $r->count]]);
        $refunds = SalePayment::whereIn('sale_id', $returns->pluck('id'))->selectRaw('method, SUM(amount) as amount, COUNT(*) as count')
            ->groupBy('method')->get()->mapWithKeys(fn ($r) => [$r->method => ['amount' => (int) $r->amount, 'count' => (int) $r->count]]);
        $moves = CashMovement::where('shift_id', $shift->id)->get();
        $payIn = (int) $moves->where('type', 'pay_in')->sum('amount');
        $payOut = (int) $moves->where('type', 'pay_out')->sum('amount');
        $cashSales = $payments['cash']['amount'] ?? 0;
        $cashRefunds = $refunds['cash']['amount'] ?? 0;

        // every sale ever completed on the terminal adds to its grand total (voids included: they are
        // reported apart), so the shift's beginning total is the ending one less this shift's sales
        $ending = $terminal->grand_total;
        $numbers = $sales->where('type', 'sale')->sortBy('number')->pluck('number');

        return [
            'shift_id' => $shift->id,
            'terminal' => ['id' => $terminal->id, 'code' => $terminal->code, 'name' => $terminal->name],
            'issuer' => StoreSetting::current()->issuerFor(Location::find($terminal->location_id)),   // frozen on the Z with the rest
            'opened_at' => $shift->opened_at?->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'generated_at' => now()->toIso8601String(),
            'sales_count' => $completed->count(),
            'gross_sales' => $sum($completed, 'subtotal'),
            'discounts' => $sum($completed, 'discount_amount'),
            'statutory_discounts' => $sum($completed, 'statutory_discount'),
            'vat_exemptions' => $sum($completed, 'vat_exemption'),
            'returns_count' => $returns->count(),
            'returns_total' => $sum($returns, 'total'),
            'voids_count' => $voided->count(),
            'voids_total' => $sum($voided, 'total'),
            'net_sales' => $net('total'),
            'vatable_sales' => $net('vatable_sales'),
            'vat_amount' => $net('vat_amount'),
            'exempt_sales' => $net('exempt_sales'),
            'zero_rated_sales' => $net('zero_rated_sales'),
            'payments' => $payments,
            'refunds' => $refunds,
            'first_invoice' => $numbers->first(),
            'last_invoice' => $numbers->last(),
            'grand_total_beginning' => $ending - $sum($sales->where('type', 'sale'), 'total'),
            'grand_total_ending' => $ending,
            'cash' => [
                'opening_float' => $shift->opening_float,
                'cash_sales' => $cashSales,
                'cash_refunds' => $cashRefunds,
                'pay_in' => $payIn,
                'pay_out' => $payOut,
                'no_sale_count' => $moves->where('type', 'no_sale')->count(),
                'expected' => $shift->opening_float + $cashSales - $cashRefunds + $payIn - $payOut,
            ],
        ];
    }
}
