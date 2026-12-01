<?php

namespace App\Http\Resources\Inventory;

use App\Models\StockCount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockCount */
class StockCountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : null;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'note' => $this->note,
            'location' => $this->whenLoaded('location', fn () => $this->location?->only(['id', 'code', 'name'])),
            'user' => $this->whenLoaded('user', fn () => $this->user?->only(['id', 'name'])),
            'poster' => $this->whenLoaded('poster', fn () => $this->poster?->only(['id', 'name'])),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'stock_document_id' => $this->stock_document_id,
            'lines_count' => $this->lines_count ?? $lines?->count(),
            'counted_count' => $this->counted_count ?? $lines?->whereNotNull('counted_quantity')->count(),
            'lines' => $lines?->map(fn ($l) => [
                'id' => $l->id,
                'product' => $l->product?->only(['id', 'sku', 'barcode', 'name', 'unit', 'category_id']),
                'expected_quantity' => (float) $l->expected_quantity,
                'counted_quantity' => $l->counted_quantity === null ? null : (float) $l->counted_quantity,
                'variance' => $l->variance === null ? null : (float) $l->variance,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
