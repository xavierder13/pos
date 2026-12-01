<?php

namespace Tests\Feature\Sales;

use App\Models\Location;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockLevel;
use App\Models\Terminal;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Support\Rbac;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;

class SaleTest extends ApiTestCase
{
    private Terminal $terminal;

    private Product $bread;   // vatable, SC/PWD eligible, ₱112.00

    private Product $soda;    // vatable, ₱56.00

    private Product $rice;    // VAT-exempt, ₱50.00, no stock tracking

    protected function setUp(): void
    {
        parent::setUp();
        $store = Location::factory()->create(['type' => 'store']);
        $this->terminal = Terminal::factory()->create(['location_id' => $store->id, 'code' => 'T1']);
        $this->bread = Product::factory()->create(['price' => 11200, 'sc_pwd_eligible' => true]);
        $this->soda = Product::factory()->create(['price' => 5600]);
        $this->rice = Product::factory()->create(['price' => 5000, 'tax_class' => 'exempt', 'track_stock' => false]);
        app(InventoryService::class)->opening(['location_id' => $store->id, 'lines' => [
            ['product_id' => $this->bread->id, 'quantity' => 10], ['product_id' => $this->soda->id, 'quantity' => 10],
        ]], User::factory()->create()->id);
    }

    /**
     * @param  array<int, array{0: Product, 1: int|string}>  $lines
     * @return array<string, mixed>
     */
    private function payload(array $lines, int $total, array $extra = [], ?array $payments = null): array
    {
        return [
            'client_id' => (string) Str::ulid(),
            'terminal_id' => $this->terminal->id,
            'lines' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1]], $lines),
            'payments' => $payments ?? [['method' => 'cash', 'amount' => $total]],
            'expected_total' => $total,
            ...$extra,
        ];
    }

    private function onHand(Product $product): float
    {
        return (float) StockLevel::where('product_id', $product->id)->where('location_id', $this->terminal->location_id)->value('quantity');
    }

    public function test_a_sale_is_stored_with_lines_payments_stock_and_a_gap_free_number(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/sales', $this->payload([[$this->bread, 1], [$this->soda, 2], [$this->rice, 1]], 27400, [], [
            ['method' => 'card', 'amount' => 7400, 'reference' => 'APPR-1'], ['method' => 'cash', 'amount' => 30000],
        ]))->assertCreated()
            ->assertJsonPath('data.display_number', 'SI-000000001')
            ->assertJsonPath('data.total', 27400)
            ->assertJsonPath('data.vat_amount', 2400)
            ->assertJsonPath('data.vat_exempt_sales', 5000)
            ->assertJsonPath('data.change_amount', 10000)
            ->assertJsonCount(3, 'data.lines')
            ->assertJsonPath('data.payments.0.reference', 'APPR-1');

        $this->assertSame(9.0, $this->onHand($this->bread));
        $this->assertSame(8.0, $this->onHand($this->soda));
        $this->assertDatabaseHas('stock_documents', ['type' => 'sale', 'reference' => 'SI-000000001']);
        $this->assertSame(1, $this->terminal->fresh()->last_invoice_no);
        $this->assertSame(27400, $this->terminal->fresh()->accumulated_sales);

        $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5600))->assertCreated()
            ->assertJsonPath('data.display_number', 'SI-000000002');
    }

    public function test_the_same_sale_sent_twice_is_stored_once(): void
    {
        $this->actingAsAdmin();
        $payload = $this->payload([[$this->bread, 1]], 11200);

        $id = $this->postJson('/api/sales', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/sales', $payload)->assertOk()->assertJsonPath('data.id', $id);

        $this->assertSame(1, Sale::count());
        $this->assertSame(9.0, $this->onHand($this->bread));
    }

    public function test_totals_and_payments_are_checked_on_the_server(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/sales', $this->payload([[$this->bread, 1]], 10000))->assertStatus(422)
            ->assertJsonPath('message', 'Prices changed since the register loaded them: reload the register and try again.');
        $this->postJson('/api/sales', $this->payload([[$this->bread, 1]], 11200, [], [['method' => 'cash', 'amount' => 11000]]))
            ->assertStatus(422);
        $this->postJson('/api/sales', $this->payload([[$this->bread, 1]], 11200, [], [['method' => 'ewallet', 'amount' => 12000]]))
            ->assertStatus(422);
        $this->postJson('/api/sales', ['lines' => []])->assertStatus(422)
            ->assertJsonValidationErrors(['client_id', 'terminal_id', 'lines', 'payments', 'expected_total']);

        $this->terminal->update(['active' => false]);
        $this->postJson('/api/sales', $this->payload([[$this->bread, 1]], 11200))->assertStatus(422);
        $this->assertSame(0, Sale::count());
    }

    public function test_senior_discount_is_vat_exempt_and_recorded(): void
    {
        $this->actingAsAdmin();
        $senior = ['statutory' => ['type' => 'senior', 'name' => 'Lola Nena', 'id_no' => 'SC-12345']];

        $this->postJson('/api/sales', $this->payload([[$this->bread, 1], [$this->soda, 1]], 13600, $senior))->assertCreated()
            ->assertJsonPath('data.sc_pwd_discount_amount', 2000)
            ->assertJsonPath('data.vat_exempt_amount', 1200)
            ->assertJsonPath('data.vat_amount', 600)
            ->assertJsonPath('data.statutory.name', 'Lola Nena')
            ->assertJsonPath('data.lines.0.invoice_class', 'exempt');

        $this->postJson('/api/sales', $this->payload([[$this->bread, 1]], 8000, $senior + ['discount_pct' => 10]))
            ->assertStatus(422);
        $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5600, $senior))->assertStatus(422)
            ->assertJsonPath('message', 'No item in this sale qualifies for the senior citizen / PWD discount.');
        $this->postJson('/api/sales', $this->payload([[$this->bread, 1]], 8000, ['statutory' => ['type' => 'senior']]))
            ->assertStatus(422)->assertJsonValidationErrors(['statutory.name', 'statutory.id_no']);
    }

    public function test_manual_discount_needs_its_permission(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5040, ['discount_pct' => 10]))->assertStatus(403);

        $this->actingAsUserWith(['register-use', 'sale-discount']);
        $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5040, ['discount_pct' => 10]))->assertCreated()
            ->assertJsonPath('data.discount_amount', 560);
    }

    public function test_permissions(): void
    {
        $this->actingAsUserWith(['sale-list']);
        $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5600))->assertStatus(403);

        $this->actingAsUserWith(['register-use']);
        $id = $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5600))->assertCreated()->json('data.id');
        $this->getJson('/api/sales')->assertStatus(403);
        $this->getJson("/api/sales/{$id}")->assertStatus(403);
        $this->postJson("/api/sales/{$id}/refunds", [])->assertStatus(403);

        $this->actingAsUserWith(['sale-list']);
        $this->getJson('/api/sales?search=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson("/api/sales/{$id}")->assertOk()->assertJsonPath('data.lines.0.refunded_quantity', 0);
    }

    public function test_a_completed_sale_cannot_be_changed_or_deleted(): void
    {
        $this->actingAsAdmin();
        $id = $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5600))->json('data.id');

        $this->putJson("/api/sales/{$id}", ['total' => 1])->assertStatus(405);
        $this->deleteJson("/api/sales/{$id}")->assertStatus(405);
    }

    public function test_refunds_are_new_documents_that_restock(): void
    {
        $this->actingAsAdmin();
        $sale = $this->postJson('/api/sales', $this->payload([[$this->bread, 2], [$this->soda, 1]], 28000))->json('data');
        $breadLine = $sale['lines'][0]['id'];
        $sodaLine = $sale['lines'][1]['id'];
        $refund = fn (array $lines, array $extra = []) => $this->postJson("/api/sales/{$sale['id']}/refunds", [
            'terminal_id' => $this->terminal->id, 'reason' => 'Damaged', 'method' => 'cash', 'lines' => $lines, ...$extra,
        ]);

        $refund([['sale_line_id' => $breadLine, 'quantity' => 1]])->assertCreated()
            ->assertJsonPath('data.display_number', 'RF-000000001')
            ->assertJsonPath('data.total', 11200)
            ->assertJsonPath('data.original.display_number', 'SI-000000001');
        $this->assertSame(9.0, $this->onHand($this->bread));

        $refund([['sale_line_id' => $breadLine, 'quantity' => 2]])->assertStatus(422);
        $refund([['sale_line_id' => 999999, 'quantity' => 1]])->assertStatus(422);
        $refund([['sale_line_id' => $breadLine, 'quantity' => 1], ['sale_line_id' => $sodaLine, 'quantity' => 1]], ['restock' => false])
            ->assertCreated()->assertJsonPath('data.display_number', 'RF-000000002')->assertJsonPath('data.total', 16800);
        $this->assertSame(9.0, $this->onHand($this->bread));   // not restocked

        // all refunded: the refunds add back up to the sale to the centavo
        $this->assertSame(28000, (int) Sale::where('type', 'refund')->sum('total'));
        $this->assertSame(28000, $this->terminal->fresh()->accumulated_refunds);
        $this->getJson("/api/sales/{$sale['id']}")->assertJsonCount(2, 'data.refunds')
            ->assertJsonPath('data.lines.0.refunded_quantity', 2);
        $this->getJson("/api/audit-trail?record=Sale&record_id={$sale['id']}")->assertOk()->assertJsonPath('meta.total', 2);

        $refundId = Sale::where('type', 'refund')->value('id');
        $this->postJson("/api/sales/{$refundId}/refunds", ['terminal_id' => $this->terminal->id, 'reason' => 'x', 'method' => 'cash',
            'lines' => [['sale_line_id' => 1, 'quantity' => 1]]])->assertStatus(422);
    }

    public function test_senior_refund_in_parts_adds_back_up(): void
    {
        $this->actingAsAdmin();
        $sale = $this->postJson('/api/sales', $this->payload([[$this->bread, 3]], 24000,
            ['statutory' => ['type' => 'pwd', 'name' => 'Juan', 'id_no' => 'PWD-1']]))->assertCreated()->json('data');
        $line = $sale['lines'][0]['id'];

        foreach ([1, 1, 1] as $qty) {
            $this->postJson("/api/sales/{$sale['id']}/refunds", ['terminal_id' => $this->terminal->id, 'reason' => 'Return',
                'method' => 'cash', 'lines' => [['sale_line_id' => $line, 'quantity' => $qty]]])->assertCreated();
        }
        $this->assertSame($sale['total'], (int) Sale::where('type', 'refund')->sum('total'));
        $this->assertSame($sale['sc_pwd_discount_amount'], (int) Sale::where('type', 'refund')->sum('sc_pwd_discount_amount'));
    }

    public function test_a_reused_sale_id_with_another_sale_is_refused(): void
    {
        $this->actingAsAdmin();
        $payload = $this->payload([[$this->bread, 1]], 11200);
        $this->postJson('/api/sales', $payload)->assertCreated();

        $changed = $this->payload([[$this->bread, 1], [$this->soda, 1]], 16800);
        $changed['client_id'] = $payload['client_id'];
        $this->postJson('/api/sales', $changed)->assertStatus(422)->assertJsonPath('message', 'This sale ID is already used by another sale.');
        $this->assertSame(1, Sale::count());
    }

    public function test_rules_around_discounts(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 1, ['discount_pct' => 100]))
            ->assertStatus(422)->assertJsonValidationErrors('discount_pct');
        $this->postJson('/api/sales', $this->payload([[$this->bread, 1]], 11200,
            ['statutory' => ['type' => 'senior', 'name' => 'A', 'id_no' => 'B']]))->assertStatus(422);   // the screen forgot the discount
    }

    public function test_refunds_stay_at_the_selling_store_and_need_their_permission(): void
    {
        $this->actingAsAdmin();
        $sale = $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5600))->json('data');
        $other = Terminal::factory()->create();   // another store
        $body = ['terminal_id' => $other->id, 'reason' => 'x', 'method' => 'cash', 'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1]]];

        $this->postJson("/api/sales/{$sale['id']}/refunds", $body)->assertStatus(422)
            ->assertJsonPath('message', 'Refund this sale at a terminal of the store that sold it.');

        $this->actingAsUserWith(['sale-list']);
        $this->postJson("/api/sales/{$sale['id']}/refunds", ['terminal_id' => $this->terminal->id] + $body)->assertStatus(403);
        $this->assertSame(0, Sale::where('type', 'refund')->count());
    }

    public function test_fractional_refunds_add_back_up_exactly(): void
    {
        $this->actingAsAdmin();
        $sale = $this->postJson('/api/sales', $this->payload([[$this->rice, '1.000']], 5000))->json('data');
        $line = $sale['lines'][0]['id'];

        foreach (['0.7', '0.1', '0.2'] as $qty) {
            $this->postJson("/api/sales/{$sale['id']}/refunds", ['terminal_id' => $this->terminal->id, 'reason' => 'Return',
                'method' => 'cash', 'lines' => [['sale_line_id' => $line, 'quantity' => $qty]]])->assertCreated();
        }
        $this->assertSame(5000, (int) Sale::where('type', 'refund')->sum('total'));
        $this->getJson("/api/sales/{$sale['id']}")->assertJsonPath('data.lines.0.refunded_quantity', 1);
    }

    public function test_private_details_are_shown_only_where_needed(): void
    {
        $this->actingAsAdmin();
        $id = $this->postJson('/api/sales', $this->payload([[$this->bread, 1]], 8000,
            ['statutory' => ['type' => 'senior', 'name' => 'Lola', 'id_no' => 'SC-12345']]))->json('data.id');
        $this->getJson('/api/sales')->assertJsonPath('data.0.statutory.id_no', '••••2345');
        $this->getJson("/api/sales/{$id}")->assertJsonPath('data.statutory.id_no', 'SC-12345');

        $this->actingAsUserWith(['register-use']);
        $this->getJson('/api/terminals')->assertOk()->assertJsonMissingPath('data.0.accumulated_sales');
    }

    public function test_a_terminal_with_sales_keeps_its_invoice_details(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5600))->assertCreated();
        $t = $this->terminal;
        $base = ['code' => $t->code, 'name' => 'Renamed', 'location_id' => $t->location_id];

        $this->putJson("/api/terminals/{$t->id}", $base)->assertOk();
        $this->putJson("/api/terminals/{$t->id}", ['code' => 'NEW'] + $base)->assertStatus(422);
        $this->putJson("/api/terminals/{$t->id}", $base + ['machine_id' => 'MIN-2'])->assertStatus(422);
        $this->deleteJson("/api/terminals/{$t->id}")->assertStatus(422);
    }

    public function test_a_sold_product_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/sales', $this->payload([[$this->rice, 1]], 5000))->assertCreated();   // no stock tracking

        $this->deleteJson("/api/products/{$this->rice->id}")->assertStatus(422)
            ->assertJsonPath('message', 'This product has been sold: deactivate it instead of deleting it.');
    }

    public function test_with_a_real_token(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);
        $user->assignRole(Rbac::ADMINISTRATOR);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])->json('access_token');

        $this->withToken($token)->postJson('/api/sales', $this->payload([[$this->soda, 1]], 5600))->assertCreated();
        $this->withToken($token)->getJson('/api/sales')->assertOk()->assertJsonPath('meta.total', 1);
    }
}
