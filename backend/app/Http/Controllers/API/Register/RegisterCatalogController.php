<?php

namespace App\Http\Controllers\API\Register;

use App\Http\Controllers\API\Settings\StoreSettingController;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Location;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Terminal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

// GET /register/catalog → everything the sell screen needs in one call: active categories, active
// products (price in centavos, tax class, parent_id / variant_name, modifier_group_ids), active modifier groups
// with their options, the active store locations and their active terminals,
// and the store settings (VAT mode, statutory discount, discount limit, loyalty).
// A large catalog (more active products than config app.register_catalog_limit) is not sent: `large_catalog`
// is true and the register searches GET /register/products as the cashier types.
class RegisterCatalogController extends Controller
{
    public const FIELDS = ['id', 'sku', 'barcode', 'name', 'category_id', 'parent_id', 'variant_name', 'unit', 'price', 'tax_class', 'sc_pwd_eligible', 'track_stock', 'tracking'];

    public function __invoke(): JsonResponse
    {
        $large = Product::where('active', true)->count() > config('app.register_catalog_limit');

        return response()->json([
            'large_catalog' => $large,
            'categories' => Category::where('active', true)->orderBy('name')->get(['id', 'name']),
            'products' => $large ? [] : self::shape(Product::where('active', true)->orderBy('name')->with(['modifierGroups:id', 'units' => fn ($q) => $q->where('active', true)])->get(self::FIELDS)),
            'modifier_groups' => ModifierGroup::where('active', true)->with(['modifiers' => fn ($q) => $q->where('active', true)])->orderBy('name')->get()
                ->map(fn (ModifierGroup $g) => $g->only(['id', 'name', 'min_select', 'max_select']) + ['modifiers' => $g->modifiers->map->only(['id', 'name', 'price'])]),
            'locations' => Location::where('active', true)->where('type', 'store')->orderBy('name')->get(['id', 'code', 'name']),
            'terminals' => Terminal::where('active', true)->whereHas('location', fn ($q) => $q->where('active', true))
                ->orderBy('code')->get(['id', 'code', 'name', 'location_id']),
            'settings' => StoreSettingController::shape(StoreSetting::current()),
        ]);
    }

    // GET /register/products?search=&category_id=&parent_id= → up to 60 active products (large catalogs):
    // an exact barcode / SKU first, then name / SKU matches; variants_count tells the register to ask which one.
    public function products(Request $request): JsonResponse
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'parent_id' => ['nullable', 'integer'],
        ]);
        $search = trim($f['search'] ?? '');
        $rows = Product::where('active', true)
            ->with(['modifierGroups:id', 'units' => fn ($q) => $q->where('active', true)])->withCount(['variants' => fn ($q) => $q->where('active', true)])
            ->when($f['parent_id'] ?? null, fn ($q, $id) => $q->where('parent_id', $id), fn ($q) => $q->when($search === '', fn ($q) => $q->whereNull('parent_id')))
            ->when($f['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('barcode', $search)->orWhere('sku', $search)
                ->orWhereHas('units', fn ($u) => $u->where('barcode', $search)->where('active', true))
                ->orWhere('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('sku', 'like', addcslashes($search, '%_\\').'%')))
            ->orderByRaw('CASE WHEN barcode = ? OR sku = ? OR EXISTS (SELECT 1 FROM product_units pu WHERE pu.product_id = products.id AND pu.barcode = ?) THEN 0 ELSE 1 END',
                [$search, $search, $search])->orderBy('name')
            ->limit(60)->get([...self::FIELDS]);

        return response()->json(['data' => self::shape($rows)]);
    }

    /**
     * @param  Collection<int, Product>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private static function shape($rows)
    {
        // units: the selling units (pack, box …) at their selling price; a scan of a unit's barcode adds that unit
        return $rows->map(fn (Product $p) => $p->only(self::FIELDS) + ['modifier_group_ids' => $p->modifierGroups->pluck('id')]
            + ['units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor, 'barcode' => $u->barcode,
                'price' => $u->priceFrom((int) $p->price)])->values()]
            + (isset($p->variants_count) ? ['variants_count' => $p->variants_count] : []));
    }
}
