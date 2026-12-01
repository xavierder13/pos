<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// A tender on a sale (or the refund on a return). amount is what it paid of the sale; for cash,
// tendered is what was handed over (the difference is the sale's change).
#[Fillable(['sale_id', 'method', 'provider', 'amount', 'tendered', 'reference'])]
class SalePayment extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount' => 'integer', 'tendered' => 'integer'];
    }
}
