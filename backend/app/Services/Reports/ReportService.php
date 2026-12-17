<?php

namespace App\Services\Reports;

use App\Models\Sale;
use App\Models\Terminal;
use App\Services\Sales\LocalDay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// Sales reports over a date range (the store's calendar days). They read completed documents only and
// the amounts stored on them (never today's prices); net = completed sales − returns, voids reported apart.
class ReportService
{
    /**
     * @param  array<string, mixed>  $f  date_from, date_to, location_id?, terminal_id?, user_id?
     * @return array<string, mixed>
     */
    public function sales(array $f): array
    {
        $base = fn () => Sale::query()
            ->where('completed_at', '>=', LocalDay::start($f['date_from']))
            ->where('completed_at', '<', LocalDay::end($f['date_to']))
            ->when($f['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when($f['terminal_id'] ?? null, fn ($q, $id) => $q->where('terminal_id', $id))
            ->when($f['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id));
        $counted = fn () => $base()->where(fn ($q) => $q->where('type', 'return')->orWhere('status', 'completed'));
        $signed = fn (string $col) => "SUM(CASE WHEN type = 'return' THEN -{$col} ELSE {$col} END)";

        $s = $counted()->selectRaw(implode(', ', [
            "SUM(CASE WHEN type = 'sale' THEN 1 ELSE 0 END) as sales_count",
            "SUM(CASE WHEN type = 'return' THEN 1 ELSE 0 END) as returns_count",
            "SUM(CASE WHEN type = 'sale' THEN subtotal ELSE 0 END) as gross_sales",
            "SUM(CASE WHEN type = 'sale' THEN discount_amount ELSE 0 END) as discounts",
            "SUM(CASE WHEN type = 'sale' THEN statutory_discount ELSE 0 END) as statutory_discounts",
            "SUM(CASE WHEN type = 'sale' THEN vat_exemption ELSE 0 END) as vat_exemptions",
            "SUM(CASE WHEN type = 'return' THEN total ELSE 0 END) as returns_total",
            "{$signed('total')} as net_sales",
            "{$signed('vatable_sales')} as vatable_sales",
            "{$signed('vat_amount')} as vat_amount",
            "{$signed('exempt_sales')} as exempt_sales",
            "{$signed('zero_rated_sales')} as zero_rated_sales",
        ]))->toBase()->first();
        $voids = $base()->where('type', 'sale')->where('status', 'voided')->selectRaw('COUNT(*) as n, COALESCE(SUM(total), 0) as total')->toBase()->first();

        $summary = collect((array) $s)->map(fn ($v) => (int) $v)->all()
            + ['voids_count' => (int) $voids->n, 'voids_total' => (int) $voids->total];
        $summary['average_sale'] = $summary['sales_count'] ? intdiv($summary['net_sales'] + $summary['returns_total'], $summary['sales_count']) : 0;

        $day = LocalDay::sql('completed_at');
        $byDay = $counted()->selectRaw("{$day} as day, SUM(CASE WHEN type = 'sale' THEN 1 ELSE 0 END) as sales_count, {$signed('total')} as net_sales, {$signed('vat_amount')} as vat_amount")
            ->groupByRaw($day)->orderByRaw($day)->toBase()->get()
            ->map(fn ($r) => ['day' => $r->day, 'sales_count' => (int) $r->sales_count, 'net_sales' => (int) $r->net_sales, 'vat_amount' => (int) $r->vat_amount]);

        $ids = fn () => $counted()->select('id');
        $byPayment = DB::table('sale_payments')->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->whereIn('sale_payments.sale_id', $ids())
            ->selectRaw("sale_payments.method, SUM(CASE WHEN sales.type = 'sale' THEN sale_payments.amount ELSE 0 END) as taken, SUM(CASE WHEN sales.type = 'return' THEN sale_payments.amount ELSE 0 END) as refunded, SUM(CASE WHEN sales.type = 'sale' THEN 1 ELSE 0 END) as count")
            ->groupBy('sale_payments.method')->orderBy('sale_payments.method')->get()
            ->map(fn ($r) => ['method' => $r->method, 'count' => (int) $r->count, 'taken' => (int) $r->taken, 'refunded' => (int) $r->refunded, 'net' => (int) $r->taken - (int) $r->refunded]);

        $byCashier = $counted()->join('users', 'users.id', '=', 'sales.user_id')
            ->selectRaw("users.id, users.name, SUM(CASE WHEN type = 'sale' THEN 1 ELSE 0 END) as sales_count, {$signed('total')} as net_sales")
            ->groupBy('users.id', 'users.name')->orderByDesc('net_sales')->toBase()->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'sales_count' => (int) $r->sales_count, 'net_sales' => (int) $r->net_sales]);

        $lines = fn () => DB::table('sale_lines')->join('sales', 'sales.id', '=', 'sale_lines.sale_id')->whereIn('sale_lines.sale_id', $ids());
        $lineSigned = fn (string $col) => "SUM(CASE WHEN sales.type = 'return' THEN -sale_lines.{$col} ELSE sale_lines.{$col} END)";
        // quantities in the base unit (a box of 12 counts 12), so packs and pieces add up
        $byProduct = $lines()->leftJoin('products', 'products.id', '=', 'sale_lines.product_id')
            ->selectRaw("sale_lines.product_id, MAX(sale_lines.sku) as sku, MAX(sale_lines.name) as name, MAX(COALESCE(products.unit, sale_lines.unit)) as unit, {$lineSigned('quantity * sale_lines.unit_factor')} as quantity, {$lineSigned('net_total')} as net_sales")
            ->groupBy('sale_lines.product_id')->orderByDesc('net_sales')->limit(50)->get()
            ->map(fn ($r) => ['product_id' => $r->product_id, 'sku' => $r->sku, 'name' => $r->name, 'unit' => $r->unit, 'quantity' => (float) $r->quantity, 'net_sales' => (int) $r->net_sales]);

        $byCategory = $lines()->join('products', 'products.id', '=', 'sale_lines.product_id')->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->selectRaw("categories.id, COALESCE(categories.name, 'Uncategorised') as name, {$lineSigned('net_total')} as net_sales")
            ->groupBy('categories.id', 'categories.name')->orderByDesc('net_sales')->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'net_sales' => (int) $r->net_sales]);

        return [
            'filters' => $f,
            'summary' => $summary,
            'by_day' => $byDay,
            'by_payment' => $byPayment,
            'by_cashier' => $byCashier,
            'by_product' => $byProduct,
            'by_category' => $byCategory,
            'statutory' => $this->statutory($base),
        ];
    }

