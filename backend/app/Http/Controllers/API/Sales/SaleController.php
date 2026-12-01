<?php

namespace App\Http\Controllers\API\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\CompleteSaleRequest;
use App\Http\Requests\Sales\RefundSaleRequest;
use App\Http\Resources\Sales\SaleResource;
use App\Models\Sale;
use App\Services\Sales\SaleService;
use App\Support\ListSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Thin controller: validate (Form Request) → SaleService → SaleResource.
class SaleController extends Controller
{
    public function __construct(private readonly SaleService $sales) {}

    // GET /sales?type=&terminal_id=&location_id=&user_id=&date_from=&date_to=&statutory=1&search=&per_page=&page=&sort=&order=
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', Sale::TYPES)],
            'terminal_id' => ['nullable', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'statutory' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ] + ListSort::rules(SaleService::SORTS));

        return SaleResource::collection($this->sales->paginate($filters));
    }

    public function show(Sale $sale): SaleResource
    {
        return new SaleResource($this->sales->show($sale));
    }

    // 201 when stored now, 200 when the same client_id was already stored (a retry)
    public function store(CompleteSaleRequest $request): JsonResponse
    {
        [$sale, $created] = $this->sales->complete($request->validated(), $request->user());

        return (new SaleResource($sale))->response()->setStatusCode($created ? 201 : 200);
    }

    public function refund(RefundSaleRequest $request, Sale $sale): JsonResponse
    {
        return (new SaleResource($this->sales->refund($sale, $request->validated(), $request->user())))
            ->response()->setStatusCode(201);
    }
}
