<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Quantity of one lot (batch) of a product at one location: a cache of its movements, changed only by
// TrackingService inside the ledger's transaction.
#[Fillable(['product_id', 'location_id', 'lot_no', 'expiry_date', 'quantity'])]
class StockLot extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'expiry_date' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
