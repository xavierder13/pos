<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A cash drawer session on a terminal. Changed only by ShiftService; closed shifts are final.
#[Fillable(['terminal_id', 'user_id', 'status', 'opening_float', 'opened_at', 'closed_at', 'closed_by',
    'expected_cash', 'counted_cash', 'cash_count', 'cash_difference', 'z_number', 'summary', 'notes'])]
class Shift extends Model
{
    /** Philippine bills and coins in centavos, largest first (₱20 is a bill and a coin: one row). */
    public const DENOMINATIONS = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 100, 25, 5, 1];

    /**
     * A count by denomination as kept: largest first, no empty rows.
     *
     * @param  array<int, array{value: int, pieces: int}>  $count
     * @return list<array{value: int, pieces: int}>
     */
    public static function normalizeCount(array $count): array
    {
        $rows = array_values(array_filter(array_map(fn ($r) => ['value' => (int) $r['value'], 'pieces' => (int) $r['pieces']], $count), fn ($r) => $r['pieces'] > 0));
        usort($rows, fn ($a, $b) => $b['value'] <=> $a['value']);

        return $rows;
    }

    /**
     * The total of a count by denomination, in centavos.
     *
     * @param  array<int, array{value: int, pieces: int}>  $count
     */
    public static function countTotal(array $count): int
    {
        return array_sum(array_map(fn ($r) => (int) $r['value'] * (int) $r['pieces'], $count));
    }

    protected function casts(): array
    {
        return [
            'opening_float' => 'integer',
            'expected_cash' => 'integer',
            'counted_cash' => 'integer',
            'cash_count' => 'array',
            'cash_difference' => 'integer',
            'z_number' => 'integer',
            'summary' => 'array',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<CashMovement, $this> */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
