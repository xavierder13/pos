<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A line of a sale or refund: the product as sold (snapshot) and its share of every sale amount.
#[Fillable(['sale_id', 'original_line_id', 'product_id', 'sku', 'name', 'unit', 'tax_class', 'invoice_class', 'sc_pwd_applied',
    'quantity', 'unit_price', 'gross_amount', 'discount_amount', 'vat_exempt_amount', 'net_amount', 'vat_amount'])]
class SaleLine extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sc_pwd_applied' => 'boolean',
            'quantity' => 'decimal:3',
            'unit_price' => 'integer',
            'gross_amount' => 'integer',
            'discount_amount' => 'integer',
            'vat_exempt_amount' => 'integer',
            'net_amount' => 'integer',
            'vat_amount' => 'integer',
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

    /**
     * refund lines pointing at this sold line
     *
     * @return HasMany<SaleLine, $this>
     */
    public function refundLines(): HasMany
    {
        return $this->hasMany(SaleLine::class, 'original_line_id');
    }
}