    /**
     * Senior / PWD sales (BIR wants them reported separately): sales, then returns against them.
     *
     * @param  callable(): Builder<Sale>  $base
     * @return array<int, array<string, mixed>>
     */
    private function statutory(callable $base): array
    {
        return $base()->whereNotNull('statutory_type')->where(fn ($q) => $q->where('type', 'return')->orWhere('status', 'completed'))
            ->orderBy('completed_at')->limit(1000)
            ->get(['id', 'number', 'type', 'completed_at', 'statutory_type', 'statutory_name', 'statutory_id_no', 'subtotal', 'statutory_discount', 'vat_exemption', 'total'])
            ->map(fn (Sale $x) => [
                'id' => $x->id, 'number' => $x->number, 'type' => $x->type, 'completed_at' => $x->completed_at->toIso8601String(),
                'statutory_type' => $x->statutory_type, 'name' => $x->statutory_name, 'id_no' => $x->statutory_id_no,
                'gross' => $x->subtotal, 'discount' => $x->statutory_discount, 'vat_exemption' => $x->vat_exemption, 'total' => $x->total,
            ])->all();
    }

    /**
     * Today at a glance for the dashboard.
     *
     * @return array<string, mixed>
     */
    public function today(?int $locationId): array
    {
        $d = LocalDay::today();
        $r = $this->sales(['date_from' => $d, 'date_to' => $d, 'location_id' => $locationId]);

        return ['date' => $d, 'summary' => $r['summary'], 'by_payment' => $r['by_payment'], 'top_products' => $r['by_product']->take(5)->values()];
    }

