<?php

namespace App\Services\Purchasing;

use App\Exceptions\BusinessRuleException;
use App\Models\ErpSetting;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockDocument;
use App\Models\Supplier;
use App\Services\Inventory\InventoryService;
use App\Support\Money;
use App\Support\Tx;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

// Purchase orders: a draft is edited freely; "order" sends it (no more edits); each delivery posts a
// stock receipt (RCV, linked to the PO, unit costs → product cost) and moves the status to partial or
// received. Cancel only before anything was received.
class PurchaseOrderService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<string, mixed>  $filters  search?, status?, supplier_id?, location_id?
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return PurchaseOrder::query()
            ->with(['supplier:id,code,name', 'location:id,code,name', 'user:id,name'])
            ->withCount('lines')
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where('number', 'like', "%{$s}%"))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->orderByDesc('id')
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    public function load(PurchaseOrder $po): PurchaseOrder
    {
        return $po->load(['supplier:id,code,name,phone,email,payment_terms', 'location:id,code,name', 'user:id,name',
            'lines' => fn ($q) => $q->orderBy('id'), 'lines.product:id,sku,name,unit,tracking',
            'receipts' => fn ($q) => $q->orderBy('id'), 'receipts.user:id,name']);
    }

    /**
     * @param  array<string, mixed>  $data  supplier_id, location_id, expected_date?, note?, lines[{product_id, quantity, unit_cost}]
     */
    public function create(array $data, int $userId): PurchaseOrder
    {
        ErpSetting::guardLocalStock('Purchasing');

        return Tx::run(function () use ($data, $userId) {
            $this->checkParties($data);
            $po = PurchaseOrder::create([
                'number' => 'TMP-'.bin2hex(random_bytes(8)), 'supplier_id' => $data['supplier_id'], 'location_id' => $data['location_id'],
                'expected_date' => $data['expected_date'] ?? null, 'note' => $data['note'] ?? null, 'user_id' => $userId, 'status' => 'draft',
            ]);
            $po->update(['number' => 'PO-'.str_pad((string) $po->id, 6, '0', STR_PAD_LEFT)]);
            $this->writeLines($po, $data['lines']);

            return $this->load($po);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseOrder $po, array $data): PurchaseOrder
    {
        return Tx::run(function () use ($po, $data) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            $this->mustBe($po, ['draft'], 'Only a draft can be edited.');
            $this->checkParties($data);
            $po->update(['supplier_id' => $data['supplier_id'], 'location_id' => $data['location_id'],
                'expected_date' => $data['expected_date'] ?? null, 'note' => $data['note'] ?? null]);
            $po->lines()->delete();
            $this->writeLines($po, $data['lines']);

            return $this->load($po);
        });
    }

    public function delete(PurchaseOrder $po): void
    {
        $this->mustBe($po, ['draft'], 'Only a draft can be deleted: cancel it instead.');
        $po->delete();
    }

    public function order(PurchaseOrder $po): PurchaseOrder
    {
        return Tx::run(function () use ($po) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            $this->mustBe($po, ['draft'], 'This order was already sent.');
            $po->update(['status' => 'ordered', 'ordered_at' => now()]);

            return $this->load($po);
        });
    }

    public function cancel(PurchaseOrder $po): PurchaseOrder
    {
        return Tx::run(function () use ($po) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            $this->mustBe($po, ['draft', 'ordered'], 'Only an order with nothing received can be cancelled.');
            $po->update(['status' => 'cancelled']);

            return $this->load($po);
        });
    }

    /**
     * A delivery: quantities per PO line (≤ what's still open), optional new unit cost.
     *
     * @param  array<string, mixed>  $data  reference?, note?, lines[{line_id, quantity, unit_cost?}]
     */
    public function receive(PurchaseOrder $po, array $data, int $userId): StockDocument
    {
        ErpSetting::guardLocalStock('Receiving stock');

        return Tx::run(function () use ($po, $data, $userId) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            $this->mustBe($po, ['ordered', 'partial'], 'Send the order before receiving it.');
            $lines = PurchaseOrderLine::where('purchase_order_id', $po->id)->lockForUpdate()->with('product:id,name')->get()->keyBy('id');

            $receipt = [];
            foreach ($data['lines'] as $req) {
                $line = $lines[$req['line_id']] ?? throw new BusinessRuleException('A line is not on this order.');
                $open = bcsub((string) $line->quantity, (string) $line->received_quantity, 3);
                $qty = (string) $req['quantity'];
                if (bccomp($qty, $open, 3) > 0) {
                    throw new BusinessRuleException("Only {$this->qty($open)} of {$line->product->name} is still to receive.");
                }
                $cost = (int) ($req['unit_cost'] ?? $line->unit_cost);
                $line->update(['received_quantity' => bcadd((string) $line->received_quantity, $qty, 3)]);
                $receipt[] = ['product_id' => $line->product_id, 'quantity' => $qty, 'unit_cost' => $cost,
                    'lot_no' => $req['lot_no'] ?? null, 'expiry_date' => $req['expiry_date'] ?? null, 'serials' => $req['serials'] ?? null];
            }

            $doc = $this->inventory->receive([
                'location_id' => $po->location_id, 'supplier_id' => $po->supplier_id, 'purchase_order_id' => $po->id,
                'reference' => $data['reference'] ?? null, 'note' => trim(($data['note'] ?? '').' ('.$po->number.')'), 'lines' => $receipt,
            ], $userId);

            $done = $lines->every(fn ($l) => bccomp((string) $l->fresh()->received_quantity, (string) $l->quantity, 3) >= 0);
            $po->update(['status' => $done ? 'received' : 'partial']);

            return $doc;
        });
    }

    /**
     * @param  array<int, array{product_id:int, quantity:string|float, unit_cost:int}>  $lines
     */
    private function writeLines(PurchaseOrder $po, array $lines): void
    {
        $total = 0;
        foreach ($lines as $l) {
            PurchaseOrderLine::create(['purchase_order_id' => $po->id, 'product_id' => $l['product_id'], 'quantity' => $l['quantity'], 'unit_cost' => $l['unit_cost']]);
            $total += Money::lineGross((int) $l['unit_cost'], (string) $l['quantity']);
        }
        $po->update(['total' => $total]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function checkParties(array $data): void
    {
        if (! Supplier::whereKey($data['supplier_id'])->where('active', true)->exists()) {
            throw new BusinessRuleException('Choose an active supplier.');
        }
        if (! Location::whereKey($data['location_id'])->where('active', true)->exists()) {
            throw new BusinessRuleException('Choose an active location.');
        }
    }

    /**
     * @param  array<int, string>  $statuses
     */
    private function mustBe(PurchaseOrder $po, array $statuses, string $message): void
    {
        if (! in_array($po->status, $statuses, true)) {
            throw new BusinessRuleException($message);
        }
    }

    private function qty(string $q): string
    {
        return rtrim(rtrim($q, '0'), '.') ?: '0';
    }
}
