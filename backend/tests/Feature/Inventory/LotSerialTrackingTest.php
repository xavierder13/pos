<?php

namespace Tests\Feature\Inventory;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\StockSerial;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;
use Tests\Feature\Sales\SalesTestSetup;

class LotSerialTrackingTest extends ApiTestCase
{
    use SalesTestSetup;

    private Product $vitamins;   // batch

    private Product $phone;      // serial

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
        $this->vitamins = Product::factory()->create(['name' => 'Vitamin C', 'price' => 10000, 'tracking' => 'batch']);
        $this->phone = Product::factory()->create(['name' => 'Phone', 'price' => 500000, 'tracking' => 'serial']);
    }

    private function receive(array $lines)
    {
        return $this->postJson('/api/inventory/receipts', ['location_id' => $this->store->id, 'lines' => $lines]);
    }

    private function lotQty(string $lotNo): float
    {
        return (float) StockLot::where('lot_no', $lotNo)->where('location_id', $this->store->id)->value('quantity');
    }

    public function test_receiving_needs_lot_numbers_and_serials(): void
    {
        $this->actingAsAdmin();
        $this->receive([['product_id' => $this->vitamins->id, 'quantity' => 5]])->assertStatus(422)->assertJsonPath('message', 'Enter the lot number of Vitamin C.');
        $this->receive([['product_id' => $this->phone->id, 'quantity' => 2, 'serials' => ['A1']]])->assertStatus(422)
            ->assertJsonPath('message', 'Enter 2 serial numbers for Phone (1 given).');
        $this->receive([['product_id' => $this->phone->id, 'quantity' => 1.5, 'serials' => ['A1']]])->assertStatus(422);

        $this->receive([
            ['product_id' => $this->vitamins->id, 'quantity' => 5, 'lot_no' => 'L-LATE', 'expiry_date' => '2027-06-30'],
            ['product_id' => $this->vitamins->id === 0 ? 0 : $this->phone->id, 'quantity' => 2, 'serials' => ['SN-1', 'SN-2']],
        ])->assertCreated()->assertJsonPath('data.movements.0.lot.lot_no', 'L-LATE');
        $this->receive([['product_id' => $this->vitamins->id, 'quantity' => 3, 'lot_no' => 'L-SOON', 'expiry_date' => '2027-01-31']])->assertCreated();
        $this->receive([['product_id' => $this->vitamins->id, 'quantity' => 1, 'lot_no' => 'L-SOON', 'expiry_date' => '2028-01-01']])->assertStatus(422);
        $this->receive([['product_id' => $this->phone->id, 'quantity' => 1, 'serials' => ['SN-1']]])->assertStatus(422)->assertJsonPath('message', 'Serial SN-1 of Phone is already in stock.');

        $this->assertSame(5.0, $this->lotQty('L-LATE'));
        $this->assertSame(2, StockSerial::where('status', 'in_stock')->count());
    }

    public function test_sales_take_first_expiry_first_out_and_voids_put_lots_back(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $this->receive([
            ['product_id' => $this->vitamins->id, 'quantity' => 5, 'lot_no' => 'L-LATE', 'expiry_date' => '2027-06-30'],
        ])->assertCreated();
        $this->receive([['product_id' => $this->vitamins->id, 'quantity' => 3, 'lot_no' => 'L-SOON', 'expiry_date' => '2027-01-31']])->assertCreated();

        $sale = $this->postJson('/api/sales', $this->ticket([[$this->vitamins, 4]], [['method' => 'cash', 'amount' => 40000]]))->assertCreated()->json('data');
        $this->assertSame(['L-SOON', 'L-LATE'], array_column($sale['lines'][0]['lots'], 'lot_no'));
        $this->assertSame(0.0, $this->lotQty('L-SOON'));
        $this->assertSame(4.0, $this->lotQty('L-LATE'));

        $this->postJson("/api/sales/{$sale['id']}/void", ['reason' => 'test'])->assertOk();
        $this->assertSame(3.0, $this->lotQty('L-SOON'));
        $this->assertSame(5.0, $this->lotQty('L-LATE'));

        // selling beyond the lots is allowed (flagged by the null-lot piece); returns refill the lots it came from
        $big = $this->postJson('/api/sales', $this->ticket([[$this->vitamins, 9]], [['method' => 'cash', 'amount' => 90000]]))->assertCreated()->json('data');
        $this->assertNull(end($big['lines'][0]['lots'])['lot_id']);
        $this->postJson("/api/sales/{$big['id']}/returns", ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'x', 'refund_method' => 'cash',
            'lines' => [['sale_line_id' => $big['lines'][0]['id'], 'quantity' => 2]]])->assertCreated();
        $this->assertSame(1.0, $this->lotQty('L-LATE'));   // the last-taken real lot first (after the 1 sold beyond the lots)
    }

    public function test_serials_are_scanned_at_the_till_and_come_back_on_return(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $this->receive([['product_id' => $this->phone->id, 'quantity' => 2, 'serials' => ['SN-1', 'SN-2']]])->assertCreated();
        $ticket = fn (array $serials) => ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id,
            'lines' => [['product_id' => $this->phone->id, 'quantity' => count($serials) ?: 1, 'serials' => $serials]], 'payments' => [['method' => 'cash', 'amount' => 1000000]]];

        $this->postJson('/api/sales', $ticket([]))->assertStatus(422);
        $this->postJson('/api/sales', $ticket(['NOPE']))->assertStatus(422)->assertJsonPath('message', 'Serial NOPE of Phone is not in stock here.');
        $sale = $this->postJson('/api/sales', $ticket(['SN-2']))->assertCreated()->assertJsonPath('data.lines.0.serials', ['SN-2'])->json('data');
        $this->assertSame('sold', StockSerial::where('serial', 'SN-2')->value('status'));
        $this->getJson('/api/inventory/serials?search=SN-2')->assertOk()->assertJsonPath('data.0.sale.number', $sale['number']);

        $body = fn ($serials) => ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'x', 'refund_method' => 'cash',
            'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1, 'serials' => $serials]]];
        $this->postJson("/api/sales/{$sale['id']}/returns", $body(['SN-1']))->assertStatus(422);
        $this->postJson("/api/sales/{$sale['id']}/returns", $body(['SN-2']))->assertCreated();
        $this->assertSame('in_stock', StockSerial::where('serial', 'SN-2')->value('status'));
    }

    public function test_transfers_move_lots_and_serials_and_the_expiry_list(): void
    {
        $this->actingAsAdmin();
        $wh = Location::factory()->create(['type' => 'warehouse']);
        $this->receive([['product_id' => $this->vitamins->id, 'quantity' => 5, 'lot_no' => 'L1', 'expiry_date' => now()->addDays(10)->toDateString()]])->assertCreated();
        $this->receive([['product_id' => $this->phone->id, 'quantity' => 1, 'serials' => ['X9']]])->assertCreated();

        $this->postJson('/api/inventory/transfers', ['location_id' => $this->store->id, 'to_location_id' => $wh->id, 'lines' => [
            ['product_id' => $this->vitamins->id, 'quantity' => 2], ['product_id' => $this->phone->id, 'quantity' => 1, 'serials' => ['X9']],
        ]])->assertCreated();
        $this->assertSame(2.0, (float) StockLot::where('location_id', $wh->id)->where('lot_no', 'L1')->value('quantity'));
        $this->assertSame($wh->id, StockSerial::where('serial', 'X9')->value('location_id'));

        $this->postJson('/api/inventory/adjustments', ['location_id' => $this->store->id, 'reason' => 'expired', 'lines' => [
            ['product_id' => $this->vitamins->id, 'quantity' => -9, 'lot_no' => 'L1'],
        ]])->assertStatus(422);
        $this->getJson('/api/inventory/lots?expiring_within=30')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/inventory/lots?expiring_within=5')->assertOk()->assertJsonPath('meta.total', 0);

        $this->putJson("/api/products/{$this->vitamins->id}", $this->vitamins->only(['sku', 'name', 'unit', 'price', 'tax_class']) + ['tracking' => 'none'])
            ->assertStatus(422);
    }
}
