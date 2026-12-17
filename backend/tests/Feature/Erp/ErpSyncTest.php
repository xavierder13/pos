<?php

namespace Tests\Feature\Erp;

use App\Models\Customer;
use App\Models\ErpSetting;
use App\Models\ErpShiftUpload;
use App\Models\Product;
use App\Models\Shift;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;
use Tests\Feature\Sales\SalesTestSetup;

/**
 * POS ↔ ERP: closed shifts go up through an outbox (posted, kept and retried when the ERP can't post them), items,
 * prices, customers and stock come down, and purchasing / stock documents stay in the ERP while connected. The ERP is
 * faked over HTTP (its real side is tested in ~/projects/erp, PosShiftTest).
 */
class ErpSyncTest extends ApiTestCase
{
    use SalesTestSetup;

    private array $shiftResponses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
        $this->store->update(['erp_store_code' => 'MAIN01']);
        foreach (['coffee' => 'COFFEE', 'milk' => 'MILK', 'eggs' => 'EGGS', 'soap' => 'SOAP'] as $p => $sku) {
            $this->{$p}->update(['sku' => $sku, 'erp_synced' => true]);
        }
        ErpSetting::current()->update(['enabled' => true, 'base_url' => 'https://erp.test', 'client_id' => 'erpc_pos', 'client_secret' => 'erps_secret']);
        $this->fakeErp();
    }

    private function fakeErp(array $stock = ['MILK' => '30', 'EGGS' => '10', 'SOAP' => '5']): void
    {
        Http::fake([
            'erp.test/api/oauth/token' => Http::response(['access_token' => 'erpt_x', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            'erp.test/api/v1/pos/stores/*' => Http::response(['data' => ['code' => 'MAIN01', 'warehouse_id' => 7, 'warehouse_code' => 'MAIN',
                'customer_code' => 'WALKIN', 'price_list' => null, 'tax_codes' => ['vatable' => 'OUT-STD', 'exempt' => 'OUT-EXEMPT'],
                'tenders' => ['cash', 'card'], 'tax_classes' => ['vatable', 'exempt']]]),
            'erp.test/api/v1/pos/shifts' => function () {
                return array_shift($this->shiftResponses) ?? Http::response(['data' => ['id' => 99, 'status' => 'posted']], 201);
            },
            'erp.test/api/v1/items*' => Http::response(['data' => [
                ['id' => 1, 'code' => 'MILK', 'name' => 'Fresh Milk 1L', 'type' => 'inventory', 'item_group' => ['name' => 'Dairy'], 'uom' => ['code' => 'PC'],
                    'barcode' => '4800000000017', 'is_sold' => true, 'sales_price' => '118.50', 'sales_tax_code' => ['code' => 'OUT-STD'], 'active' => true, 'updated_at' => '2027-01-15T01:00:00+00:00'],
                ['id' => 2, 'code' => 'RICE5', 'name' => 'Rice 5kg', 'type' => 'inventory', 'item_group' => ['name' => 'Grocery'], 'uom' => ['code' => 'BAG'],
                    'barcode' => null, 'is_sold' => true, 'sales_price' => '320', 'sales_tax_code' => ['code' => 'OUT-EXEMPT'], 'active' => true, 'updated_at' => '2027-01-15T02:00:00+00:00'],
            ], 'meta' => ['has_more' => false, 'next_cursor' => null]]),
            'erp.test/api/v1/business-partners*' => Http::response(['data' => [
                ['code' => 'ACME', 'name' => 'Acme Hardware', 'phone' => '0917', 'email' => null, 'billing_address' => 'Cebu', 'active' => true, 'updated_at' => '2027-01-15T01:00:00+00:00'],
                ['code' => 'WALKIN', 'name' => 'Walk-in', 'active' => true, 'updated_at' => '2027-01-15T01:00:00+00:00'],
            ], 'meta' => ['has_more' => false]]),
            'erp.test/api/v1/stock*' => Http::response(['data' => collect($stock)->map(fn ($q, $code) => ['item_code' => $code, 'on_hand' => $q])->values()->all(),
                'meta' => ['has_more' => false]]),
        ]);
    }

    /** An open shift with a cash sale, a senior sale and a return; closed through the API. */
    private function closedShift(): Shift
    {
        $this->actingAsUserWith(['shift-use', 'register-use', 'sale-return']);
        $id = $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 100000])->assertCreated()->json('data.id');
        $sale = $this->postJson('/api/sales', $this->ticket([[$this->milk, 2], [$this->soap, 1]], [['method' => 'cash', 'amount' => 50000]]))->assertCreated()->json('data');
        $this->postJson('/api/sales', $this->ticket([[$this->eggs, 1]], [['method' => 'card', 'amount' => 13500]]))->assertCreated();
        $this->postJson("/api/sales/{$sale['id']}/returns", ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'expired',
            'refund_method' => 'cash', 'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1, 'restock' => false]]])->assertCreated();
        $this->postJson("/api/shifts/{$id}/close", ['counted_cash' => 100000 + 31900 - 11500])->assertOk();

        return Shift::findOrFail($id);
    }

    public function test_a_closed_shift_is_sent_to_the_erp_exactly_as_the_pos_recorded_it(): void
    {
        $shift = $this->closedShift();
        $upload = ErpShiftUpload::where('shift_id', $shift->id)->firstOrFail();
        $this->assertSame('posted', $upload->status, (string) $upload->message);   // sent right after the close's response
        $this->assertSame(99, $upload->erp_shift_id);

        Http::assertSent(function (Request $r) use ($shift) {
            if (! str_ends_with($r->url(), '/api/v1/pos/shifts')) {
                return false;
            }
            $d = $r->data();
            $this->assertSame(['MAIN01', 'MAIN01', 1], [$d['store_code'], $d['terminal_code'], $d['z_number']]);
            $this->assertSame("pos-shift-{$shift->id}-1", $r->header('Idempotency-Key')[0]);
            $this->assertCount(3, $d['sales']);
            [$sale, $eggs, $return] = $d['sales'];
            $this->assertSame([23000, 8900], array_column($sale['lines'], 'amount'));
            $this->assertSame(31900, $sale['total']);
            $this->assertSame([['method' => 'cash', 'amount' => 31900]], $sale['payments']);   // what it settles, not the ₱500 tendered
            $this->assertSame('exempt', $eggs['lines'][0]['tax_class']);
            $this->assertSame('return', $return['type']);
            $this->assertFalse($return['lines'][0]['restock']);
            $this->assertSame($sale['number'], $return['original_number']);
            $this->assertNull($sale['customer_code']);

            return true;
        });
    }

    public function test_a_shift_the_erp_cannot_post_is_kept_and_retried(): void
    {
        $this->shiftResponses = [
            Http::response(['data' => ['id' => 5, 'status' => 'failed', 'error' => 'The posting period 2027-01 is locked.']], 202),
            Http::response(['message' => 'Server Error'], 500),
        ];
        $shift = $this->closedShift();
        $upload = ErpShiftUpload::where('shift_id', $shift->id)->firstOrFail();
        $this->assertSame('failed', $upload->status);
        $this->assertStringContainsString('period 2027-01 is locked', $upload->message);
        $this->assertTrue($upload->next_attempt_at->isFuture());

        // not due yet: the scheduled run leaves it; a second failure waits longer
        $this->artisan('erp:sync')->assertSuccessful();
        $this->assertSame(1, $upload->fresh()->attempts);
        $this->travel(6)->minutes();
        $this->artisan('erp:sync')->assertSuccessful();
        $this->assertSame(2, $upload->fresh()->attempts);
        $this->assertStringContainsString('had an error (500)', $upload->fresh()->message);
        $this->assertTrue($upload->fresh()->next_attempt_at->gt(now()->addMinutes(9)));

        $this->actingAsUserWith(['erp-sync-list', 'erp-sync-run']);
        $this->getJson('/api/erp/uploads?status=failed')->assertOk()->assertJsonPath('data.0.id', $upload->id);
        $this->postJson("/api/erp/uploads/{$upload->id}/retry")->assertOk()->assertJsonPath('data.status', 'posted');
        $this->postJson("/api/erp/uploads/{$upload->id}/retry")->assertStatus(422);
    }

    public function test_an_unreachable_erp_or_missing_store_code_leaves_the_upload_failed_with_why(): void
    {
        Http::fake(['erp.test/*' => Http::failedConnection()]);
        $shift = $this->closedShift();
        $this->assertStringContainsString('could not be reached', ErpShiftUpload::where('shift_id', $shift->id)->value('message'));

        $this->store->update(['erp_store_code' => null]);
        $this->travel(10)->minutes();
        $this->artisan('erp:sync')->assertSuccessful();
        $this->assertStringContainsString('Set the ERP store code of location MAIN', ErpShiftUpload::where('shift_id', $shift->id)->value('message'));
    }

    public function test_nothing_is_queued_while_not_connected(): void
    {
        ErpSetting::current()->update(['enabled' => false]);
        $this->closedShift();
        $this->assertSame(0, ErpShiftUpload::count());
        Http::assertNothingSent();
    }

    public function test_pull_brings_items_prices_customers_and_stock_less_unposted_sales(): void
    {
        // an open shift sold 2 milk: the ERP doesn't know yet, so on hand = ERP 30 − 2
        $this->actingAsUserWith(['shift-use', 'register-use']);
        $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 0])->assertCreated();
        $this->postJson('/api/sales', $this->ticket([[$this->milk, 2]], [['method' => 'cash', 'amount' => 23000]]))->assertCreated();

        $this->actingAsUserWith(['erp-sync-run', 'erp-sync-list']);
        $this->postJson('/api/erp/pulls')->assertOk()->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.counts.products', 2)->assertJsonPath('data.counts.customers', 1);

        $milk = $this->milk->fresh();
        $this->assertSame([11850, 'Fresh Milk 1L', '4800000000017', 'pc', 'Dairy'], [$milk->price, $milk->name, $milk->barcode, $milk->unit, $milk->category->name]);
        $rice = Product::where('sku', 'RICE5')->firstOrFail();
        $this->assertSame([32000, 'exempt', true, 'bag'], [$rice->price, $rice->tax_class, $rice->erp_synced, $rice->unit]);
        $this->assertTrue(Customer::where('code', 'ACME')->where('erp_synced', true)->exists());
        $this->assertFalse(Customer::where('code', 'WALKIN')->exists());

        $this->assertEquals(28, $this->onHand($this->milk));
        $this->assertEquals(10, $this->onHand($this->eggs));
        $this->assertNotNull(ErpSetting::current()->cursors['items']);

        // the next pull asks only for what changed since
        $this->postJson('/api/erp/pulls')->assertOk();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/api/v1/items') && str_contains(urldecode($r->url()), 'updated_since=2027-01-15T02:00:00'));
    }

    public function test_purchasing_and_stock_documents_stay_in_the_erp_while_connected(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/inventory/receipts', ['location_id' => $this->store->id, 'lines' => [['product_id' => $this->milk->id, 'quantity' => 5, 'unit_cost' => 9000]]])
            ->assertStatus(422)->assertJsonPath('message', 'Receiving stock is done in the ERP while the POS is connected to it. Stock here is refreshed from the ERP (only lot / serial products are received, adjusted or moved here).');
        // lot products keep their stock here (the ERP's stock list has no lots)
        $syrup = Product::factory()->create(['tracking' => 'batch']);
        $this->postJson('/api/inventory/receipts', ['location_id' => $this->store->id, 'lines' => [['product_id' => $syrup->id, 'quantity' => 5, 'unit_cost' => 9000,
            'lot_no' => 'L1', 'expiry_date' => now()->addYear()->toDateString()]]])->assertCreated();
        $this->getJson('/api/store-settings')->assertOk()->assertJsonPath('data.erp_connected', true);
    }

    public function test_connection_settings_keep_the_secret_and_need_their_permissions(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->getJson('/api/erp/connection')->assertForbidden();
        $this->getJson('/api/erp/uploads')->assertForbidden();
        $this->postJson('/api/erp/pulls')->assertForbidden();

        $this->actingAsUserWith(['erp-connection-edit']);
        $res = $this->getJson('/api/erp/connection')->assertOk()->assertJsonPath('data.has_secret', true)->assertJsonPath('data.connected', true);
        $this->assertStringNotContainsString('erps_secret', $res->getContent());
        $this->postJson('/api/erp/connection/test')->assertOk()->assertJsonPath('data.stores.0.ok', true);
        $this->putJson('/api/erp/connection', ['enabled' => false, 'base_url' => 'https://erp.test', 'client_id' => 'erpc_pos', 'client_secret' => ''])->assertOk();
        $this->assertSame('erps_secret', ErpSetting::current()->client_secret);
        // the stored secret never follows a changed address (it would be sent there on the next sign-in)
        $this->putJson('/api/erp/connection', ['enabled' => true, 'base_url' => 'https://evil.test', 'client_id' => 'erpc_pos', 'client_secret' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('client_secret');
        $this->assertSame('https://erp.test', ErpSetting::current()->base_url);
        $this->putJson('/api/erp/connection', ['enabled' => true, 'base_url' => 'https://erp.test', 'client_id' => 'erpc_pos', 'client_secret' => ''])->assertOk();
        $this->putJson('/api/erp/connection', ['enabled' => true, 'base_url' => 'ftp://erp.test', 'client_id' => 'x'])->assertStatus(422)->assertJsonValidationErrors('base_url');

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/erp/connection')->assertUnauthorized();
    }
}
