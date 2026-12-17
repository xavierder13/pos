<?php

namespace App\Services\Erp;

use App\Exceptions\BusinessRuleException;
use App\Models\Category;
use App\Models\Customer;
use App\Models\ErpPullRun;
use App\Models\ErpSetting;
use App\Models\ErpShiftUpload;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Shift;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Sales\LocalDay;
use App\Support\Rbac;
use App\Support\Tx;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * POS ↔ ERP (docs/roadmap.md, decisions: the ERP owns items, prices, customers, stock and purchasing; sales go up per Z).
 *
 * Up: closing a shift queues it (`erp_shift_uploads`, in the close's own transaction); sendDue() sends what is due to
 * `POST /api/v1/pos/shifts`: 201 / 200 = posted; 202 = the ERP kept it but couldn't post it (closed period, unknown
 * SKU…) and says why; anything else is retried later with a growing wait. The ERP's key is store + terminal + Z, so a
 * resend never posts twice.
 *
 * Down: pull() brings items (→ products, prices from the store's price list), customers and stock. Stock: on hand here
 * = the ERP's on hand at the store's warehouse less what this location sold in shifts the ERP hasn't posted yet (one
 * adjustment, reason erp-sync). Products tracked by lot / serial keep their own stock.
 *
 * Uploads and pulls never overlap (one cache lock), so a shift can't post between reading the ERP's stock and this
 * location's unposted sales.
 */
class ErpSyncService
{
    private const LOCK = 'erp-sync';

    public function __construct(private readonly InventoryService $inventory) {}

    private function client(): ErpClient
    {
        return new ErpClient(ErpSetting::current());
    }

    /** Called inside ShiftService::close's transaction: the closed shift waits for the ERP. */
    public function queue(Shift $shift): void
    {
        if (! ErpSetting::connected()) {
            return;
        }
        ErpShiftUpload::firstOrCreate(['shift_id' => $shift->id], ['status' => 'pending', 'next_attempt_at' => now()]);
    }

