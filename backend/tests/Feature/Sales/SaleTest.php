<?php

namespace Tests\Feature\Sales;

use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StoreSetting;
use Tests\Feature\ApiTestCase;

class SaleTest extends ApiTestCase
{
    use SalesTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
    }

    public function test_completing_a_sale_writes_everything_in_one_go(): void
    {
        $this->actingAsUserWith(['register-use']);
        $shift = $this->openShift();

        $res = $this->postJson('/api/sales', $this->ticket([[$this->coffee, 1], [$this->milk, 2]], [['method' => 'cash', 'amount' => 50000]]))
            ->assertCreated()
            ->assertJsonPath('data.number', 'MAIN01-00000001')
            ->assertJsonPath('data.subtotal', 35000)
            ->assertJsonPath('data.total', 35000)
            ->assertJsonPath('data.vat_amount', 3750)             // 35000 × 12 / 112
            ->assertJsonPath('data.change_amount', 15000)
            ->assertJsonPath('data.payments.0.amount', 35000)     // cash applied = tendered − change
            ->assertJsonPath('data.payments.0.tendered', 50000)
            ->assertJsonPath('data.shift_id', $shift->id);

        $this->assertSame(18.0, $this->onHand($this->milk));
        $this->assertSame(1, StockMovement::where('quantity', '<', 0)->count());   // the coffee isn't stocked
        $this->assertSame(35000, $this->till->fresh()->grand_total);
        $this->assertSame(2, $this->till->fresh()->next_invoice_no);
        $this->assertNotNull(Sale::find($res->json('data.id'))->stock_document_id);
    }

    public function test_the_server_prices_the_sale_not_the_register(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $ticket = $this->ticket([[$this->soap, 1]], [['method' => 'card', 'amount' => 8900]]);
        $ticket['lines'][0]['price'] = 1;   // ignored

        $this->postJson('/api/sales', $ticket)->assertCreated()->assertJsonPath('data.total', 8900)->assertJsonPath('data.lines.0.price', 8900);
    }

    public function test_a_retry_with_the_same_id_is_the_same_sale(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $ticket = $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]]);

        $this->postJson('/api/sales', $ticket)->assertCreated();
        $this->postJson('/api/sales', $ticket)->assertOk()->assertJsonPath('data.number', 'MAIN01-00000001');
        $this->assertSame(1, Sale::count());
        $this->assertSame(4.0, $this->onHand($this->soap));
    }

    public function test_selling_needs_an_open_shift(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]]))
            ->assertStatus(422)->assertJsonPath('message', 'Open a shift on Till 1 first.');
    }

    public function test_payments_must_cover_the_total_and_only_cash_overpays(): void
    {
        $this->actingAsAdmin();
        $this->openShift();

        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8000]]))
            ->assertStatus(422)->assertJsonPath('message', 'The payments don\'t cover the total.');
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'card', 'amount' => 9000]]))
            ->assertStatus(422)->assertJsonPath('message', 'Only cash can be more than the balance due.');
        // split: card part, cash the rest with change
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'card', 'amount' => 5000, 'reference' => 'AUTH1'], ['method' => 'cash', 'amount' => 5000]]))
            ->assertCreated()->assertJsonPath('data.change_amount', 1100)->assertJsonPath('data.payments.1.amount', 3900);
        $this->assertSame(0, Sale::where('total', '!=', 8900)->count());
    }

    public function test_stock_may_go_negative_on_a_sale(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 7]], [['method' => 'cash', 'amount' => 62300]]))->assertCreated();

        $this->assertSame(-2.0, $this->onHand($this->soap));
    }

    public function test_senior_discount_needs_an_id_and_an_eligible_item(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $senior = ['type' => 'senior', 'id_no' => 'QC-12345', 'name' => 'Lola Nena'];

        $this->postJson('/api/sales', $this->ticket([[$this->coffee, 1]], [['method' => 'cash', 'amount' => 8571]], ['statutory' => ['type' => 'senior']]))
            ->assertStatus(422)->assertJsonValidationErrors(['statutory.id_no', 'statutory.name']);
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['statutory' => $senior]))
            ->assertStatus(422);

        $this->postJson('/api/sales', $this->ticket([[$this->coffee, 1], [$this->soap, 1]], [['method' => 'cash', 'amount' => 17471]], ['statutory' => $senior]))
            ->assertCreated()
            ->assertJsonPath('data.statutory_discount', 2143)
            ->assertJsonPath('data.vat_exemption', 1286)
            ->assertJsonPath('data.total', 8571 + 8900)
            ->assertJsonPath('data.exempt_sales', 8571)
            ->assertJsonPath('data.statutory_id_no', 'QC-12345');
    }

    public function test_a_big_discount_needs_the_override_permission(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->openShift();
        StoreSetting::current()->update(['max_discount_bp' => 1000]);   // 10 %

        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['discount_pct' => 15]))
            ->assertStatus(403);
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['discount_pct' => 10]))
            ->assertCreated()->assertJsonPath('data.discount_amount', 890);

        $this->actingAsUserWith(['register-use', 'sale-discount-override']);
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['discount_pct' => 15]))->assertCreated();
    }

    public function test_loyalty_points_are_earned_and_can_pay(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        StoreSetting::current()->update(['loyalty_enabled' => true, 'points_earn_per' => 10000, 'point_value' => 100]);
        $customer = $this->customer(points: 50);

        // ₱235: 30 points (₱30) + cash ₱205 → earns floor(205 / 100) = 2
        $this->postJson('/api/sales', $this->ticket([[$this->coffee, 1], [$this->milk, 1]],
            [['method' => 'points', 'amount' => 3000], ['method' => 'cash', 'amount' => 20500]], ['customer_id' => $customer->id]))
            ->assertCreated()->assertJsonPath('data.points_redeemed', 30)->assertJsonPath('data.points_earned', 2);
        $this->assertSame(22, $customer->fresh()->points);

        $this->postJson('/api/sales', $this->ticket([[$this->coffee, 1]], [['method' => 'points', 'amount' => 5000], ['method' => 'cash', 'amount' => 7000]], ['customer_id' => $customer->id]))
            ->assertStatus(422)->assertJsonPath('message', "{$customer->name} has 22 points.");
    }

    public function test_permissions(): void
    {
        $this->actingAsUserWith(['sale-list']);
        $this->openShift();
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]]))->assertStatus(403);
        $this->getJson('/api/sales')->assertOk();

        $this->actingAsUserWith(['customer-list']);
        $this->getJson('/api/sales')->assertStatus(403);
    }

    public function test_a_real_token_completes_a_sale(): void
    {
        $user = $this->actingAsUserWith(['register-use']);
        $this->openShift();
        $token = $user->createToken('test')->plainTextToken;
        app('auth')->forgetGuards();

        $this->withToken($token)->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 10000]]))
            ->assertCreated()->assertJsonPath('data.user.id', $user->id);
    }

    public function test_sales_list_filters_and_lookup(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]]))->assertCreated();
        $this->postJson('/api/sales', $this->ticket([[$this->coffee, 1]], [['method' => 'cash', 'amount' => 8571]],
            ['statutory' => ['type' => 'pwd', 'id_no' => 'PWD-1', 'name' => 'Ana']]))->assertCreated();

        $this->getJson('/api/sales?statutory=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/sales?search=00000001')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/sales/lookup?number=main01-00000002')->assertOk()->assertJsonPath('data.statutory_type', 'pwd');
        $this->getJson('/api/sales/lookup?number=NOPE')->assertNotFound();
    }

    public function test_ewallet_payments_name_the_wallet_and_need_a_reference(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'ewallet', 'amount' => 8900]]))
            ->assertStatus(422)->assertJsonValidationErrors(['payments.0.reference', 'payments.0.provider']);
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'ewallet', 'provider' => 'gcash', 'amount' => 8900, 'reference' => '1009 234 5678']]))
            ->assertCreated()->assertJsonPath('data.payments.0.provider', 'gcash');
    }
}
