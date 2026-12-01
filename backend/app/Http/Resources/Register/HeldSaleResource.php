<?php

namespace App\Http\Resources\Register;

use App\Models\HeldSale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HeldSale */
class HeldSaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'payload' => $this->payload,
            'total' => $this->total,
            'user' => $this->whenLoaded('user', fn () => $this->user?->only(['id', 'name'])),
            'terminal' => $this->whenLoaded('terminal', fn () => $this->terminal?->only(['id', 'code'])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
