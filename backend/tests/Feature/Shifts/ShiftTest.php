<?php

namespace Tests\Feature\Shifts;

use App\Models\Shift;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;
use Tests\Feature\Sales\SalesTestSetup;

class ShiftTest extends ApiTestCase
{
    use SalesTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
    }

    public function test_open_sell_pay_out_and_close_with_a_frozen_z_reading(): void
    {
        $this->actingAsUserWith(['shift-use', 'register-use', 'sale-return']);

        $id = $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 200000])
            ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.report.kind', 'X')->json('data.id');
        $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 0])
            ->assertStatus(422)->assertJsonPath('message', 'Till 1 already has an open shift.');

        // cash sale ₱89 (tendered ₱100), card sale ₱120, return ₱89 cash
        $sale = $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 10000]]))->json('data');
        $this->postJson('/api/sales', $this->ticket([[$this->coffee, 1]], [['method' => 'card', 'amount' => 12000]]))->assertCreated();
        $this->postJson("/api/sales/{$sale['id']}/returns", ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'x',
            'refund_method' => 'cash', 'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1]]])->assertCreated();

        $this->postJson("/api/shifts/{$id}/cash", ['type' => 'pay_out', 'amount' => 5000, 'reason' => 'Ice'])->assertOk()
            ->assertJsonPath('data.report.cash.expected', 200000 + 8900 - 8900 - 5000);
        $this->postJson("/api/shifts/{$id}/cash", ['type' => 'pay_out', 'amount' => 999999, 'reason' => 'Too much'])->assertStatus(422);
        $this->postJson("/api/shifts/{$id}/cash", ['type' => 'no_sale', 'reason' => 'Change for a customer'])->assertOk()
            ->assertJsonPath('data.report.cash.no_sale_count', 1)->assertJsonPath('data.report.cash.expected', 200000 - 5000);
        $this->postJson("/api/shifts/{$id}/cash", ['type' => 'no_sale'])->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->getJson("/api/shifts/current?terminal_id={$this->till->id}")->assertOk()
            ->assertJsonPath('data.report.sales_count', 2)->assertJsonPath('data.report.returns_total', 8900)
            ->assertJsonPath('data.report.net_sales', 12000)->assertJsonPath('data.report.payments.card.amount', 12000);

        $this->postJson("/api/shifts/{$id}/close", ['counted_cash' => 194000])
            ->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.z_number', 1)
            ->assertJsonPath('data.expected_cash', 195000)->assertJsonPath('data.cash_difference', -1000)
            ->assertJsonPath('data.report.kind', 'Z')->assertJsonPath('data.report.grand_total_ending', 20900)
            ->assertJsonPath('data.report.grand_total_beginning', 0)->assertJsonPath('data.report.first_invoice', 'MAIN01-00000001');

        $this->postJson("/api/shifts/{$id}/close", ['counted_cash' => 0])->assertStatus(422);
        $this->postJson("/api/shifts/{$id}/cash", ['type' => 'pay_in', 'amount' => 100, 'reason' => 'x'])->assertStatus(422);
        $this->getJson("/api/shifts/current?terminal_id={$this->till->id}")->assertOk()->assertJsonPath('data', null);
        $this->assertSame(2, $this->till->fresh()->next_z_no);
    }

    public function test_list_and_permissions(): void
    {
        $this->actingAsUserWith(['register-use']);
        $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 0])->assertStatus(403);

        $this->openShift();
        $this->actingAsUserWith(['shift-list']);
        $this->getJson('/api/shifts?status=open')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/shifts/'.Shift::first()->id)->assertOk()->assertJsonPath('data.report.kind', 'X');
        $this->postJson('/api/shifts/'.Shift::first()->id.'/close', ['counted_cash' => 0])->assertStatus(403);
    }
}
