<?php

namespace Tests\Feature\Sales;

use App\Models\Terminal;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;

class HeldSaleTest extends ApiTestCase
{
    use SalesTestSetup;

    public function test_held_tickets_are_shared_by_the_store_and_cleared_on_completion(): void
    {
        $this->setUpStore();
        $this->actingAsUserWith(['register-use']);
        $this->openShift();
        $till2 = Terminal::factory()->create(['location_id' => $this->store->id]);
        $id = (string) Str::ulid();

        $this->postJson('/api/register/held', ['id' => $id, 'terminal_id' => $this->till->id, 'label' => 'Table 4',
            'payload' => ['lines' => [['id' => $this->soap->id, 'qty' => 1]]], 'total' => 8900])->assertCreated();
        $this->getJson("/api/register/held?terminal_id={$till2->id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'Table 4');

        $this->postJson('/api/sales', $this->ticket([[$this->soap, 1]], [['method' => 'cash', 'amount' => 8900]], ['held_sale_id' => $id]))->assertCreated();
        $this->getJson("/api/register/held?terminal_id={$this->till->id}")->assertOk()->assertJsonCount(0, 'data');

        $other = (string) Str::ulid();
        $this->postJson('/api/register/held', ['id' => $other, 'terminal_id' => $this->till->id, 'payload' => ['lines' => [['id' => 1]]], 'total' => 1])->assertCreated();
        $this->deleteJson("/api/register/held/{$other}")->assertOk();

        $this->actingAsUserWith(['sale-list']);
        $this->getJson("/api/register/held?terminal_id={$this->till->id}")->assertStatus(403);
    }
}
