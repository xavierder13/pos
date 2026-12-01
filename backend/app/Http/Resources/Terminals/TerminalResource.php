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
            'location' => $this->whenLoaded('location', fn () => [
                'id' => $this->location->id, 'code' => $this->location->code, 'name' => $this->location->name,
            ]),
            'machine_id' => $this->machine_id,
            'serial_no' => $this->serial_no,
            'ptu_no' => $this->ptu_no,
            // the running grand totals are for whoever manages terminals, not every cashier picking a till
            $this->mergeWhen((bool) $request->user()?->can('terminal-list'), fn () => [
                'last_invoice_no' => $this->last_invoice_no,
                'last_refund_no' => $this->last_refund_no,
                'accumulated_sales' => $this->accumulated_sales,
                'accumulated_refunds' => $this->accumulated_refunds,
            ]),
            'active' => $this->active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
