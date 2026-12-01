<?php

namespace App\Http\Resources\Inventory;

use App\Models\StockSerial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockSerial */
class StockSerialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'serial' => $this->serial,
            'status' => $this->status,
            'product' => $this->whenLoaded('product', fn () => $this->product?->only(['id', 'sku', 'name'])),
            'location' => $this->whenLoaded('location', fn () => $this->location?->only(['id', 'code', 'name'])),
            'sale' => $this->whenLoaded('saleLine', fn () => $this->saleLine?->sale ? [
                'id' => $this->saleLine->sale->id, 'number' => $this->saleLine->sale->number,
                'completed_at' => $this->saleLine->sale->completed_at?->toIso8601String(),
            ] : null),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
