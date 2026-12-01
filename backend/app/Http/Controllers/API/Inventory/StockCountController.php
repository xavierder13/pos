<?php

namespace App\Http\Controllers\API\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\SaveStockCountRequest;
use App\Http\Requests\Inventory\StoreStockCountRequest;
use App\Http\Resources\Inventory\StockCountResource;
use App\Models\StockCount;
use App\Services\Inventory\StockCountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Stock counts: list / view (inventory-list), make a sheet, type counts, post, cancel (inventory-count).
class StockCountController extends Controller
{
    public function __construct(private readonly StockCountService $counts) {}

    // GET /inventory/counts?status=draft|posted|cancelled&location_id=&page=&per_page=
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:draft,posted,cancelled'],
            'location_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return StockCountResource::collection($this->counts->paginate($filters));
    }

    public function show(StockCount $count): StockCountResource
    {
        return new StockCountResource($this->counts->load($count));
    }

    public function store(StoreStockCountRequest $request): JsonResponse
    {
        $count = $this->counts->create($request->validated(), $request->user()->id);

        return (new StockCountResource($count))->additional(['message' => "{$count->number} created."])->response()->setStatusCode(201);
    }

    public function update(SaveStockCountRequest $request, StockCount $count): StockCountResource
    {
        $data = $request->validated();

        return (new StockCountResource($this->counts->saveCounts($count, $data['lines'], $data['note'] ?? null)))->additional(['message' => 'Counts saved.']);
    }

    public function post(Request $request, StockCount $count): StockCountResource
    {
        $count = $this->counts->post($count, $request->user()->id);

        return (new StockCountResource($count))->additional(['message' => "{$count->number} posted."]);
    }

    public function cancel(StockCount $count): StockCountResource
    {
        return (new StockCountResource($this->counts->cancel($count)))->additional(['message' => 'Count cancelled.']);
    }
}
