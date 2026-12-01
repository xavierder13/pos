<?php

namespace App\Http\Resources\Inventory;

use App\Models\StockLot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockLot */
class StockLotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lot_no' => $this->lot_no,
            'expiry_date' => $this->expiry_date?->toDateString(),
            'quantity' => (float) $this->quantity,
            'product' => $this->whenLoaded('product', fn () => $this->product?->only(['id', 'sku', 'name', 'unit'])),
            'location' => $this->whenLoaded('location', fn () => $this->location?->only(['id', 'code', 'name'])),
        ];
    }
}
