<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use App\Models\Concerns\HasAttachments;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A sellable item. Money (price, cost) is integer centavos; quantities are decimal(12,3) so weighed
// items work. tax_class decides the VAT line on the invoice (vatable | exempt | zero_rated).
// A variant has a parent_id (the product that groups the variants on the register) and a variant_name;
// a product with active variants is not sold itself. Modifier groups add options at the till.
#[Fillable(['sku', 'barcode', 'name', 'description', 'category_id', 'parent_id', 'variant_name', 'unit', 'price', 'cost', 'tax_class',
    'sc_pwd_eligible', 'track_stock', 'tracking', 'reorder_level', 'active', 'erp_synced'])]
class Product extends Model
{
    use AuditsActivity, HasAttachments;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'cost' => 'integer',
            'sc_pwd_eligible' => 'boolean',
            'track_stock' => 'boolean',
            'reorder_level' => 'decimal:3',
            'active' => 'boolean',
            'erp_synced' => 'boolean',
        ];
    }

    public const TAX_CLASSES = ['vatable', 'exempt', 'zero_rated'];

    public const UNITS = ['pc', 'kg', 'g', 'L', 'mL', 'm', 'box', 'pack'];

    public const TRACKING = ['none', 'batch', 'serial'];

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    /** @return HasMany<Product, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(Product::class, 'parent_id');
    }

    /** @return BelongsToMany<ModifierGroup, $this> */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class)->withPivot('sort')->orderByPivot('sort');
    }

    /** @return HasMany<ProductUnit, $this> selling units besides the base one (pack, box, case) */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('sort')->orderBy('factor');
    }

    /** @return HasMany<StockLevel, $this> */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    // Approval hooks (optional): called by ApprovalService when this record's request is decided
    // public function onApprovalApproved(\App\Models\ApprovalRequest $request): void {}
    // public function onApprovalRejected(\App\Models\ApprovalRequest $request): void {}

    // the Audit Trail's module
    protected function auditLogName(): string
    {
        return 'Products';
    }
}
