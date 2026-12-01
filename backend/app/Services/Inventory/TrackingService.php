<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\StockSerial;

/**
 * Lots and serials of tracked products (products.tracking batch | serial). InventoryService calls split()
 * for every movement of a tracked product; it updates stock_lots / stock_serials and returns the pieces the
 * movement is written as: [['lot_id' => ?int, 'quantity' => signed string, 'serials' => ?array], …].
 * Always inside the caller's transaction; rows are locked (lockForUpdate) in id order.
 *
 * $track (per line): lot_no?, expiry_date? (batch in), serials? (serial in / out), lots? ([[lot_id, quantity]]:
 * put back exactly where a sale took it). $short: a sale may go below what the lots hold (allow-and-flag:
 * the remainder is a piece without a lot); people's documents may not.
 */
class TrackingService
{
    /**
     * @param  array<string, mixed>  $track
     * @return array<int, array{lot_id: ?int, quantity: string, serials: ?array<int, string>}>
     */
    public function split(Product $product, int $locationId, string $qty, array $track, bool $short, ?string $saleLineId = null): array
    {
        return $product->tracking === 'serial'
            ? $this->serials($product, $locationId, $qty, $track['serials'] ?? [], $saleLineId)
            : $this->lots($product, $locationId, $qty, $track, $short);
    }

    /**
     * @param  array<string, mixed>  $track
     * @return array<int, array{lot_id: ?int, quantity: string, serials: null}>
     */
    private function lots(Product $product, int $locationId, string $qty, array $track, bool $short): array
    {
        $in = bccomp($qty, '0', 3) > 0;

        // back into the exact lots a sale took from (void / return)
        if (! empty($track['lots'])) {
            $pieces = [];
            foreach ($track['lots'] as $piece) {
                $lot = StockLot::lockForUpdate()->find($piece['lot_id']);
                if ($lot) {
                    $lot->update(['quantity' => bcadd((string) $lot->quantity, (string) $piece['quantity'], 3)]);
                }
                $pieces[] = ['lot_id' => $lot?->id, 'quantity' => (string) $piece['quantity'], 'serials' => null];
            }

            return $pieces;
        }

        if ($in) {
            $lotNo = trim((string) ($track['lot_no'] ?? ''));
            if ($lotNo === '') {
                throw new BusinessRuleException("Enter the lot number of {$product->name}.");
            }
            $lot = StockLot::where(['product_id' => $product->id, 'location_id' => $locationId, 'lot_no' => $lotNo])->lockForUpdate()->first();
            $expiry = $track['expiry_date'] ?? null;
            if ($lot && $expiry && $lot->expiry_date && $lot->expiry_date->toDateString() !== $expiry) {
                throw new BusinessRuleException("Lot {$lotNo} of {$product->name} expires on {$lot->expiry_date->toDateString()}, not {$expiry}.");
            }
            $lot ??= StockLot::create(['product_id' => $product->id, 'location_id' => $locationId, 'lot_no' => $lotNo, 'expiry_date' => $expiry, 'quantity' => 0]);
            if (! $lot->expiry_date && $expiry) {
                $lot->expiry_date = $expiry;
            }
            $lot->quantity = bcadd((string) $lot->quantity, $qty, 3);
            $lot->save();

            return [['lot_id' => $lot->id, 'quantity' => $qty, 'serials' => null]];
        }

        // out: a named lot, else first-expiry-first-out
        $need = bcmul($qty, '-1', 3);
        $lots = StockLot::where('product_id', $product->id)->where('location_id', $locationId)->where('quantity', '>', 0)
            ->when(! empty($track['lot_no']), fn ($q) => $q->where('lot_no', trim($track['lot_no'])))
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')->orderBy('expiry_date')->orderBy('id')
            ->lockForUpdate()->get();
        $pieces = [];
        foreach ($lots as $lot) {
            if (bccomp($need, '0', 3) <= 0) {
                break;
            }
            $take = bccomp((string) $lot->quantity, $need, 3) < 0 ? (string) $lot->quantity : $need;
            $lot->update(['quantity' => bcsub((string) $lot->quantity, $take, 3)]);
            $pieces[] = ['lot_id' => $lot->id, 'quantity' => bcmul($take, '-1', 3), 'serials' => null];
            $need = bcsub($need, $take, 3);
        }
        if (bccomp($need, '0', 3) > 0) {
            if (! $short) {
                $where = empty($track['lot_no']) ? 'its lots' : 'lot '.trim($track['lot_no']);
                throw new BusinessRuleException("Not enough {$product->name} in {$where} at this location.");
            }
            $pieces[] = ['lot_id' => null, 'quantity' => bcmul($need, '-1', 3), 'serials' => null];   // sold beyond the lots: flagged
        }

        return $pieces;
    }

    /**
     * @param  array<int, string>  $serials
     * @return array<int, array{lot_id: null, quantity: string, serials: array<int, string>}>
     */
    private function serials(Product $product, int $locationId, string $qty, array $serials, ?string $saleLineId): array
    {
        $serials = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $serials), fn ($s) => $s !== '')));
        $count = (int) bcmul($qty, $bc = (bccomp($qty, '0', 3) < 0 ? '-1' : '1'), 0);
        if (bccomp(bcmul($qty, $bc, 3), (string) $count, 3) !== 0) {
            throw new BusinessRuleException("{$product->name} is counted by serial number: whole units only.");
        }
        if (count($serials) !== $count) {
            throw new BusinessRuleException("Enter {$count} serial number".($count === 1 ? '' : 's')." for {$product->name} (".count($serials).' given).');
        }

        $rows = StockSerial::where('product_id', $product->id)->whereIn('serial', $serials)->orderBy('id')->lockForUpdate()->get()->keyBy('serial');
        $in = bccomp($qty, '0', 3) > 0;
        foreach ($serials as $s) {
            $row = $rows[$s] ?? null;
            if ($in) {
                if ($row && $row->status === 'in_stock') {
                    throw new BusinessRuleException("Serial {$s} of {$product->name} is already in stock.");
                }
                $row ? $row->update(['status' => 'in_stock', 'location_id' => $locationId])
                    : StockSerial::create(['product_id' => $product->id, 'serial' => $s, 'location_id' => $locationId, 'status' => 'in_stock']);
            } else {
                if (! $row || $row->status !== 'in_stock' || $row->location_id !== $locationId) {
                    throw new BusinessRuleException("Serial {$s} of {$product->name} is not in stock here.");
                }
                $row->update(['status' => $saleLineId ? 'sold' : 'out', 'location_id' => null, 'sale_line_id' => $saleLineId ?? $row->sale_line_id]);
            }
        }

        return [['lot_id' => null, 'quantity' => $qty, 'serials' => $serials]];
    }
}
