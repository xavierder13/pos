<?php

namespace App\Http\Controllers\API\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\CompleteSaleRequest;
use App\Http\Requests\Sales\SaleReturnRequest;
use App\Http\Requests\Sales\VoidSaleRequest;
use App\Http\Resources\Sales\SaleResource;
use App\Models\Sale;
use App\Services\Sales\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Sales & returns: complete (register-use), list / view (sale-list | sale-return | register-use for
// reprints), void (sale-void), return (sale-return). A sale is never edited.
class SaleController extends Controller
{
    public function __construct(private readonly SaleService $sales) {}

    // GET /sales?search=&type=sale|return&status=completed|voided&statutory=1&terminal_id=&location_id=&user_id=&customer_id=&shift_id=&date_from=&date_to=&page=&per_page=
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:sale,return'],
            'status' => ['nullable', 'in:completed,voided'],
            'statutory' => ['nullable', 'boolean'],
            'terminal_id' => ['nullable', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'shift_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return SaleResource::collection($this->sales->query($filters)->paginate(min((int) ($filters['per_page'] ?? 20), 100)));
    }

    public function show(Sale $sale): SaleResource
    {
        return new SaleResource($this->sales->load($sale));
    }

    // POST /sales → 201 (200 when the same id was already completed: a retry)
    public function store(CompleteSaleRequest $request): JsonResponse
    {
        $existed = Sale::whereKey($request->input('id'))->exists();
        $sale = $this->sales->complete($request->validated(), $request->user());

        return (new SaleResource($sale))->additional(['message' => "Sale {$sale->number} completed."])
            ->response()->setStatusCode($existed ? 200 : 201);
    }

    // POST /sales/{sale}/void { reason }
    public function void(VoidSaleRequest $request, Sale $sale): SaleResource
    {
        $data = $request->validated();

        return (new SaleResource($this->sales->void($sale, $data['reason'], $request->user())))
            ->additional(['message' => "{$sale->number} voided."]);
    }

    // POST /sales/{sale}/returns → 201 the return document
    public function storeReturn(SaleReturnRequest $request, Sale $sale): JsonResponse
    {
        $return = $this->sales->createReturn($sale, $request->validated(), $request->user());

        return (new SaleResource($return))->additional(['message' => "Return {$return->number} completed."])
            ->response()->setStatusCode(201);
    }

    // GET /sales/lookup?number= → one sale by its exact number (the register's Return button)
    public function lookup(Request $request): SaleResource|JsonResponse
    {
        $request->validate(['number' => ['required', 'string', 'max:40']]);
        $sale = Sale::where('number', strtoupper(trim($request->string('number'))))->first();
        if (! $sale) {
            return response()->json(['message' => 'No sale with that number.'], 404);
        }

        return new SaleResource($this->sales->load($sale));
    }
}
