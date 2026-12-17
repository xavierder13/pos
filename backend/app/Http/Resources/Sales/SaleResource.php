<?php

namespace App\Http\Resources\Sales;

use App\Models\Sale;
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
        $ref = fn ($r, array $fields) => $r ? $r->only($fields) : null;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'type' => $this->type,
            'status' => $this->status,
            'original' => $this->whenLoaded('original', fn () => $this->original ? [
                'id' => $this->original->id, 'number' => $this->original->number, 'completed_at' => $this->original->completed_at?->toIso8601String(),
            ] : null),
            'terminal' => $this->whenLoaded('terminal', fn () => $ref($this->terminal, ['id', 'code', 'name', 'machine_id', 'serial_no', 'ptu_number'])),
            'location' => $this->whenLoaded('location', fn () => $ref($this->location, ['id', 'code', 'name', 'address'])),
            'shift_id' => $this->shift_id,
            'user' => $this->whenLoaded('user', fn () => $ref($this->user, ['id', 'name'])),
            'approver' => $this->whenLoaded('approver', fn () => $ref($this->approver, ['id', 'name'])),
            'customer' => $this->whenLoaded('customer', fn () => $ref($this->customer, ['id', 'code', 'name', 'tin', 'address', 'points'])),
            'vat_registered' => $this->vat_registered,
            'issuer' => $this->issuer,
            'discount_pct' => (float) $this->discount_pct,
            'statutory_type' => $this->statutory_type,
            'statutory_id_no' => $this->statutory_id_no,
            'statutory_name' => $this->statutory_name,
            'subtotal' => $this->subtotal,
            'discount_amount' => $this->discount_amount,
            'statutory_discount' => $this->statutory_discount,
            'vat_exemption' => $this->vat_exemption,
            'vatable_sales' => $this->vatable_sales,
            'vat_amount' => $this->vat_amount,
            'exempt_sales' => $this->exempt_sales,
            'zero_rated_sales' => $this->zero_rated_sales,
            'total' => $this->total,
            'paid_amount' => $this->paid_amount,
            'change_amount' => $this->change_amount,
            'points_earned' => $this->points_earned,
            'points_redeemed' => $this->points_redeemed,
            'reason' => $this->reason,
            'note' => $this->note,
            'stock_document_id' => $this->stock_document_id,
            'lines_count' => $this->whenCounted('lines'),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => [
                'id' => $l->id, 'product_id' => $l->product_id, 'original_line_id' => $l->original_line_id,
                'sku' => $l->sku, 'name' => $l->name, 'unit' => $l->unit, 'unit_id' => $l->unit_id, 'unit_factor' => (string) $l->unit_factor, 'tax_class' => $l->tax_class, 'sc_pwd_eligible' => $l->sc_pwd_eligible,
                'price' => $l->price, 'modifiers' => $l->modifiers ?? [], 'lots' => $l->lots ?? [], 'serials' => $l->serials ?? [], 'quantity' => (float) $l->quantity, 'gross' => $l->gross,
                'discount_amount' => $l->discount_amount, 'statutory_discount' => $l->statutory_discount,
                'vat_exemption' => $l->vat_exemption, 'vat_amount' => $l->vat_amount, 'net_total' => $l->net_total,
                'returned_quantity' => (float) $l->returned_quantity, 'restock' => $l->restock,
            ])),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($p) => $p->only(['id', 'method', 'provider', 'amount', 'tendered', 'reference']))),
            'returns' => $this->whenLoaded('returns', fn () => $this->returns->map(fn ($r) => [
                'id' => $r->id, 'number' => $r->number, 'total' => $r->total, 'completed_at' => $r->completed_at?->toIso8601String(),
            ])),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voider' => $this->whenLoaded('voider', fn () => $ref($this->voider, ['id', 'name'])),
            'void_reason' => $this->void_reason,
        ];
    }
}
