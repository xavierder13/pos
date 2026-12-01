<?php

namespace App\Http\Resources\Sales;

use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SalePayment;
use App\Services\Sales\SaleService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sale */
class SaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_id' => $this->client_id,
            'type' => $this->type,
            'number' => $this->number,
            'display_number' => $this->displayNumber(),
            'status' => $this->status,
            'terminal' => $this->whenLoaded('terminal', fn () => $this->terminal->only(['id', 'code', 'name', 'machine_id', 'serial_no', 'ptu_no'])),
            'location' => $this->whenLoaded('location', fn () => $this->location->only(['id', 'code', 'name', 'address'])),
            'user' => $this->whenLoaded('user', fn () => $this->user->only(['id', 'name'])),
            'vat_rate_bp' => $this->vat_rate_bp,
            'discount_pct' => (float) $this->discount_pct,
            'subtotal' => $this->subtotal,
            'discount_amount' => $this->discount_amount,
            'sc_pwd_discount_amount' => $this->sc_pwd_discount_amount,
            'vat_exempt_amount' => $this->vat_exempt_amount,
            'total' => $this->total,
            'vatable_sales' => $this->vatable_sales,
            'vat_amount' => $this->vat_amount,
            'vat_exempt_sales' => $this->vat_exempt_sales,
            'zero_rated_sales' => $this->zero_rated_sales,
            'paid_amount' => $this->paid_amount,
            'change_amount' => $this->change_amount,
            'statutory' => $this->statutory_type ? [
                'type' => $this->statutory_type,
                'label' => config('pos.statutory_discounts.'.$this->statutory_type.'.label', $this->statutory_type),
                'name' => $this->statutory_name,
                // the full ID / TIN only on the sale's own page (Data Privacy Act: show no more than needed)
                'id_no' => $this->relationLoaded('lines') ? $this->statutory_id_no : self::mask($this->statutory_id_no),
                'tin' => $this->relationLoaded('lines') ? $this->statutory_tin : self::mask($this->statutory_tin),
            ] : null,
            'reason' => $this->reason,
            'restocked' => $this->restocked,
            'note' => $this->note,
            'lines_count' => $this->whenCounted('lines'),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (SaleLine $l) => [
                'id' => $l->id,
                'original_line_id' => $l->original_line_id,
                'product_id' => $l->product_id,
                'sku' => $l->sku,
                'name' => $l->name,
                'unit' => $l->unit,
                'tax_class' => $l->tax_class,
                'invoice_class' => $l->invoice_class,
                'sc_pwd_applied' => $l->sc_pwd_applied,
                'quantity' => (float) $l->quantity,
                'refunded_quantity' => $l->relationLoaded('refundLines') ? (float) SaleService::refundedQuantity($l) : null,
                'unit_price' => $l->unit_price,
                'gross_amount' => $l->gross_amount,
                'discount_amount' => $l->discount_amount,
                'vat_exempt_amount' => $l->vat_exempt_amount,
                'net_amount' => $l->net_amount,
                'vat_amount' => $l->vat_amount,
            ])),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn (SalePayment $p) => $p->only(['id', 'method', 'amount', 'reference']))),
            'original' => $this->whenLoaded('original', fn () => $this->original ? [
                'id' => $this->original->id, 'display_number' => $this->original->displayNumber(),
                'completed_at' => $this->original->completed_at?->toIso8601String(),
            ] : null),
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map(fn (Sale $r) => [
                'id' => $r->id, 'display_number' => $r->displayNumber(), 'total' => $r->total, 'reason' => $r->reason,
                'user' => $r->relationLoaded('user') ? $r->user->only(['id', 'name']) : null,
                'completed_at' => $r->completed_at?->toIso8601String(),
            ])),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }

    private static function mask(?string $value): ?string
    {
        return $value === null ? null : str_repeat('•', max(0, mb_strlen($value) - 4)).mb_substr($value, -4);
    }
}
