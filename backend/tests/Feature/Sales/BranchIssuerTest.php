<?php

namespace Tests\Feature\Sales;

use App\Models\StoreSetting;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;

/** Per-branch BIR details: an invoice / reading carries its branch's code and address, frozen as issued. */
class BranchIssuerTest extends ApiTestCase
{
    use SalesTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStore();
        StoreSetting::current()->update(['business_name' => 'Dela Cruz Trading Corp.', 'trade_name' => 'DC Mart', 'tin' => '123-456-789',
            'branch_code' => '00000', 'address' => 'Head office, Makati']);
    }

    public function test_the_invoice_return_and_reading_carry_the_tills_branch_and_keep_it(): void
    {
        $this->store->update(['bir_branch_code' => '00002', 'address' => 'Ayala Ave, Cebu City']);
        $this->actingAsUserWith(['shift-use', 'register-use', 'sale-return', 'sale-list']);
        $shift = $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 0])->assertCreated()
            ->assertJsonPath('data.report.issuer.branch_code', '00002')->json('data.id');

        $sale = $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 10000]]))->assertCreated()
            ->assertJsonPath('data.issuer', ['business_name' => 'Dela Cruz Trading Corp.', 'trade_name' => 'DC Mart', 'address' => 'Ayala Ave, Cebu City',
                'tin' => '123-456-789', 'branch_code' => '00002'])->json('data');

        // a later change to the branch doesn't rewrite what was printed
        $this->store->update(['bir_branch_code' => '00003', 'address' => 'Mandaue']);
        $this->getJson("/api/sales/{$sale['id']}")->assertOk()->assertJsonPath('data.issuer.branch_code', '00002');

        $this->postJson("/api/sales/{$sale['id']}/returns", ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id, 'reason' => 'x',
            'refund_method' => 'cash', 'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('data.issuer.branch_code', '00003')->assertJsonPath('data.issuer.address', 'Mandaue');

        $this->postJson("/api/shifts/{$shift}/close", ['counted_cash' => 0])->assertOk()->assertJsonPath('data.report.issuer.branch_code', '00003');
        $this->store->update(['bir_branch_code' => null, 'address' => null]);
        $this->getJson("/api/shifts/{$shift}")->assertOk()->assertJsonPath('data.report.issuer.address', 'Mandaue');
    }

    public function test_a_location_without_its_own_details_uses_the_store_wide_ones(): void
    {
        $this->store->update(['address' => null]);
        $this->actingAsUserWith(['shift-use', 'register-use']);
        $this->postJson('/api/shifts', ['terminal_id' => $this->till->id, 'opening_float' => 0])->assertCreated();
        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 10000]]))->assertCreated()
            ->assertJsonPath('data.issuer.branch_code', '00000')->assertJsonPath('data.issuer.address', 'Head office, Makati');
    }

    public function test_the_branch_code_is_three_to_five_digits(): void
    {
        $this->actingAsUserWith(['location-edit']);
        $body = ['code' => 'MAIN', 'name' => 'Main Store', 'type' => 'store', 'active' => true];
        $this->putJson("/api/locations/{$this->store->id}", $body + ['bir_branch_code' => '12A'])->assertStatus(422)->assertJsonValidationErrors('bir_branch_code');
        $this->putJson("/api/locations/{$this->store->id}", $body + ['bir_branch_code' => '000001'])->assertStatus(422);
        $this->putJson("/api/locations/{$this->store->id}", $body + ['bir_branch_code' => '00004'])->assertOk()->assertJsonPath('data.bir_branch_code', '00004');
    }
}
