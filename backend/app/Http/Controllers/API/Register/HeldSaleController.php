<?php

namespace App\Http\Controllers\API\Register;

use App\Http\Controllers\Controller;
use App\Http\Requests\Register\HoldSaleRequest;
use App\Http\Resources\Register\HeldSaleResource;
use App\Models\HeldSale;
use App\Models\Terminal;
use App\Services\Sales\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Held (parked) tickets, shared by the terminals of one store (register-use). The payload is the
// register's own ticket shape; the server only stores it.
class HeldSaleController extends Controller
{
    public function __construct(private readonly SaleService $sales) {}

    // GET /register/held?terminal_id= → tickets held at that terminal's store, newest first
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['terminal_id' => ['required', 'integer', 'exists:terminals,id']]);

        return HeldSaleResource::collection($this->sales->heldAt(Terminal::findOrFail($request->integer('terminal_id'))));
    }

    // POST /register/held → 201 (same id = replace)
    public function store(HoldSaleRequest $request): JsonResponse
    {
        $held = $this->sales->hold($request->validated(), $request->user());

        return (new HeldSaleResource($held))->additional(['message' => 'Sale held.'])->response()->setStatusCode(201);
    }

    public function destroy(HeldSale $heldSale): JsonResponse
    {
        $heldSale->delete();

        return response()->json(['message' => 'Held sale discarded.']);
    }
}
