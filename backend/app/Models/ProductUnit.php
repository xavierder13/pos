<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A selling unit of a product (Pack of 6, Box of 12): its own barcode and price; stock moves factor × quantity in the
// product's base unit. price null = factor × the product's price (rounded to the centavo).
#[Fillable(['product_id', 'name', 'factor', 'barcode', 'price', 'erp_uom', 'active', 'sort'])]
class ProductUnit extends Model
{
    use AuditsActivity;

    protected function casts(): array
    {
        return ['factor' => 'decimal:3', 'price' => 'integer', 'active' => 'boolean', 'sort' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** What one of this unit sells for, in centavos. */
    public function priceFrom(int $basePrice): int
    {
        return $this->price ?? Money::mulDiv($basePrice, Money::thousandths((string) $this->factor), 1000);
    }

    protected function auditLogName(): string
    {
        return 'Products';
    }
}
