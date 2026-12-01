<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A parked ticket (the register's own shape in payload), shared by the store's terminals.
// Not a sale: nothing is numbered, charged or moved until it is resumed and completed.
#[Fillable(['id', 'location_id', 'terminal_id', 'user_id', 'label', 'payload', 'total'])]
class HeldSale extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['payload' => 'array', 'total' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }
}
