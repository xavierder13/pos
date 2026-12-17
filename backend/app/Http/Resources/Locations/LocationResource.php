<?php

namespace App\Http\Resources\Locations;

use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Location */
class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'erp_store_code' => $this->erp_store_code,
            'bir_branch_code' => $this->bir_branch_code,
            'name' => $this->name,
            'type' => $this->type,
            'address' => $this->address,
            'active' => $this->active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
