<?php

namespace App\Http\Controllers\API\Register;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\Terminal;
use Illuminate\Http\JsonResponse;

// GET /register/catalog → everything the sell screen needs in one call: active categories, active
// products (price in centavos, tax class), the active terminals (tills) at active stores, the VAT
// rate and the statutory discounts (config/pos.php) that SaleCalculator applies.
// Loads the whole active catalog: fine for small/medium stores; a large catalog will need
// search-as-you-type instead (noted in the roadmap).
class RegisterCatalogController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'categories' => Category::where('active', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::where('active', true)->orderBy('name')
                ->get(['id', 'sku', 'barcode', 'name', 'category_id', 'unit', 'price', 'tax_class', 'sc_pwd_eligible', 'track_stock']),
            'locations' => Location::where('active', true)->where('type', 'store')->orderBy('name')->get(['id', 'code', 'name']),
            'terminals' => Terminal::where('active', true)
                ->whereHas('location', fn ($q) => $q->where('active', true)->where('type', 'store'))
                ->with('location:id,code,name')->orderBy('code')->get(['id', 'code', 'name', 'location_id']),
            'vat_rate_bp' => (int) config('pos.vat_rate_bp'),
            'statutory_discounts' => collect(config('pos.statutory_discounts'))
                ->map(fn ($d, $type) => ['type' => $type, 'label' => $d['label'], 'rate_bp' => $d['rate_bp'], 'vat_exempt' => $d['vat_exempt']])
                ->values(),
        ]);
    }
}
