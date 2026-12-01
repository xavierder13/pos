<?php

namespace App\Http\Resources\Terminals;

use App\Models\Terminal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Terminal */
class TerminalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'location_id' => $this->location_id,
            'location' => $this->whenLoaded('location', fn () => ['id' => $this->location->id, 'code' => $this->location->code, 'name' => $this->location->name]),
            'machine_id' => $this->machine_id,
            'serial_no' => $this->serial_no,
            'ptu_number' => $this->ptu_number,
            'next_invoice_no' => $this->next_invoice_no,
            'next_return_no' => $this->next_return_no,
            'next_z_no' => $this->next_z_no,
            'grand_total' => $this->grand_total,
            'open_shift' => $this->whenLoaded('openShift', fn () => $this->openShift ? [
                'id' => $this->openShift->id, 'opened_at' => $this->openShift->opened_at?->toIso8601String(),
                'user' => $this->openShift->user ? ['id' => $this->openShift->user->id, 'name' => $this->openShift->user->name] : null,
            ] : null),
            'active' => $this->active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
