<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// The header of a stock change: receipt (RCV), adjustment (ADJ), transfer (TRF), opening (OPN), and the
// ones sales write: sale (SAL), return (RTN, restocked lines), void (VOD, a voided sale put back).
// Its movements are the lines. Posted documents are final.
#[Fillable(['number', 'type', 'location_id', 'to_location_id', 'reason', 'supplier', 'supplier_id', 'purchase_order_id', 'sale_id', 'reference', 'note', 'user_id'])]
class StockDocument extends Model
{
    public const PREFIXES = ['receipt' => 'RCV', 'adjustment' => 'ADJ', 'transfer' => 'TRF', 'opening' => 'OPN',
        'sale' => 'SAL', 'return' => 'RTN', 'void' => 'VOD'];

    public const TYPES = ['receipt', 'adjustment', 'transfer', 'opening', 'sale', 'return', 'void'];

    public const REASONS = ['damaged', 'expired', 'lost', 'found', 'correction', 'count', 'internal_use'];

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplierRecord(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
