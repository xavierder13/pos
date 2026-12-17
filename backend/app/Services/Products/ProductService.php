<?php

namespace App\Services\Products;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\SaleLine;
use App\Models\StockMovement;
use App\Support\ListSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// Products' business logic. Throw App\Exceptions\BusinessRuleException('message') for a refused action (→ 422).
class ProductService
{
    // the list's column-header sort keys
    public const SORTS = ['sku', 'name', 'price', 'active', 'created_at'];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function query(array $filters): Builder
    {
        $query = Product::query()
            ->with(['category:id,name', 'parent:id,name'])
            ->withCount('variants')
            ->when($filters['parent_id'] ?? null, fn ($q, $id) => $q->where('parent_id', $id))
            ->withSum('stockLevels as on_hand', 'quantity')
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")->orWhere('barcode', $search),
            ))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when(isset($filters['active']), fn ($q) => $q->where('active', $filters['active']))
            ->orderBy('name');

        return ListSort::apply($query, $filters, array_combine(self::SORTS, self::SORTS));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            if (array_key_exists('track_stock', $data) && ! $data['track_stock']) {
                $data['tracking'] = 'none';
            }
            $product = Product::create($data);
            $this->syncGroups($product, $data);
            $this->syncUnits($product, $data);

            return $this->find($product);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            if (isset($data['tracking']) && $data['tracking'] !== $product->tracking && $product->stockLevels()->where('quantity', '!=', 0)->exists()) {
                throw new BusinessRuleException('Change lot / serial tracking only when the product has no stock anywhere.');
            }
            if (! empty($data['parent_id']) && $product->variants()->exists()) {
                throw new BusinessRuleException('This product has variants of its own: it can\'t become a variant.');
            }
            $product->update($data);
            $this->syncGroups($product, $data);
            $this->syncUnits($product, $data);

            return $this->find($product);
        });
    }

    public function find(Product $product): Product
    {
        return $product->load(['category:id,name', 'parent:id,sku,name', 'modifierGroups:id,name', 'units',
            'variants' => fn ($q) => $q->select('id', 'parent_id', 'sku', 'name', 'variant_name', 'price', 'active')->orderBy('variant_name')])
            ->loadSum('stockLevels as on_hand', 'quantity');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncGroups(Product $product, array $data): void
    {
        if (array_key_exists('modifier_group_ids', $data)) {
            $product->modifierGroups()->sync(collect($data['modifier_group_ids'])->values()->mapWithKeys(fn ($id, $i) => [$id => ['sort' => $i]])->all());
        }
    }

    /**
     * The product's selling units as sent (the full list): kept by id, the rest removed (sold lines keep their unit's name
     * and factor). Only plain products: lot / serial tracking needs every piece counted in the base unit, and a product
     * with variants sells through them.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncUnits(Product $product, array $data): void
    {
        $units = $data['units'] ?? null;
        if ($units === null) {
            if (($product->tracking ?? 'none') !== 'none' && $product->units()->where('active', true)->exists()) {
                throw new BusinessRuleException('A product sold by lot or serial number is sold in its base unit only: remove its selling units first.');
            }

            return;
        }
        if ($units && ($product->tracking ?? 'none') !== 'none') {
            throw new BusinessRuleException('A product sold by lot or serial number is sold in its base unit only (no packs or boxes).');
        }
        if ($units && $product->variants()->exists()) {
            throw new BusinessRuleException('Give the units to each variant: this product sells through its variants.');
        }
        $existing = $product->units()->get()->keyBy('id');
        $keep = [];
        foreach (array_values($units) as $i => $u) {
            $row = ['name' => trim($u['name']), 'factor' => (string) $u['factor'], 'barcode' => $u['barcode'] ?? null,
                'price' => $u['price'] ?? null, 'active' => $u['active'] ?? true, 'sort' => $i];
            if (bccomp($row['factor'], '1', 3) === 0 && $row['price'] === null && $row['barcode'] === null) {
                throw new BusinessRuleException("Unit {$row['name']}: one of it is the base unit; give it its own barcode or price, or remove it.");
            }
            $unit = ! empty($u['id']) ? $existing->get((int) $u['id']) : null;
            if (! empty($u['id']) && ! $unit) {
                throw new BusinessRuleException("Unit {$row['name']} doesn't belong to this product.");
            }
            $unit ? $unit->update($row) : $unit = $product->units()->create($row);
            $keep[] = $unit->id;
        }
        $product->units()->whereNotIn('id', $keep)->delete();
    }

    public function delete(Product $product): void
    {
        if ($product->variants()->exists()) {
            throw new BusinessRuleException('This product has variants: delete or move them first.');
        }
        if (StockMovement::where('product_id', $product->id)->exists() || SaleLine::where('product_id', $product->id)->exists()) {
            throw new BusinessRuleException('This product has stock history: deactivate it instead of deleting it.');
        }

        $product->delete();
    }
}
