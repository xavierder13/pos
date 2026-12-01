<?php

namespace App\Http\Controllers\API\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\PurchaseOrderRequest;
use App\Http\Requests\Purchasing\ReceivePurchaseOrderRequest;
use App\Http\Resources\Inventory\StockDocumentResource;
use App\Http\Resources\Purchasing\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Services\Purchasing\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Purchase orders: list / view (purchase-order-list), draft create (purchase-order-create), edit /
// send / cancel / delete a draft (purchase-order-edit), receive a delivery (purchase-order-receive).
class PurchaseOrderController extends Controller
{
    public function __construct(private readonly PurchaseOrderService $orders) {}

    // GET /purchase-orders?search=&status=&supplier_id=&location_id=&page=&per_page=
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', PurchaseOrder::STATUSES)],
            'supplier_id' => ['nullable', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return PurchaseOrderResource::collection($this->orders->paginate($filters));
    }

    public function show(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return new PurchaseOrderResource($this->orders->load($purchaseOrder));
    }

    public function store(PurchaseOrderRequest $request): JsonResponse
    {
        $po = $this->orders->create($request->validated(), $request->user()->id);

        return (new PurchaseOrderResource($po))->additional(['message' => "{$po->number} saved as a draft."])->response()->setStatusCode(201);
    }

    public function update(PurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return (new PurchaseOrderResource($this->orders->update($purchaseOrder, $request->validated())))->additional(['message' => 'Order saved.']);
    }

    public function destroy(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->orders->delete($purchaseOrder);

        return response()->json(['message' => 'Draft deleted.']);
    }

    public function order(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return (new PurchaseOrderResource($this->orders->order($purchaseOrder)))->additional(['message' => 'Order sent: it can now be received.']);
    }

    public function cancel(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return (new PurchaseOrderResource($this->orders->cancel($purchaseOrder)))->additional(['message' => 'Order cancelled.']);
    }

    // POST /purchase-orders/{po}/receive { reference?, note?, lines: [{ line_id, quantity > 0, unit_cost? }] } → 201 the receipt
    public function receive(ReceivePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $data = $request->validated();
        $doc = $this->orders->receive($purchaseOrder, $data, $request->user()->id);

        return (new StockDocumentResource($doc))->additional(['message' => "{$doc->number} posted."])->response()->setStatusCode(201);
    }
}
