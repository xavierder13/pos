<?php

namespace App\Http\Resources\Shifts;

use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Shift */
class ShiftResource extends JsonResource
{
    /** @var array<string, mixed>|null the X / Z reading, set by the controller */
    public ?array $report = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = fn ($u) => $u ? ['id' => $u->id, 'name' => $u->name] : null;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'terminal' => $this->whenLoaded('terminal', fn () => [
                'id' => $this->terminal->id, 'code' => $this->terminal->code, 'name' => $this->terminal->name,
                'location' => $this->terminal->relationLoaded('location') && $this->terminal->location
                    ? ['id' => $this->terminal->location->id, 'code' => $this->terminal->location->code, 'name' => $this->terminal->location->name] : null,
            ]),
            'user' => $this->whenLoaded('user', fn () => $user($this->user)),
            'closer' => $this->whenLoaded('closer', fn () => $user($this->closer)),
            'opening_float' => $this->opening_float,
            'opened_at' => $this->opened_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'expected_cash' => $this->expected_cash,
            'counted_cash' => $this->counted_cash,
            'cash_count' => $this->cash_count,
            'cash_difference' => $this->cash_difference,
            'z_number' => $this->z_number,
            'notes' => $this->notes,
            'cash_movements' => $this->whenLoaded('cashMovements', fn () => $this->cashMovements->map(fn ($m) => [
                'id' => $m->id, 'type' => $m->type, 'amount' => $m->amount, 'reason' => $m->reason,
                'user' => $user($m->user), 'created_at' => $m->created_at?->toIso8601String(),
            ])),
            'report' => $this->when($this->report !== null, fn () => $this->report),
        ];
    }
}
