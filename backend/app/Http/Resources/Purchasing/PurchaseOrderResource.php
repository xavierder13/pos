<?php

namespace App\Http\Resources\Purchasing;

use App\Models\PurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PurchaseOrder */
class PurchaseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier?->only(['id', 'code', 'name', 'phone', 'email', 'payment_terms'])),
            'location' => $this->whenLoaded('location', fn () => $this->location?->only(['id', 'code', 'name'])),
            'user' => $this->whenLoaded('user', fn () => $this->user?->only(['id', 'name'])),
            'expected_date' => $this->expected_date?->toDateString(),
            'note' => $this->note,
            'total' => $this->total,
            'ordered_at' => $this->ordered_at?->toIso8601String(),
            'lines_count' => $this->whenCounted('lines'),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => [
                'id' => $l->id, 'product_id' => $l->product_id, 'product' => $l->product?->only(['id', 'sku', 'name', 'unit', 'tracking']),
                'quantity' => (float) $l->quantity, 'received_quantity' => (float) $l->received_quantity, 'unit_cost' => $l->unit_cost,
            ])),
            'receipts' => $this->whenLoaded('receipts', fn () => $this->receipts->map(fn ($d) => [
                'id' => $d->id, 'number' => $d->number, 'reference' => $d->reference, 'user' => $d->user?->only(['id', 'name']),
                'created_at' => $d->created_at?->toIso8601String(),
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
