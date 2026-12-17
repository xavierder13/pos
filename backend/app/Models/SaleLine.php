<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A line of a sale or return: a snapshot of the product at the time and its share of every amount
// (lines add up exactly to the sale's totals). returned_quantity grows as returns are made against it.
#[Fillable(['sale_id', 'product_id', 'original_line_id', 'sku', 'name', 'unit', 'unit_id', 'unit_factor', 'tax_class', 'sc_pwd_eligible', 'price', 'modifiers', 'lots', 'serials',
    'quantity', 'gross', 'discount_amount', 'statutory_discount', 'vat_exemption', 'vat_amount', 'net_total',
    'returned_quantity', 'restock'])]
class SaleLine extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'sc_pwd_eligible' => 'boolean',
            'price' => 'integer',
            'modifiers' => 'array',
            'lots' => 'array',
            'serials' => 'array',
            'quantity' => 'decimal:3',
            'unit_factor' => 'decimal:3',
            'gross' => 'integer',
            'discount_amount' => 'integer',
            'statutory_discount' => 'integer',
            'vat_exemption' => 'integer',
            'vat_amount' => 'integer',
            'net_total' => 'integer',
            'returned_quantity' => 'decimal:3',
            'restock' => 'boolean',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
