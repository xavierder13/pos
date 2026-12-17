<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessRuleException;
use App\Models\ErpSetting;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Support\Tx;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

// Stock counts: a sheet of products for one location (expected = on hand when made), counts typed in
// while it's a draft, then posted: each counted line's variance is taken against on hand AT POSTING
// (sales may have happened meanwhile) and written as one `adjustment` document with reason `count`,
// so the ledger stays the only truth. Lines left blank are not touched.
class StockCountService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<string, mixed>  $filters  status?, location_id?
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return StockCount::query()
            ->with(['location:id,code,name', 'user:id,name'])
            ->withCount(['lines', 'lines as counted_count' => fn ($q) => $q->whereNotNull('counted_quantity')])
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->orderByDesc('id')
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    public function load(StockCount $count): StockCount
    {
        return $count->load(['location:id,code,name', 'user:id,name', 'poster:id,name',
            'lines' => fn ($q) => $q->join('products', 'products.id', '=', 'stock_count_lines.product_id')
                ->orderBy('products.name')->select('stock_count_lines.*'),
            'lines.product:id,sku,barcode,name,unit,category_id']);
    }

    /**
     * @param  array<string, mixed>  $data  location_id, category_id?, note?
     */
    public function create(array $data, int $userId): StockCount
    {
        ErpSetting::guardLocalStock('Counting stock');

        return Tx::run(function () use ($data, $userId) {
            $location = Location::findOrFail($data['location_id']);
            if (! $location->active) {
                throw new BusinessRuleException("{$location->name} is inactive.");
            }
            // serial-numbered products are checked unit by unit (Lots & serials), not on a count sheet
            $ids = Product::where('track_stock', true)->where('active', true)->where('tracking', '!=', 'serial')
                ->when($data['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
                ->pluck('id')->all();
            if (! $ids) {
                throw new BusinessRuleException('No stock-tracked products to count.');
            }

            $count = StockCount::create(['number' => 'TMP-'.bin2hex(random_bytes(8)), 'location_id' => $location->id,
                'note' => $data['note'] ?? null, 'user_id' => $userId, 'status' => 'draft']);
            $count->update(['number' => 'CNT-'.str_pad((string) $count->id, 6, '0', STR_PAD_LEFT)]);
            foreach ($this->inventory->onHand($location->id, $ids) as $productId => $qty) {
                StockCountLine::create(['stock_count_id' => $count->id, 'product_id' => $productId, 'expected_quantity' => $qty]);
            }

            return $this->load($count);
        });
    }

    /**
     * Save typed counts (null clears a line).
     *
     * @param  array<int, array{line_id:int, counted_quantity:string|float|null}>  $lines
     */
    public function saveCounts(StockCount $count, array $lines, ?string $note): StockCount
    {
        return Tx::run(function () use ($count, $lines, $note) {
            $count = StockCount::lockForUpdate()->findOrFail($count->id);
            $this->mustBeDraft($count);
            foreach ($lines as $l) {
                StockCountLine::where('stock_count_id', $count->id)->whereKey($l['line_id'])
                    ->update(['counted_quantity' => $l['counted_quantity'] === null ? null : (string) $l['counted_quantity']]);
            }
            if ($note !== null) {
                $count->update(['note' => $note]);
            }

            return $this->load($count);
        });
    }

    public function post(StockCount $count, int $userId): StockCount
    {
        ErpSetting::guardLocalStock('Counting stock');

        return Tx::run(function () use ($count, $userId) {
            $count = StockCount::lockForUpdate()->findOrFail($count->id);
            $this->mustBeDraft($count);
            $lines = $count->lines()->whereNotNull('counted_quantity')->get();
            if ($lines->isEmpty()) {
                throw new BusinessRuleException('Nothing is counted yet.');
            }

            $onHand = $this->inventory->lockedOnHand($count->location_id, $lines->pluck('product_id')->all());
            $variances = [];
            foreach ($lines as $line) {
                $variance = bcsub((string) $line->counted_quantity, $onHand[$line->product_id], 3);
                $line->update(['variance' => $variance]);
                $variances[$line->product_id] = $variance;
            }
            // batch products: a shortfall comes off first-expiry-first-out; a surplus goes to lot "COUNT"
            $variances = collect($variances)->map(fn ($v, $pid) => ['product_id' => $pid, 'quantity' => $v, 'track' => bccomp((string) $v, '0', 3) > 0 ? ['lot_no' => 'COUNT'] : []])->values()->all();
            $doc = $this->inventory->postSystem('adjustment', $count->location_id, $userId, $variances,
                ['reason' => 'count', 'reference' => $count->number, 'note' => $count->note]);

            $count->update(['status' => 'posted', 'posted_at' => now(), 'posted_by' => $userId, 'stock_document_id' => $doc?->id]);

            return $this->load($count);
        });
    }

    public function cancel(StockCount $count): StockCount
    {
        $this->mustBeDraft($count);
        $count->update(['status' => 'cancelled']);

        return $this->load($count);
    }

    private function mustBeDraft(StockCount $count): void
    {
        if ($count->status !== 'draft') {
            throw new BusinessRuleException("{$count->number} is {$count->status}.");
        }
    }
}
