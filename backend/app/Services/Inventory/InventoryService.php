<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessRuleException;
use App\Models\ErpSetting;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockDocument;
use App\Models\StockLevel;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\StockSerial;
use App\Models\Supplier;
use App\Services\Sales\LocalDay;
use App\Support\ListSort;
use App\Support\Tx;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// The stock ledger (pos-domain → areas/catalog-inventory.md). Every change is a StockDocument with
// StockMovement lines, written with the StockLevel cache in ONE transaction, the level row locked
// (lockForUpdate) so two tills can't lose an update. Posted documents are final: a mistake is fixed
// by another adjustment. Stock may go negative (sales must not stop): it is flagged, not refused,
// except for adjustments and transfers, which a person types and can correct.
class InventoryService
{
    public const STOCK_SORTS = ['sku', 'name', 'quantity'];

    public function __construct(private readonly TrackingService $tracking) {}

    // ── reading ──────────────────────────────────────────────────

    /**
     * Products with their quantity at one location (or summed over all), stock-tracked only.
     *
     * @param  array<string, mixed>  $filters  location_id?, search?, category_id?, status? (low|out|negative), sort, order
     */
    public function stock(array $filters): LengthAwarePaginator
    {
        $locationId = $filters['location_id'] ?? null;
        $levels = StockLevel::query()
            ->selectRaw('product_id, SUM(quantity) as quantity')
            ->when($locationId, fn ($q) => $q->where('location_id', $locationId))
            ->groupBy('product_id');

        $query = Product::query()
            ->select('products.id', 'products.sku', 'products.barcode', 'products.name', 'products.unit', 'products.category_id',
                'products.reorder_level', 'products.cost', 'products.price', 'products.active')
            ->selectRaw('COALESCE(lv.quantity, 0) as quantity')
            ->leftJoinSub($levels, 'lv', 'lv.product_id', '=', 'products.id')
            ->with('category:id,name')
            ->where('products.track_stock', true)
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('products.name', 'like', "%{$s}%")->orWhere('products.sku', 'like', "%{$s}%")->orWhere('products.barcode', $s)))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('products.category_id', $id))
            ->when(($filters['status'] ?? null) === 'low', fn ($q) => $q->whereRaw('COALESCE(lv.quantity, 0) <= products.reorder_level'))
            ->when(($filters['status'] ?? null) === 'out', fn ($q) => $q->whereRaw('COALESCE(lv.quantity, 0) <= 0'))
            ->when(($filters['status'] ?? null) === 'negative', fn ($q) => $q->whereRaw('COALESCE(lv.quantity, 0) < 0'))
            ->orderBy('products.name');

        return ListSort::apply($query, $filters, ['sku' => 'products.sku', 'name' => 'products.name', 'quantity' => 'quantity'])
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * Product × location pairs at or below the product's reorder level (dashboard), emptiest first.
     * Per location, not summed: a store that ran out must show even if the warehouse is full.
     *
     * @return Collection<int, StockLevel>
     */
    public function lowStock(?int $locationId, int $limit = 8): Collection
    {
        return StockLevel::query()
            ->select('stock_levels.*')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->where('products.active', true)->where('products.track_stock', true)->where('locations.active', true)
            ->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level')
            ->when($locationId, fn ($q) => $q->where('stock_levels.location_id', $locationId))
            ->with(['product:id,sku,name,unit,reorder_level', 'location:id,code,name'])
            ->orderBy('stock_levels.quantity')->orderBy('products.name')
            ->limit($limit)
            ->get();
    }

    /**
     * Quantity per location for one product.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function levelsFor(Product $product): Collection
    {
        $levels = StockLevel::where('product_id', $product->id)->pluck('quantity', 'location_id');

        return Location::orderBy('name')->get()->map(fn (Location $l) => [
            'location' => ['id' => $l->id, 'code' => $l->code, 'name' => $l->name, 'type' => $l->type, 'active' => $l->active],
            'quantity' => (float) ($levels[$l->id] ?? 0),
        ])->filter(fn ($row) => $row['location']['active'] || $row['quantity'] != 0)->values();
    }

    /**
     * The ledger, newest first.
     *
     * @param  array<string, mixed>  $filters  product_id?, location_id?, type?, date_from?, date_to?
     */
    public function movements(array $filters): LengthAwarePaginator
    {
        return StockMovement::query()
            ->with(['product:id,sku,name,unit,tracking', 'lot:id,lot_no,expiry_date', 'location:id,code,name', 'document:id,number,type,reason,reference,supplier,note,user_id,location_id,to_location_id', 'document.user:id,name'])
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->whereHas('document', fn ($d) => $d->where('type', $t)))
            ->when($filters['date_from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['date_to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->orderByDesc('id')
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * @param  array<string, mixed>  $filters  type?, location_id?, search? (number / reference / supplier)
     * @return Builder<StockDocument>
     */
    public function documentsQuery(array $filters): Builder
    {
        return StockDocument::query()
            ->with(['location:id,code,name', 'toLocation:id,code,name', 'user:id,name'])
            ->withCount('movements')
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where(fn ($q) => $q->where('location_id', $id)->orWhere('to_location_id', $id)))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$s}%")->orWhere('reference', 'like', "%{$s}%")->orWhere('supplier', 'like', "%{$s}%")))
            ->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters  product_id?, location_id?, expiring_within? (days), search? (lot no / product)
     */
    public function lots(array $filters): LengthAwarePaginator
    {
        return StockLot::query()
            ->with(['product:id,sku,name,unit', 'location:id,code,name'])
            ->where('quantity', '>', 0)
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when(isset($filters['expiring_within']), fn ($q) => $q->whereNotNull('expiry_date')
                ->whereDate('expiry_date', '<=', now(LocalDay::tz())->addDays((int) $filters['expiring_within'])->toDateString()))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('lot_no', 'like', "%{$s}%")
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$s}%")->orWhere('sku', $s))))
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')->orderBy('expiry_date')->orderBy('id')
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * @param  array<string, mixed>  $filters  search? (serial / product), product_id?, location_id?, status?
     */
    public function serials(array $filters): LengthAwarePaginator
    {
        return StockSerial::query()
            ->with(['product:id,sku,name', 'location:id,code,name', 'saleLine:id,sale_id', 'saleLine.sale:id,number,completed_at'])
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('serial', 'like', "%{$s}%")
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$s}%"))))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $st) => $q->where('status', $st))
            ->orderBy('serial')
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    public function document(StockDocument $document): StockDocument
    {
        return $document->load(['location:id,code,name', 'toLocation:id,code,name', 'user:id,name',
            'movements' => fn ($q) => $q->orderBy('id'), 'movements.product:id,sku,name,unit,tracking', 'movements.location:id,code,name', 'movements.lot:id,lot_no,expiry_date']);
    }

    // ── writing ──────────────────────────────────────────────────

    /**
     * Goods in from a supplier.
     *
     * @param  array{location_id:int, supplier?:string, supplier_id?:int, purchase_order_id?:int, reference?:string, note?:string, lines: array<int, array{product_id:int, quantity:float|string, unit_cost?:int|null}>}  $data
     */
    public function receive(array $data, int $userId): StockDocument
    {
        ErpSetting::guardLocalStock('Receiving stock', array_column($data['lines'] ?? [], 'product_id'));

        return Tx::run(function () use ($data, $userId) {
            $location = $this->activeLocation($data['location_id']);
            if (! empty($data['supplier_id'])) {
                $data['supplier'] = Supplier::findOrFail($data['supplier_id'])->name;
            }
            $doc = $this->newDocument('receipt', $location->id, $userId, $data);
            $lines = $this->inLockOrder($data['lines'], [$location->id]);
            foreach ($lines as $line) {
                $product = $this->trackedProduct($line['product_id']);
                $cost = $line['unit_cost'] ?? null;
                $this->moveLine($doc, $product, $location->id, (string) $line['quantity'], $cost, $line, short: false);
                if ($cost !== null) {
                    $product->update(['cost' => $cost]);   // last cost becomes the product's cost
                }
            }

            return $this->document($doc);
        });
    }

    /**
     * Opening balances when a store starts using the system (same shape as a receipt, type `opening`).
     *
     * @param  array{location_id:int, note?:string, lines: array<int, array{product_id:int, quantity:float|string, unit_cost?:int|null}>}  $data
     */
    public function opening(array $data, int $userId): StockDocument
    {
        ErpSetting::guardLocalStock('Opening stock', array_column($data['lines'] ?? [], 'product_id'));

        return Tx::run(function () use ($data, $userId) {
            $location = $this->activeLocation($data['location_id']);
            $doc = $this->newDocument('opening', $location->id, $userId, $data);
            foreach ($this->inLockOrder($data['lines'], [$location->id]) as $line) {
                $product = $this->trackedProduct($line['product_id']);
                $this->moveLine($doc, $product, $location->id, (string) $line['quantity'], $line['unit_cost'] ?? null, $line, short: false);
            }

            return $this->document($doc);
        });
    }

    /**
     * A correction with a reason. quantity is signed (+ found, − damaged); refused if it would take
     * the location below zero (the person can check the count first).
     *
     * @param  array{location_id:int, reason:string, note?:string, lines: array<int, array{product_id:int, quantity:float|string}>}  $data
     */
    public function adjust(array $data, int $userId): StockDocument
    {
        ErpSetting::guardLocalStock('Adjusting stock', array_column($data['lines'] ?? [], 'product_id'));

        return Tx::run(function () use ($data, $userId) {
            $location = $this->activeLocation($data['location_id']);
            $doc = $this->newDocument('adjustment', $location->id, $userId, $data);
            foreach ($this->inLockOrder($data['lines'], [$location->id]) as $line) {
                $product = $this->trackedProduct($line['product_id']);
                $this->moveLine($doc, $product, $location->id, (string) $line['quantity'], null, $line, short: false, refuseNegative: $product->name);
            }

            return $this->document($doc);
        });
    }

    /**
     * Move stock between locations: one document, an out line at the source and an in line at the destination.
     *
     * @param  array{location_id:int, to_location_id:int, note?:string, lines: array<int, array{product_id:int, quantity:float|string}>}  $data
     */
    public function transfer(array $data, int $userId): StockDocument
    {
        ErpSetting::guardLocalStock('Transferring stock', array_column($data['lines'] ?? [], 'product_id'));
        if ((int) $data['location_id'] === (int) $data['to_location_id']) {
            throw new BusinessRuleException('Choose two different locations.');
        }

        return Tx::run(function () use ($data, $userId) {
            $from = $this->activeLocation($data['location_id']);
            $to = $this->activeLocation($data['to_location_id']);
            $doc = $this->newDocument('transfer', $from->id, $userId, $data + ['to_location_id' => $to->id]);
            foreach ($this->inLockOrder($data['lines'], [$from->id, $to->id]) as $line) {
                $product = $this->trackedProduct($line['product_id']);
                $qty = (string) $line['quantity'];
                $out = $this->moveLine($doc, $product, $from->id, bcmul($qty, '-1', 3), null, $line, short: false, refuseNegative: $product->name);
                // the same lots / serials arrive at the destination
                foreach ($out as $piece) {
                    $in = bcmul($piece['quantity'], '-1', 3);
                    $lot = $piece['lot_id'] ? StockLot::find($piece['lot_id']) : null;
                    $this->moveLine($doc, $product, $to->id, $in, null, [
                        'lot_no' => $lot?->lot_no, 'expiry_date' => $lot?->expiry_date?->toDateString(), 'serials' => $piece['serials'],
                    ], short: false);
                }
            }

            return $this->document($doc);
        });
    }

    /**
     * A document other modules post (sales, returns, voids, stock counts): stock may go negative (a till never
     * stops: allow-and-flag), untracked products are skipped. Call inside the caller's transaction.
     * $quantities is product_id => signed quantity (decimal string), or a list of lines
     * [['product_id', 'quantity', 'track' => [lot_no?, serials?, lots?], 'sale_line_id' => ?string], …] when lots /
     * serials matter. Returns null when no line touched tracked stock.
     *
     * @param  array<int|string, mixed>  $quantities
     * @param  array<string, mixed>  $meta  reason?, reference?, note?, sale_id?, supplier?, supplier_id?
     */
    public function postSystem(string $type, int $locationId, int $userId, array $quantities, array $meta = []): ?StockDocument
    {
        return $this->postLines($type, $locationId, $userId, $quantities, $meta)[0];
    }

    /**
     * Same as postSystem(), also returning each line's pieces (lot / serials) by the line's index.
     *
     * @param  array<int|string, mixed>  $lines
     * @param  array<string, mixed>  $meta
     * @return array{0: ?StockDocument, 1: array<int|string, array<int, array{lot_id: ?int, quantity: string, serials: ?array<int, string>}>>}
     */
    public function postLines(string $type, int $locationId, int $userId, array $lines, array $meta = []): array
    {
        if ($lines && ! is_array(reset($lines))) {   // product_id => qty
            $lines = collect($lines)->map(fn ($q, $id) => ['product_id' => (int) $id, 'quantity' => (string) $q])->values()->all();
        }
        $products = Product::whereIn('id', array_column($lines, 'product_id'))->where('track_stock', true)->get()->keyBy('id');
        $lines = array_filter($lines, fn ($l) => isset($products[$l['product_id']]) && bccomp((string) $l['quantity'], '0', 3) !== 0);
        if (! $lines) {
            return [null, []];
        }

        $doc = $this->newDocument($type, $locationId, $userId, $meta);
        uasort($lines, fn ($a, $b) => $a['product_id'] <=> $b['product_id']);   // keys kept: the caller maps pieces back by index
        $this->lockLevels(array_map(fn ($l) => [(int) $l['product_id'], $locationId], $lines));
        $pieces = [];
        foreach ($lines as $i => $l) {
            $pieces[$i] = $this->moveLine($doc, $products[$l['product_id']], $locationId, (string) $l['quantity'], null,
                $l['track'] ?? [], short: true, saleLineId: $l['sale_line_id'] ?? null);
        }

        return [$doc, $pieces];
    }

    /**
     * On hand at one location with those levels locked in the shared lock order (see lockLevels()), for a
     * caller that reads before it posts in the same transaction (stock counts).
     *
     * @param  array<int, int>  $productIds
     * @return array<int, string>
     */
    public function lockedOnHand(int $locationId, array $productIds): array
    {
        $this->lockLevels(array_map(fn ($id) => [(int) $id, $locationId], $productIds));

        return $this->onHand($locationId, $productIds);
    }

    /**
     * On hand per product at one location (products without a level row are 0).
     *
     * @param  array<int, int>  $productIds
     * @return array<int, string>
     */
    public function onHand(int $locationId, array $productIds, bool $lock = false): array
    {
        $levels = StockLevel::where('location_id', $locationId)->whereIn('product_id', $productIds)
            ->when($lock, fn ($q) => $q->lockForUpdate())->pluck('quantity', 'product_id');

        return collect($productIds)->mapWithKeys(fn ($id) => [$id => (string) ($levels[$id] ?? '0')])->all();
    }

    // ── internals ────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * A typed document's lines sorted by product, with every level they touch locked first (see lockLevels()).
     * Sorting also orders the product rows a receipt updates (last cost).
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<int, int>  $locationIds
     * @return array<int, array<string, mixed>>
     */
    private function inLockOrder(array $lines, array $locationIds): array
    {
        usort($lines, fn ($a, $b) => (int) $a['product_id'] <=> (int) $b['product_id']);
        $pairs = [];
        foreach ($lines as $l) {
            foreach ($locationIds as $loc) {
                $pairs[] = [(int) $l['product_id'], $loc];
            }
        }
        $this->lockLevels($pairs);

        return $lines;
    }

    /**
     * Locks every stock level a document will change BEFORE any changes, in one fixed order for every kind
     * of document (product, then location): two documents then never each hold a row the other waits for
     * (a deadlock). Missing rows are created first with insertOrIgnore, so two first-time writers of the
     * same product at a location both go through (firstOrCreate inside the lock order could deadlock).
     *
     * @param  array<int, array{0:int, 1:int}>  $pairs  [product_id, location_id]
     */
    private function lockLevels(array $pairs): void
    {
        $pairs = collect($pairs)->unique(fn ($p) => $p[0].':'.$p[1])->sort(fn ($a, $b) => $a <=> $b)->values();
        if ($pairs->isEmpty()) {
            return;
        }

        $have = StockLevel::whereIn('product_id', $pairs->pluck(0)->unique()->all())
            ->whereIn('location_id', $pairs->pluck(1)->unique()->all())
            ->get(['product_id', 'location_id'])->mapWithKeys(fn ($l) => [$l->product_id.':'.$l->location_id => true]);
        $missing = $pairs->reject(fn ($p) => isset($have[$p[0].':'.$p[1]]));
        if ($missing->isNotEmpty()) {
            $now = now();
            StockLevel::insertOrIgnore($missing->map(fn ($p) => [
                'product_id' => $p[0], 'location_id' => $p[1], 'quantity' => 0, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        }

        foreach ($pairs as [$productId, $locationId]) {
            StockLevel::where('product_id', $productId)->where('location_id', $locationId)->lockForUpdate()->value('id');
        }
    }

    private function newDocument(string $type, int $locationId, int $userId, array $data): StockDocument
    {
        $doc = StockDocument::create([
            'number' => 'TMP-'.bin2hex(random_bytes(8)),
            'type' => $type,
            'location_id' => $locationId,
            'to_location_id' => $data['to_location_id'] ?? null,
            'reason' => $data['reason'] ?? null,
            'supplier' => $data['supplier'] ?? null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'purchase_order_id' => $data['purchase_order_id'] ?? null,
            'sale_id' => $data['sale_id'] ?? null,
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'user_id' => $userId,
        ]);
        // numbered from the id: unique and gap-free per type is not needed for stock documents
        $doc->update(['number' => StockDocument::PREFIXES[$type].'-'.str_pad((string) $doc->id, 6, '0', STR_PAD_LEFT)]);

        return $doc;
    }

    /**
     * One line of a document: untracked → one movement; batch / serial → TrackingService splits it into
     * pieces (lot or serials), one movement each.
     *
     * @param  array<string, mixed>  $track
     * @return array<int, array{lot_id: ?int, quantity: string, serials: ?array<int, string>}>
     */
    private function moveLine(StockDocument $doc, Product $product, int $locationId, string $quantity, ?int $unitCost, array $track,
        bool $short, ?string $refuseNegative = null, ?string $saleLineId = null): array
    {
        if ($product->tracking === 'none' || $product->tracking === null) {
            $this->move($doc, $product->id, $locationId, $quantity, $unitCost, $refuseNegative);

            return [['lot_id' => null, 'quantity' => $quantity, 'serials' => null]];
        }
        if (bccomp($quantity, '0', 3) === 0) {
            throw new BusinessRuleException('A line has a zero quantity.');
        }
        $pieces = $this->tracking->split($product, $locationId, $quantity, $track, $short, $saleLineId);
        foreach ($pieces as $piece) {
            $this->move($doc, $product->id, $locationId, $piece['quantity'], $unitCost, $refuseNegative, $piece['lot_id'], $piece['serials']);
        }

        return $pieces;
    }

    /**
     * @param  array<int, string>|null  $serials
     */
    private function move(StockDocument $doc, int $productId, int $locationId, string $quantity, ?int $unitCost, ?string $refuseNegative = null,
        ?int $lotId = null, ?array $serials = null): void
    {
        if (bccomp($quantity, '0', 3) === 0) {
            throw new BusinessRuleException('A line has a zero quantity.');
        }

        // already locked by lockLevels() in the document's lock order; this re-read only returns the row
        $level = StockLevel::where('product_id', $productId)->where('location_id', $locationId)->lockForUpdate()->first();
        if (! $level) {
            $this->lockLevels([[$productId, $locationId]]);
            $level = StockLevel::where('product_id', $productId)->where('location_id', $locationId)->lockForUpdate()->firstOrFail();
        }
        $balance = bcadd((string) $level->quantity, $quantity, 3);

        if ($refuseNegative !== null && bccomp($balance, '0', 3) < 0) {
            throw new BusinessRuleException("Not enough {$refuseNegative} at this location: ".rtrim(rtrim((string) $level->quantity, '0'), '.').' on hand.');
        }

        $level->update(['quantity' => $balance]);
        StockMovement::create([
            'stock_document_id' => $doc->id,
            'product_id' => $productId,
            'location_id' => $locationId,
            'quantity' => $quantity,
            'balance_after' => $balance,
            'unit_cost' => $unitCost,
            'lot_id' => $lotId,
            'serials' => $serials,
        ]);
    }

    private function activeLocation(int $id): Location
    {
        $location = Location::findOrFail($id);
        if (! $location->active) {
            throw new BusinessRuleException("{$location->name} is inactive.");
        }

        return $location;
    }

    private function trackedProduct(int $id): Product
    {
        $product = Product::findOrFail($id);
        if (! $product->track_stock) {
            throw new BusinessRuleException("{$product->name} does not track stock.");
        }

        return $product;
    }
}
