<?php

namespace Tests\Feature\Sales;

use App\Models\Sale;
use App\Models\StoreSetting;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;

class VoidAndReturnTest extends ApiTestCase
{
    use SalesTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
    }

    private function sell(array $items, int $cash, array $extra = []): array
    {
        return $this->postJson('/api/sales', $this->ticket($items, [['method' => 'cash', 'amount' => $cash]], $extra))->assertCreated()->json('data');
    }

    public function test_void_puts_stock_back_keeps_the_number_and_needs_the_permission(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        $sale = $this->sell([[$this->milk, 3]], 34500);

        $this->actingAsUserWith(['register-use', 'sale-list']);
        $this->postJson("/api/sales/{$sale['id']}/void", ['reason' => 'Wrong item'])->assertStatus(403);

        $this->actingAsUserWith(['sale-void']);
        $this->postJson("/api/sales/{$sale['id']}/void", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/sales/{$sale['id']}/void", ['reason' => 'Wrong item'])
            ->assertOk()->assertJsonPath('data.status', 'voided')->assertJsonPath('data.number', 'MAIN01-00000001')->assertJsonPath('data.total', 34500);
        $this->assertSame(20.0, $this->onHand($this->milk));
        $this->postJson("/api/sales/{$sale['id']}/void", ['reason' => 'again'])->assertStatus(422);
        $this->actingAsAdmin();
        $this->getJson('/api/audit-trail?search=Voided')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_a_sale_of_a_closed_shift_cannot_be_voided(): void
    {
        $this->actingAsAdmin();
        $shift = $this->openShift();
        $sale = $this->sell([[$this->milk, 1]], 11500);
        $shift->update(['status' => 'closed']);

        $this->postJson("/api/sales/{$sale['id']}/void", ['reason' => 'late'])->assertStatus(422);
    }

    public function test_partial_returns_refund_their_share_and_never_more_than_paid(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        // 3 × milk at 10 % off: 34500 − 3450 = 31050, i.e. 10350 each
        $sale = $this->sell([[$this->milk, 3], [$this->soap, 1]], 50000, ['discount_pct' => 10]);
        $milkLine = collect($sale['lines'])->firstWhere('product_id', $this->milk->id);

        $return = fn ($qty, $restock = true) => $this->postJson("/api/sales/{$sale['id']}/returns", [
            'id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'Spoiled', 'refund_method' => 'cash',
            'lines' => [['sale_line_id' => $milkLine['id'], 'quantity' => $qty, 'restock' => $restock]],
        ]);

        $first = $return(1)->assertCreated()->assertJsonPath('data.type', 'return')->assertJsonPath('data.number', 'MAIN01-R00000001')
            ->assertJsonPath('data.total', 10350)->assertJsonPath('data.original.id', $sale['id'])->json('data');
        $this->assertSame(18.0, $this->onHand($this->milk));
        $return(1, false)->assertCreated()->assertJsonPath('data.total', 10350);
        $this->assertSame(18.0, $this->onHand($this->milk));   // not restocked
        $return(2)->assertStatus(422)->assertJsonPath('message', 'Only 1 of Milk can be returned.');
        $last = $return(1)->assertCreated()->json('data');

        $this->assertSame($milkLine['net_total'], $first['total'] + 10350 + $last['total']);
        $this->assertSame(3.0, (float) Sale::find($sale['id'])->lines()->where('product_id', $this->milk->id)->value('returned_quantity'));
        // a sale with returns can't be voided
        $this->postJson("/api/sales/{$sale['id']}/void", ['reason' => 'x'])->assertStatus(422);
    }

    public function test_return_of_a_senior_sale_keeps_it_vat_exempt_and_takes_points_back(): void
    {
        $this->actingAsAdmin();
        $this->openShift();
        StoreSetting::current()->update(['loyalty_enabled' => true, 'points_earn_per' => 1000]);
        $customer = $this->customer();
        $sale = $this->sell([[$this->milk, 2]], 20000, ['customer_id' => $customer->id, 'statutory' => ['type' => 'senior', 'id_no' => 'X1', 'name' => 'Lola']]);
        $this->assertSame($sale['points_earned'], $customer->fresh()->points);

        $res = $this->postJson("/api/sales/{$sale['id']}/returns", ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'Changed mind',
            'refund_method' => 'cash', 'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 2]]])
            ->assertCreated()->assertJsonPath('data.total', $sale['total'])->assertJsonPath('data.exempt_sales', $sale['total'])
            ->assertJsonPath('data.vat_amount', 0);
        $this->assertSame(0, $customer->fresh()->points);
        $this->assertSame($sale['points_earned'], $res->json('data.points_redeemed'));
    }

    public function test_returns_need_the_permission_and_an_open_shift(): void
    {
        $this->actingAsAdmin();
        $shift = $this->openShift();
        $sale = $this->sell([[$this->milk, 1]], 11500);
        $body = ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'x', 'refund_method' => 'cash',
            'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1]]];

        $this->actingAsUserWith(['register-use']);
        $this->postJson("/api/sales/{$sale['id']}/returns", $body)->assertStatus(403);

        $this->actingAsUserWith(['sale-return']);
        $shift->update(['status' => 'closed']);
        $this->postJson("/api/sales/{$sale['id']}/returns", $body)->assertStatus(422);
    }
}
