<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Cash put into (pay_in) or taken out of (pay_out) the drawer during a shift, or the drawer opened without a
// sale (no_sale, amount 0), always with a reason and who. Final.
#[Fillable(['shift_id', 'type', 'amount', 'reason', 'user_id'])]
class CashMovement extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = ['pay_in', 'pay_out', 'no_sale'];   // no_sale: the drawer opened without a sale (amount 0)

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
