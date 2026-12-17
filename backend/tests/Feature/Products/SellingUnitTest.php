<?php

namespace Tests\Feature\Products;

use App\Models\ErpPullRun;
use App\Models\ErpSetting;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Sales\LocalDay;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;
use Tests\Feature\Sales\SalesTestSetup;

/** G2: a product sold by the piece, pack and box, each with its own barcode and price; stock stays in pieces. */
class SellingUnitTest extends ApiTestCase
{
    use SalesTestSetup;

    private ProductUnit $pack;

    private ProductUnit $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
        $this->actingAsAdmin();
        // soap ₱89 a piece (5 in stock): pack of 3 at its own price, box of 12 at 12 × the piece price
        $units = $this->putJson("/api/products/{$this->soap->id}", ['sku' => $this->soap->sku, 'name' => 'Dish Soap', 'unit' => 'pc', 'price' => 8900,
            'tax_class' => 'vatable', 'units' => [
                ['name' => 'Pack of 3', 'factor' => 3, 'barcode' => '4800000000031', 'price' => 25000],
                ['name' => 'Box', 'factor' => 12, 'barcode' => ' 4800000000120 '],
            ]])->assertOk()
            ->assertJsonPath('data.units.0.selling_price', 25000)->assertJsonPath('data.units.1.selling_price', 106800)
            ->assertJsonPath('data.units.1.barcode', '4800000000120')->json('data.units');
        $this->pack = ProductUnit::findOrFail($units[0]['id']);
        $this->box = ProductUnit::findOrFail($units[1]['id']);
    }

    public function test_selling_a_pack_prices_it_and_moves_stock_in_pieces_then_void_and_return_put_them_back(): void
    {
        $this->actingAsUserWith(['shift-use', 'register-use', 'sale-return', 'sale-void']);
        $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 0])->assertCreated();

        $sale = $this->postJson('/api/sales', $this->ticket([], [['method' => 'cash', 'amount' => 60000]], ['lines' => [
            ['product_id' => $this->soap->id, 'quantity' => 2, 'unit_id' => $this->pack->id],
            ['product_id' => $this->soap->id, 'quantity' => 1],
        ]]))->assertCreated()
            ->assertJsonPath('data.lines.0.unit', 'Pack of 3')->assertJsonPath('data.lines.0.price', 25000)
            ->assertJsonPath('data.lines.0.net_total', 50000)->assertJsonPath('data.total', 58900)->json('data');
        $this->assertEquals(5 - 6 - 1, $this->onHand($this->soap));   // 2 packs of 3 + 1 piece (stock may go negative)

        // return 1 pack: 3 pieces back
        $this->postJson("/api/sales/{$sale['id']}/returns", ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'x',
            'refund_method' => 'cash', 'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('data.lines.0.unit', 'Pack of 3')->assertJsonPath('data.total', 25000);
        $this->assertEquals(-2 + 3, $this->onHand($this->soap));

        $other = $this->postJson('/api/sales', $this->ticket([], [['method' => 'cash', 'amount' => 106800]], ['lines' => [
            ['product_id' => $this->soap->id, 'quantity' => 1, 'unit_id' => $this->box->id]]]))->assertCreated()->json('data');
        $this->assertEquals(1 - 12, $this->onHand($this->soap));
        $this->postJson("/api/sales/{$other['id']}/void", ['reason' => 'wrong item'])->assertOk();
        $this->assertEquals(1, $this->onHand($this->soap));

        // the report counts pieces
        $this->actingAsUserWith(['report-view']);
        $today = LocalDay::today();
        $row = collect($this->getJson("/api/reports/sales?date_from={$today}&date_to={$today}")->assertOk()->json('data.by_product'))
            ->firstWhere('product_id', $this->soap->id);
        $this->assertEquals([7 - 3, 'pc'], [$row['quantity'], $row['unit']]);
    }

    public function test_a_unit_of_another_product_or_turned_off_is_refused(): void
    {
        $this->actingAsUserWith(['shift-use', 'register-use']);
        $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 0])->assertCreated();
        $this->postJson('/api/sales', $this->ticket([], [['method' => 'cash', 'amount' => 99999]], ['lines' => [
            ['product_id' => $this->milk->id, 'quantity' => 1, 'unit_id' => $this->pack->id]]]))
            ->assertStatus(422)->assertJsonPath('message', 'That unit of Milk is not for sale.');
        $this->box->update(['active' => false]);
        $this->postJson('/api/sales', $this->ticket([], [['method' => 'cash', 'amount' => 999999]], ['lines' => [
            ['product_id' => $this->soap->id, 'quantity' => 1, 'unit_id' => $this->box->id]]]))->assertStatus(422);
    }

    public function test_the_register_finds_a_unit_by_its_barcode_and_lists_units_at_their_price(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->getJson('/api/register/products?search=4800000000120')->assertOk()
            ->assertJsonPath('data.0.id', $this->soap->id)->assertJsonPath('data.0.units.1.price', 106800)->assertJsonPath('data.0.units.1.factor', 12);
        $units = collect($this->getJson('/api/register/catalog')->assertOk()->json('products'))->firstWhere('id', $this->soap->id)['units'];
        $this->assertSame(['Pack of 3', 'Box'], array_column($units, 'name'));
    }

    public function test_unit_rules(): void
    {
        $base = ['sku' => $this->milk->sku, 'name' => 'Milk', 'unit' => 'pc', 'price' => 11500, 'tax_class' => 'vatable'];
        // a barcode already on another product or unit, or the product's own
        $this->putJson("/api/products/{$this->milk->id}", $base + ['units' => [['name' => 'Case', 'factor' => 24, 'barcode' => '4800000000031']]])
            ->assertStatus(422)->assertJsonValidationErrors('units.0.barcode');
        $this->putJson("/api/products/{$this->milk->id}", $base + ['barcode' => '4800000000120'])->assertStatus(422)->assertJsonValidationErrors('barcode');
        $this->putJson("/api/products/{$this->milk->id}", $base + ['barcode' => '111', 'units' => [['name' => 'Case', 'factor' => 24, 'barcode' => '111']]])
            ->assertStatus(422)->assertJsonValidationErrors('units.0.barcode');
        $this->putJson("/api/products/{$this->milk->id}", $base + ['units' => [['name' => 'Case', 'factor' => 0]]])->assertStatus(422)->assertJsonValidationErrors('units.0.factor');
        $this->putJson("/api/products/{$this->milk->id}", $base + ['units' => [['name' => 'Case', 'factor' => 24], ['name' => 'case', 'factor' => 12]]])
            ->assertStatus(422)->assertJsonValidationErrors('units.1.name');
        // lot / serial products sell in their base unit only
        $this->putJson("/api/products/{$this->milk->id}", $base + ['tracking' => 'batch', 'track_stock' => true, 'units' => [['name' => 'Case', 'factor' => 24]]])->assertStatus(422);
        // a unit id of another product
        $this->putJson("/api/products/{$this->milk->id}", $base + ['units' => [['id' => $this->box->id, 'name' => 'Case', 'factor' => 24]]])
            ->assertStatus(422)->assertJsonPath('message', 'Unit Case doesn\'t belong to this product.');

        // removing a unit leaves past sales with their unit's name and factor; omitting `units` keeps them
        $this->putJson("/api/products/{$this->soap->id}", ['sku' => $this->soap->sku, 'name' => 'Dish Soap', 'unit' => 'pc', 'price' => 8900, 'tax_class' => 'vatable'])
            ->assertOk()->assertJsonCount(2, 'data.units');
        $this->putJson("/api/products/{$this->soap->id}", ['sku' => $this->soap->sku, 'name' => 'Dish Soap', 'unit' => 'pc', 'price' => 8900, 'tax_class' => 'vatable',
            'units' => [['id' => $this->pack->id, 'name' => 'Pack of 3', 'factor' => 3, 'barcode' => '4800000000031', 'price' => 24000]]])
            ->assertOk()->assertJsonCount(1, 'data.units')->assertJsonPath('data.units.0.price', 24000);
        $this->assertNull(ProductUnit::find($this->box->id));

        $this->actingAsUserWith(['register-use']);
        $this->putJson("/api/products/{$this->soap->id}", $base)->assertForbidden();
    }

    public function test_the_erp_gets_pieces_and_its_item_units_become_selling_units(): void
    {
        $this->soap->update(['sku' => 'SOAP', 'erp_synced' => true]);
        $this->store->update(['erp_store_code' => 'MAIN01']);
        ErpSetting::current()->update(['enabled' => true, 'base_url' => 'https://erp.test', 'client_id' => 'c', 'client_secret' => 's']);
        Http::fake([
            'erp.test/api/oauth/token' => Http::response(['access_token' => 't', 'expires_in' => 3600]),
            'erp.test/api/v1/pos/shifts' => Http::response(['data' => ['id' => 1, 'status' => 'posted']], 201),
            'erp.test/api/v1/pos/stores/*' => Http::response(['data' => ['code' => 'MAIN01', 'warehouse_id' => 7, 'customer_code' => 'WALKIN', 'price_list' => null, 'tax_codes' => ['vatable' => 'OUT-STD']]]),
            'erp.test/api/v1/items*' => Http::response(['data' => [['id' => 1, 'code' => 'SOAP', 'name' => 'Dish Soap', 'type' => 'inventory', 'uom' => ['code' => 'PC'],
                'barcode' => null, 'is_sold' => true, 'sales_price' => '89', 'active' => true, 'updated_at' => '2027-01-15T01:00:00+00:00',
                'units' => [['uom' => ['code' => 'BOX', 'name' => 'Box of 12'], 'qty_per_unit' => '12.000000', 'barcode' => '4800000000999'],
                    ['uom' => ['code' => 'PK3', 'name' => 'Pack'], 'qty_per_unit' => '3.000000', 'barcode' => '4800000000031']]]], 'meta' => ['has_more' => false]]),
            'erp.test/api/v1/business-partners*' => Http::response(['data' => [], 'meta' => ['has_more' => false]]),
            'erp.test/api/v1/stock*' => Http::response(['data' => [], 'meta' => ['has_more' => false]]),
        ]);

        $this->actingAsUserWith(['shift-use', 'register-use']);
        $id = $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 0])->assertCreated()->json('data.id');
        $this->postJson('/api/sales', $this->ticket([], [['method' => 'cash', 'amount' => 25000]], ['lines' => [
            ['product_id' => $this->soap->id, 'quantity' => 1, 'unit_id' => $this->pack->id]]]))->assertCreated();
        $this->postJson("/api/shifts/{$id}/close", ['counted_cash' => 25000])->assertOk();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/pos/shifts') && $r->data()['sales'][0]['lines'][0]['quantity'] === '3.000');

        $this->actingAsUserWith(['erp-sync-run']);
        $this->postJson('/api/erp/pulls')->assertOk();
        $box = ProductUnit::where('product_id', $this->soap->id)->where('erp_uom', 'BOX')->firstOrFail();
        $this->assertSame(['Box of 12', '12.000', '4800000000999', null], [$box->name, (string) $box->factor, $box->barcode, $box->price]);
        // the ERP's PK3 barcode is the local pack's: kept off the new unit, with a warning
        $this->assertNull(ProductUnit::where('erp_uom', 'PK3')->value('barcode'));
        $this->assertStringContainsString('4800000000031', implode(' ', ErpPullRun::latest('id')->first()->counts['warnings']));
    }
}