    /**
     * Send every upload that is due (pending, or failed and past its wait). Skipped while another sync runs.
     *
     * @return array{sent: int, posted: int, failed: int}|null null = another sync is running
     */
    public function sendDue(bool $all = false): ?array
    {
        if (! ErpSetting::connected()) {
            return ['sent' => 0, 'posted' => 0, 'failed' => 0];
        }

        return $this->locked(function () use ($all) {
            // a send interrupted (server restart) is retried
            ErpShiftUpload::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'failed', 'message' => 'The send was interrupted.']);
            $due = ErpShiftUpload::whereIn('status', ['pending', 'failed'])
                ->when(! $all, fn ($q) => $q->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now())))
                ->orderBy('id')->limit(50)->get();
            $count = ['sent' => 0, 'posted' => 0, 'failed' => 0];
            foreach ($due as $upload) {
                $this->sendOne($upload);
                $count['sent']++;
                $count[$upload->status === 'posted' ? 'posted' : 'failed']++;
            }

            return $count;
        });
    }

    /** Send one upload now (Retry on the sync page). */
    public function retry(ErpShiftUpload $upload): ErpShiftUpload
    {
        if ($upload->status === 'posted') {
            throw new BusinessRuleException('This shift is already posted in the ERP.');
        }
        if (! ErpSetting::connected()) {
            throw new BusinessRuleException('The POS is not connected to an ERP (Administration → ERP Connection).');
        }
        $done = $this->locked(fn () => $this->sendOne($upload));
        if ($done === null) {
            throw new BusinessRuleException('A sync with the ERP is running. Try again in a minute.');
        }

        return $upload->refresh();
    }

    private function sendOne(ErpShiftUpload $upload): ErpShiftUpload
    {
        $upload->update(['status' => 'sending', 'attempts' => $upload->attempts + 1, 'sent_at' => now()]);
        try {
            $payload = $this->payload(Shift::with('terminal.location')->findOrFail($upload->shift_id));
            $res = $this->client()->post('pos/shifts', $payload, "pos-shift-{$upload->shift_id}-{$upload->attempts}");
            $body = $res->json() ?? [];
            if (in_array($res->status(), [200, 201], true) && ($body['data']['status'] ?? null) === 'posted') {
                $upload->update(['status' => 'posted', 'http_status' => $res->status(), 'erp_shift_id' => $body['data']['id'] ?? null,
                    'message' => null, 'posted_at' => now(), 'next_attempt_at' => null]);

                return $upload;
            }
            $message = $res->status() === 202
                ? 'The ERP kept the shift but could not post it: '.($body['data']['error'] ?? 'no reason given').' It is retried; fix the cause in the ERP.'
                : ErpException::from($res)->getMessage();
            $this->fail($upload, $message, $res->status(), $body['data']['id'] ?? null);
        } catch (BusinessRuleException $e) {
            $this->fail($upload, $e->getMessage(), $e instanceof ErpException ? $e->httpStatus : null);
        } catch (Throwable $e) {
            report($e);
            $this->fail($upload, 'Unexpected error while sending; details are in the server log.');
        }

        return $upload;
    }

    private function fail(ErpShiftUpload $upload, string $message, ?int $status = null, ?int $erpId = null): void
    {
        // 5, 10, 20, 40 … minutes, at most 4 hours
        $wait = min(240, 5 * (2 ** max(0, $upload->attempts - 1)));
        $upload->update(['status' => 'failed', 'message' => mb_substr($message, 0, 1000), 'http_status' => $status,
            'erp_shift_id' => $erpId ?? $upload->erp_shift_id, 'next_attempt_at' => now()->addMinutes($wait)]);
    }

    /**
     * The shift as the ERP takes it (docs/INTEGRATION-API.md "POS shifts" in the ERP): completed sales and returns,
     * centavos, VAT included.
     *
     * @return array<string, mixed>
     */
    public function payload(Shift $shift): array
    {
        if ($shift->isOpen()) {
            throw new BusinessRuleException('Only a closed shift is sent to the ERP.');
        }
        $location = $shift->terminal->location;
        if (! $location?->erp_store_code) {
            throw new BusinessRuleException("Set the ERP store code of location {$location?->code} (Inventory → Locations), then retry.");
        }
        $vat = (bool) StoreSetting::current()->vat_registered;
        $sales = Sale::where('shift_id', $shift->id)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('type', 'sale')->where('status', 'completed'))->orWhere('type', 'return'))
            ->with(['lines', 'payments', 'customer:id,code,erp_synced', 'original:id,number'])->orderBy('created_at')->orderBy('number')->get();

        return [
            'store_code' => $location->erp_store_code,
            'terminal_code' => $shift->terminal->code,
            'z_number' => (int) $shift->z_number,
            'business_date' => $shift->opened_at->copy()->setTimezone(LocalDay::tz())->toDateString(),
            'opened_at' => $shift->opened_at->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'sales' => $sales->map(fn (Sale $s) => [
                'number' => $s->number,
                'type' => $s->type,
                // a customer from the ERP is billed by name; one kept only here (e.g. a senior's record) is a walk-in sale
                'customer_code' => $s->customer?->erp_synced ? $s->customer->code : null,
                'original_number' => $s->original?->number,
                'total' => (int) $s->lines->sum('net_total'),
                'lines' => $s->lines->map(fn (SaleLine $l) => array_filter([
                    'sku' => $l->sku,
                    'quantity' => bcmul((string) $l->quantity, (string) ($l->unit_factor ?? '1'), 3),   // the ERP counts in the base unit
                    'amount' => (int) $l->net_total,
                    // a non-VAT store's sales carry no VAT: the ERP store's exempt code
                    'tax_class' => $vat ? $l->tax_class : 'exempt',
                    'vat_exempt' => ((int) $l->statutory_discount > 0 || (int) $l->vat_exemption > 0) ?: null,
                    'restock' => $s->type === 'return' ? (bool) $l->restock : null,
                ], fn ($v) => $v !== null))->values()->all(),
                'payments' => $s->payments->filter(fn ($p) => (int) $p->amount > 0)
                    ->map(fn ($p) => ['method' => $p->method, 'amount' => (int) $p->amount])->values()->all(),
            ])->values()->all(),
        ];
    }

    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Pull items, prices, customers and stock from the ERP. Logged as one run.
     */
    public function pull(?User $by = null): ErpPullRun
    {
        $run = ErpPullRun::create(['status' => 'running', 'user_id' => $by?->id, 'started_at' => now()]);
        $result = $this->locked(function () use ($run, $by) {
            try {
                $counts = $this->pullAll($by);
                $run->update(['status' => 'ok', 'counts' => $counts, 'message' => $counts['warnings'] ? implode(' ', array_slice($counts['warnings'], 0, 5)) : null, 'finished_at' => now()]);
            } catch (BusinessRuleException $e) {
                $run->update(['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()]);
            } catch (Throwable $e) {
                report($e);
                $run->update(['status' => 'failed', 'message' => 'Unexpected error while pulling; details are in the server log.', 'finished_at' => now()]);
            }

            return true;
        });
        if ($result === null) {
            $run->update(['status' => 'failed', 'message' => 'Skipped: another sync with the ERP was running.', 'finished_at' => now()]);
        }

        return $run->refresh();
    }

    /**
     * @return array{products: int, prices: int, customers: int, stock_adjusted: int, warnings: list<string>}
     */
    private function pullAll(?User $by): array
    {
        if (! ErpSetting::connected()) {
            throw new BusinessRuleException('The POS is not connected to an ERP (Administration → ERP Connection).');
        }
        $client = $this->client();
        $setting = ErpSetting::current();
        $cursors = $setting->cursors ?? [];
        $warnings = [];

        $locations = Location::whereNotNull('erp_store_code')->where('active', true)->orderBy('code')->get();
        if ($locations->isEmpty()) {
            throw new BusinessRuleException('No location has an ERP store code yet (Inventory → Locations).');
        }
        $stores = [];
        foreach ($locations as $location) {
            $stores[$location->id] = $client->get('pos/stores/'.rawurlencode($location->erp_store_code))['data'];
        }
        $first = reset($stores);
        $classOf = array_flip($first['tax_codes'] ?? []);   // ERP tax code → POS tax class
        $priceList = $first['price_list'] ?? null;
        if (collect($stores)->pluck('price_list.id')->unique()->count() > 1) {
            $warnings[] = 'The ERP stores use different price lists; the POS has one price per product and takes '.($priceList['code'] ?? 'the items\' sales prices').'.';
        }
        $skip = collect($stores)->pluck('customer_code')->filter()->all();   // the walk-in customers stay in the ERP

        // items → products
        $since = $cursors['items'] ?? null;
        $products = 0;
        $latest = $since;
        $categories = [];
        $newCodes = [];
        foreach ($client->each('items', array_filter(['updated_since' => $since])) as $item) {
            $latest = max($latest ?? '', $item['updated_at'] ?? '');
            $product = Product::where('sku', $item['code'])->first();
            $barcode = $item['barcode'] ?: null;
            if ($barcode && Product::where('barcode', $barcode)->where('sku', '!=', $item['code'])->exists()) {
                $warnings[] = "Barcode {$barcode} of {$item['code']} is already on another product; left empty.";
                $barcode = null;
            }
            $group = $item['item_group']['name'] ?? null;
            $categoryId = $group ? ($categories[$group] ??= Category::firstOrCreate(['name' => mb_substr($group, 0, 255)], ['active' => true])->id) : $product?->category_id;
            $attributes = [
                'name' => mb_substr($item['name'], 0, 255), 'barcode' => $barcode, 'category_id' => $categoryId,
                'unit' => mb_substr(strtolower($item['uom']['code'] ?? $product?->unit ?? 'pc'), 0, 16),
                'tax_class' => $classOf[$item['sales_tax_code']['code'] ?? ''] ?? 'vatable',
                'track_stock' => $item['type'] === 'inventory',
                'active' => (bool) $item['active'] && (bool) $item['is_sold'],
                'erp_synced' => true,
            ];
            if (! $priceList) {
                $attributes['price'] = self::centavos($item['sales_price'] ?? '0');
            }
            if ($product) {
                $product->update($attributes);
            } else {
                $product = Product::create($attributes + ['sku' => $item['code'], 'price' => self::centavos($item['sales_price'] ?? '0'), 'cost' => 0]);
                $newCodes[$item['id']] = $item['code'];
            }
            if (array_key_exists('units', $item)) {
                $this->syncErpUnits($product, $item['units'], $warnings);
            }
            $products++;
        }
        $cursors['items'] = $latest;

        // prices of the store's price list (VAT added when the list is net)
        $prices = 0;
        if ($priceList) {
            $key = 'prices:'.$priceList['id'];
            $rows = iterator_to_array($client->each('prices', array_filter(['price_list_id' => $priceList['id'], 'updated_since' => $cursors[$key] ?? null])), false);
            foreach (array_keys($newCodes) as $itemId) {   // new products need their price even if it hasn't changed lately
                $rows = array_merge($rows, iterator_to_array($client->each('prices', ['price_list_id' => $priceList['id'], 'item_id' => $itemId]), false));
            }
            $latest = $cursors[$key] ?? null;
            foreach ($rows as $row) {
                $latest = max($latest ?? '', $row['updated_at'] ?? '');
                $product = Product::where('sku', $row['item_code'])->first();
                if (! $product) {
                    continue;
                }
                $price = (string) $row['price'];
                if (! $priceList['prices_include_tax'] && $product->tax_class === 'vatable') {
                    $price = bcmul($price, bcadd('1', bcdiv((string) StoreSetting::current()->vat_rate_bp, '10000', 6), 6), 6);
                }
                $product->update(['price' => self::centavos($price)]);
                $prices++;
            }
            $cursors[$key] = $latest;
        }

        // customers
        $customers = 0;
        $latest = $cursors['customers'] ?? null;
        foreach ($client->each('business-partners', array_filter(['type' => 'customer', 'updated_since' => $cursors['customers'] ?? null])) as $bp) {
            $latest = max($latest ?? '', $bp['updated_at'] ?? '');
            if (in_array($bp['code'], $skip, true) || mb_strlen($bp['code']) > 20) {
                continue;
            }
            Customer::updateOrCreate(['code' => $bp['code']], [
                'name' => mb_substr($bp['name'], 0, 255), 'phone' => $bp['phone'] ?? null, 'email' => $bp['email'] ?? null,
                'address' => $bp['billing_address'] ?? null, 'active' => (bool) $bp['active'], 'erp_synced' => true,
            ]);
            $customers++;
        }
        $cursors['customers'] = $latest;
        $setting->update(['cursors' => $cursors, 'last_pull_at' => now()]);

        // stock per connected location
        $adjusted = 0;
        $userId = $by?->id ?? User::role(Rbac::ADMINISTRATOR)->where('active', true)->orderBy('id')->value('id');
        foreach ($locations as $location) {
            $adjusted += $this->refreshStock($client, $location, (int) $stores[$location->id]['warehouse_id'], (int) $userId);
        }

        return ['products' => $products, 'prices' => $prices, 'customers' => $customers, 'stock_adjusted' => $adjusted, 'warnings' => array_values(array_unique($warnings))];
    }

    /** One adjustment that brings the location's on hand to the ERP's less what is sold here and not yet posted there. */
    private function refreshStock(ErpClient $client, Location $location, int $warehouseId, int $userId): int
    {
        $erp = [];
        foreach ($client->each('stock', ['warehouse_id' => $warehouseId]) as $row) {
            $erp[$row['item_code']] = (string) $row['on_hand'];
        }
        $products = Product::where('erp_synced', true)->where('track_stock', true)->get(['id', 'sku', 'tracking'])
            ->filter(fn ($p) => ($p->tracking ?? 'none') === 'none')->keyBy('id');
        if ($products->isEmpty()) {
            return 0;
        }

        return Tx::run(function () use ($erp, $products, $location, $userId) {
            $onHand = $this->inventory->lockedOnHand($location->id, $products->keys()->all());
            $pending = $this->unposted($location->id);
            $deltas = [];
            foreach ($products as $id => $product) {
                $target = bcsub($erp[$product->sku] ?? '0', $pending[$id] ?? '0', 3);
                $delta = bcsub($target, (string) ($onHand[$id] ?? '0'), 3);
                if (bccomp($delta, '0', 3) !== 0) {
                    $deltas[$id] = $delta;
                }
            }
            if ($deltas) {
                $this->inventory->postSystem('adjustment', $location->id, $userId, $deltas, ['reason' => 'erp-sync', 'note' => 'Stock from the ERP']);
            }

            return count($deltas);
        });
    }

    /**
     * Net quantity out per product at a location in shifts the ERP hasn't posted (open, or closed and not posted).
     *
     * @return array<int, string>
     */
    private function unposted(int $locationId): array
    {
        $shiftIds = Shift::whereHas('terminal', fn ($q) => $q->where('location_id', $locationId))
            ->where(fn ($q) => $q->where('status', 'open')->orWhereIn('id', ErpShiftUpload::where('status', '!=', 'posted')->select('shift_id')))
            ->pluck('id');
        if ($shiftIds->isEmpty()) {
            return [];
        }
        $rows = DB::table('sale_lines as l')->join('sales as s', 's.id', '=', 'l.sale_id')
            ->whereIn('s.shift_id', $shiftIds)->where('s.location_id', $locationId)->whereNotNull('l.product_id')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('s.type', 'sale')->where('s.status', 'completed'))
                ->orWhere(fn ($q) => $q->where('s.type', 'return')->where('l.restock', true)))
            ->get(['l.product_id', 'l.quantity', 'l.unit_factor', 's.type']);
        $out = [];
        foreach ($rows as $r) {
            $q = bcmul((string) $r->quantity, (string) ($r->unit_factor ?? '1'), 3);   // base units
            $out[$r->product_id] = bcadd($out[$r->product_id] ?? '0', $r->type === 'return' ? bcmul($q, '-1', 3) : $q, 3);
        }

        return $out;
    }

    /**
     * The ERP item's other units → the product's selling units (by ERP unit code): factor and barcode from the ERP; a price
     * set here is kept (null = factor × the piece price); units the ERP dropped are turned off. Lot / serial products sell in
     * their base unit only, so they get none.
     *
     * @param  array<int, array<string, mixed>>  $units
     * @param  array<int, string>  $warnings
     */
    private function syncErpUnits(Product $product, array $units, array &$warnings): void
    {
        if (($product->tracking ?? 'none') !== 'none') {
            return;
        }
        $existing = $product->units()->whereNotNull('erp_uom')->get()->keyBy('erp_uom');
        $seen = [];
        foreach ($units as $u) {
            $code = mb_substr((string) ($u['uom']['code'] ?? ''), 0, 20);
            if ($code === '' || bccomp((string) $u['qty_per_unit'], '0', 3) <= 0) {
                continue;
            }
            $seen[] = $code;
            $barcode = ($u['barcode'] ?? null) ?: null;
            if ($barcode && (Product::where('barcode', $barcode)->exists()
                || ProductUnit::where('barcode', $barcode)->where(fn ($q) => $q->where('product_id', '!=', $product->id)->orWhereNull('erp_uom')->orWhere('erp_uom', '!=', $code))->exists())) {
                $warnings[] = "Barcode {$barcode} of {$product->sku} ({$code}) is already on another product or unit; left empty.";
                $barcode = null;
            }
            $row = ['name' => mb_substr((string) ($u['uom']['name'] ?? $code), 0, 40), 'factor' => bcadd((string) $u['qty_per_unit'], '0', 3),
                'barcode' => $barcode, 'active' => true];
            ($unit = $existing->get($code)) ? $unit->update($row) : $product->units()->create($row + ['erp_uom' => $code, 'sort' => count($seen)]);
        }
        $product->units()->whereNotNull('erp_uom')->whereNotIn('erp_uom', $seen)->update(['active' => false]);
    }

    /** ERP decimal string → centavos (half up) */
    public static function centavos(string|int|float $amount): int
    {
        $v = bcmul((string) $amount, '100', 6);

        return (int) (bccomp($v, '0', 6) < 0 ? bcsub($v, '0.5', 0) : bcadd($v, '0.5', 0));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T|null null when another sync holds the lock
     */
    private function locked(callable $work): mixed
    {
        $lock = Cache::lock(self::LOCK, 600);
        if (! $lock->get()) {
            return null;
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
