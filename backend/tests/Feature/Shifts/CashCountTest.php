<?php

namespace Tests\Feature\Shifts;

use App\Models\Shift;
use App\Models\StoreSetting;
use Tests\Feature\ApiTestCase;
use Tests\Feature\Sales\SalesTestSetup;

/** G1: the drawer counted by bill and coin at close, and blind close (the cashier counts before seeing the expected). */
class CashCountTest extends ApiTestCase
{
    use SalesTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
    }

    private function openWithSale(): int
    {
        $this->actingAsUserWith(['shift-use', 'register-use']);
        $id = $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 100000])->assertCreated()->json('data.id');
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 10000]]))->assertCreated();   // ₱89 cash

        return $id;
    }

    public function test_the_count_by_bill_and_coin_is_the_counted_cash_and_kept_on_the_z(): void
    {
        $id = $this->openWithSale();
        // ₱1,089 expected: 1 × ₱1000 + 1 × ₱50 + 1 × ₱20 + 1 × ₱10 + 8 × ₱1 + 2 × 25¢ = ₱1,088.50 → short ₱0.50
        $count = [['value' => 25, 'pieces' => 2], ['value' => 100000, 'pieces' => 1], ['value' => 5000, 'pieces' => 1], ['value' => 2000, 'pieces' => 1], ['value' => 1000, 'pieces' => 1], ['value' => 100, 'pieces' => 8], ['value' => 50000, 'pieces' => 0]];
        $this->postJson("/api/shifts/{$id}/close", ['cash_count' => $count])->assertOk()
            ->assertJsonPath('data.counted_cash', 108850)->assertJsonPath('data.cash_difference', -50)
            ->assertJsonPath('data.cash_count', [['value' => 100000, 'pieces' => 1], ['value' => 5000, 'pieces' => 1], ['value' => 2000, 'pieces' => 1], ['value' => 1000, 'pieces' => 1], ['value' => 100, 'pieces' => 8], ['value' => 25, 'pieces' => 2]])
            ->assertJsonPath('data.report.kind', 'Z')->assertJsonPath('data.report.cash_count.5', ['value' => 25, 'pieces' => 2]);
        $this->assertSame(108850, Shift::find($id)->summary['counted_cash']);
    }

    public function test_a_count_that_disagrees_with_the_total_or_an_unknown_bill_is_refused(): void
    {
        $id = $this->openWithSale();
        $this->postJson("/api/shifts/{$id}/close", ['counted_cash' => 108900, 'cash_count' => [['value' => 100000, 'pieces' => 1]]])
            ->assertStatus(422)->assertJsonPath('message', 'The counted cash doesn\'t match the count by bill and coin.');
        $this->postJson("/api/shifts/{$id}/close", ['cash_count' => [['value' => 30000, 'pieces' => 1]]])->assertStatus(422)->assertJsonValidationErrors('cash_count.0.value');
        $this->postJson("/api/shifts/{$id}/close", ['cash_count' => [['value' => 100000, 'pieces' => -1]]])->assertStatus(422)->assertJsonValidationErrors('cash_count.0.pieces');
        $this->postJson("/api/shifts/{$id}/close", ['cash_count' => [['value' => 100, 'pieces' => 1], ['value' => 100, 'pieces' => 2]]])
            ->assertStatus(422)->assertJsonValidationErrors('cash_count.1.value');
        $this->postJson("/api/shifts/{$id}/close", [])->assertStatus(422)->assertJsonValidationErrors('counted_cash');
        $this->assertTrue(Shift::find($id)->isOpen());

        // the total alone still works, and agrees with a count
        $this->postJson("/api/shifts/{$id}/close", ['counted_cash' => 108900, 'cash_count' => [['value' => 100000, 'pieces' => 1], ['value' => 5000, 'pieces' => 1], ['value' => 2000, 'pieces' => 1], ['value' => 1000, 'pieces' => 1], ['value' => 500, 'pieces' => 1], ['value' => 100, 'pieces' => 4]]])
            ->assertOk()->assertJsonPath('data.cash_difference', 0);
    }

    public function test_blind_close_hides_the_expected_cash_from_the_cashier_until_the_count_is_in(): void
    {
        StoreSetting::current()->update(['blind_close' => true]);
        $id = $this->openWithSale();

        $res = $this->getJson("/api/shifts/current?terminal_id={$this->till->id}")->assertOk()
            ->assertJsonPath('data.report.blind', true)->assertJsonPath('data.report.cash.expected', null)
            ->assertJsonPath('data.report.cash.cash_sales', null)->assertJsonPath('data.report.cash.opening_float', 100000);
        $this->assertArrayNotHasKey('cash', $res->json('data.report.payments'));
        $this->postJson("/api/shifts/{$id}/cash", ['type' => 'pay_in', 'amount' => 1000, 'reason' => 'Coins'])->assertOk()
            ->assertJsonPath('data.report.cash.expected', null);

        // a manager sees it
        $this->actingAsUserWith(['shift-list']);
        $this->getJson("/api/shifts/{$id}")->assertOk()->assertJsonPath('data.report.cash.expected', 109900)->assertJsonMissingPath('data.report.blind');

        // after the count the Z shows over / short to the cashier too
        $this->actingAsUserWith(['shift-use']);
        $this->postJson("/api/shifts/{$id}/close", ['counted_cash' => 110000])->assertOk()
            ->assertJsonPath('data.cash_difference', 100)->assertJsonPath('data.report.cash.expected', 109900);
    }

    public function test_blind_close_is_a_store_setting(): void
    {
        $this->actingAsUserWith(['store-setting-edit']);
        $settings = $this->getJson('/api/store-settings')->assertOk()->assertJsonPath('data.blind_close', false)->json('data');
        $this->putJson('/api/store-settings', ['blind_close' => true] + $settings)->assertOk()->assertJsonPath('data.blind_close', true);
    }
}