    // ── BIR exports (CSV) ────────────────────────────────────────

    public const JOURNAL_HEADER = ['Date', 'Time', 'Terminal', 'MIN', 'Serial no.', 'Document no.', 'Type', 'Status', 'For invoice',
        'Cashier', 'Approved by', 'Customer', 'Customer TIN', 'SC/PWD', 'SC/PWD ID', 'SC/PWD name', 'Gross', 'Discount', 'SC/PWD discount',
        'VAT exemption', 'VATable sales', 'VAT', 'VAT-exempt sales', 'Zero-rated sales', 'Total', 'Payments', 'Void reason', 'Return reason'];

    /**
     * The electronic journal: every sale, return and void in the range, oldest first, amounts in pesos (2 dp).
     * Voided sales are listed with their amounts and status (BIR: voids stay in the journal).
     *
     * @param  array<string, mixed>  $f  date_from, date_to, terminal_id?, location_id?
     * @return \Generator<int, array<int, mixed>>
     */
    public function journal(array $f): \Generator
    {
        $tz = LocalDay::tz();
        $query = Sale::query()
            ->with(['terminal:id,code,machine_id,serial_no', 'user:id,name', 'approver:id,name', 'customer:id,name,tin', 'original:id,number', 'payments'])
            ->where('completed_at', '>=', LocalDay::start($f['date_from']))->where('completed_at', '<', LocalDay::end($f['date_to']))
            ->when($f['terminal_id'] ?? null, fn ($q, $id) => $q->where('terminal_id', $id))
            ->when($f['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->orderBy('completed_at')->orderBy('number');
        $peso = fn (int $c) => number_format($c / 100, 2, '.', '');

        foreach ($query->lazy(500) as $s) {
            $at = $s->completed_at->setTimezone($tz);
            yield [
                $at->toDateString(), $at->format('H:i:s'), $s->terminal?->code, $s->terminal?->machine_id, $s->terminal?->serial_no,
                $s->number, $s->type === 'return' ? 'Return' : 'Sale', $s->status === 'voided' ? 'Voided' : 'Completed', $s->original?->number,
                $s->user?->name, $s->approver?->name, $s->customer?->name, $s->customer?->tin,
                $s->statutory_type ? strtoupper($s->statutory_type) : '', $s->statutory_id_no, $s->statutory_name,
                $peso($s->subtotal), $peso($s->discount_amount), $peso($s->statutory_discount), $peso($s->vat_exemption),
                $peso($s->vatable_sales), $peso($s->vat_amount), $peso($s->exempt_sales), $peso($s->zero_rated_sales), $peso($s->total),
                $s->payments->map(fn ($p) => $p->method.($p->provider ? '/'.$p->provider : '').' '.$peso($p->amount).($p->reference ? " ({$p->reference})" : ''))->implode('; '),
                $s->void_reason, $s->type === 'return' ? $s->reason : null,
            ];
        }
    }

    public const DAILY_HEADER = ['Date', 'Terminal', 'MIN', 'First invoice', 'Last invoice', 'Beginning grand total', 'Ending grand total',
        'Gross sales', 'Discounts', 'SC/PWD discounts', 'VAT exemptions', 'Returns', 'Voids', 'Net sales', 'VATable sales', 'VAT',
        'VAT-exempt sales', 'Zero-rated sales', 'Sales count', 'Returns count', 'Voids count'];

    /**
     * Daily sales summary per terminal (the e-sales / Z-summary shape): invoice range, accumulated grand totals
     * (every completed sale ever adds to it, voids included and reported apart), deductions, VAT breakdown.
     *
     * @param  array<string, mixed>  $f  date_from, date_to, terminal_id?, location_id?
     * @return array<int, array<int, mixed>>
     */
    public function dailySummary(array $f): array
    {
        $day = LocalDay::sql('completed_at');
        $signed = fn (string $col) => "SUM(CASE WHEN type = 'return' THEN -{$col} WHEN status = 'completed' THEN {$col} ELSE 0 END)";
        $rows = Sale::query()
            ->where('completed_at', '>=', LocalDay::start($f['date_from']))->where('completed_at', '<', LocalDay::end($f['date_to']))
            ->when($f['terminal_id'] ?? null, fn ($q, $id) => $q->where('terminal_id', $id))
            ->when($f['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->selectRaw(implode(', ', [
                "{$day} as day", 'terminal_id',
                "MIN(CASE WHEN type = 'sale' THEN number END) as first_invoice", "MAX(CASE WHEN type = 'sale' THEN number END) as last_invoice",
                "SUM(CASE WHEN type = 'sale' THEN total ELSE 0 END) as grand_added",
                "SUM(CASE WHEN type = 'sale' AND status = 'completed' THEN subtotal ELSE 0 END) as gross",
                "SUM(CASE WHEN type = 'sale' AND status = 'completed' THEN discount_amount ELSE 0 END) as discounts",
                "SUM(CASE WHEN type = 'sale' AND status = 'completed' THEN statutory_discount ELSE 0 END) as statutory",
                "SUM(CASE WHEN type = 'sale' AND status = 'completed' THEN vat_exemption ELSE 0 END) as exemptions",
                "SUM(CASE WHEN type = 'return' THEN total ELSE 0 END) as returns",
                "SUM(CASE WHEN type = 'sale' AND status = 'voided' THEN total ELSE 0 END) as voids",
                "{$signed('total')} as net", "{$signed('vatable_sales')} as vatable", "{$signed('vat_amount')} as vat",
                "{$signed('exempt_sales')} as exempt", "{$signed('zero_rated_sales')} as zero",
                "SUM(CASE WHEN type = 'sale' AND status = 'completed' THEN 1 ELSE 0 END) as sales_count",
                "SUM(CASE WHEN type = 'return' THEN 1 ELSE 0 END) as returns_count",
                "SUM(CASE WHEN type = 'sale' AND status = 'voided' THEN 1 ELSE 0 END) as voids_count",
            ]))
            ->groupByRaw("{$day}, terminal_id")->orderByRaw("{$day}, terminal_id")->toBase()->get();

        $terminals = Terminal::whereIn('id', $rows->pluck('terminal_id')->unique())->get(['id', 'code', 'machine_id'])->keyBy('id');
        // grand total before the range, per terminal: every sale (voids included) before its first day
        $before = Sale::where('type', 'sale')->where('completed_at', '<', LocalDay::start($f['date_from']))
            ->whereIn('terminal_id', $terminals->keys())->groupBy('terminal_id')->selectRaw('terminal_id, SUM(total) as t')->pluck('t', 'terminal_id');
        $running = $before->map(fn ($v) => (int) $v)->all();
        $peso = fn ($c) => number_format(((int) $c) / 100, 2, '.', '');

        return $rows->map(function ($r) use (&$running, $terminals, $peso) {
            $begin = $running[$r->terminal_id] ?? 0;
            $end = $begin + (int) $r->grand_added;
            $running[$r->terminal_id] = $end;
            $t = $terminals[$r->terminal_id] ?? null;

            return [$r->day, $t?->code, $t?->machine_id, $r->first_invoice, $r->last_invoice, $peso($begin), $peso($end),
                $peso($r->gross), $peso($r->discounts), $peso($r->statutory), $peso($r->exemptions), $peso($r->returns), $peso($r->voids),
                $peso($r->net), $peso($r->vatable), $peso($r->vat), $peso($r->exempt), $peso($r->zero),
                (int) $r->sales_count, (int) $r->returns_count, (int) $r->voids_count];
        })->all();
    }
}
