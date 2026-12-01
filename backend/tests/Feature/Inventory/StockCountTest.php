<?php

namespace Tests\Feature\Inventory;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Tests\Feature\ApiTestCase;

class StockCountTest extends ApiTestCase
{
    public function test_count_posts_variances_against_on_hand_at_posting(): void
    {
        $this->actingAsAdmin();
        $store = Location::factory()->create();
        $soap = Product::factory()->create();
        $milk = Product::factory()->create();
        $tea = Product::factory()->create();
        Product::factory()->create(['track_stock' => false]);
        $inv = app(InventoryService::class);
        $inv->opening(['location_id' => $store->id, 'lines' => [['product_id' => $soap->id, 'quantity' => 10], ['product_id' => $milk->id, 'quantity' => 5]]], User::factory()->create()->id);

        $count = $this->postJson('/api/inventory/counts', ['location_id' => $store->id])->assertCreated()
            ->assertJsonPath('data.lines_count', 3)->json('data');
        $line = fn ($p) => collect($count['lines'])->firstWhere('product.id', $p->id);
        $this->assertSame(10, $line($soap)['expected_quantity']);

        // a sale happens while counting: on hand 10 → 9
        $inv->postSystem('sale', $store->id, User::first()->id, [$soap->id => '-1']);

        $this->putJson("/api/inventory/counts/{$count['id']}", ['lines' => [
            ['line_id' => $line($soap)['id'], 'counted_quantity' => 8], ['line_id' => $line($milk)['id'], 'counted_quantity' => 5],
        ]])->assertOk()->assertJsonPath('data.counted_count', 2);

        $this->postJson("/api/inventory/counts/{$count['id']}/post")->assertOk()->assertJsonPath('data.status', 'posted');
        $this->assertSame(8.0, (float) StockLevel::where('product_id', $soap->id)->value('quantity'));
        $this->assertSame(5.0, (float) StockLevel::where('product_id', $milk->id)->value('quantity'));
        $this->assertNull(StockLevel::where('product_id', $tea->id)->value('quantity'));   // not counted, untouched
        $this->getJson("/api/inventory/counts/{$count['id']}")->assertJsonPath('data.lines', fn ($lines) => collect($lines)->firstWhere('product.id', $soap->id)['variance'] === -1);

        $this->postJson("/api/inventory/counts/{$count['id']}/post")->assertStatus(422);
    }

    public function test_permissions_and_empty_post(): void
    {
        $this->actingAsAdmin();
        $store = Location::factory()->create();
        Product::factory()->create();
        $id = $this->postJson('/api/inventory/counts', ['location_id' => $store->id])->json('data.id');
        $this->postJson("/api/inventory/counts/{$id}/post")->assertStatus(422)->assertJsonPath('message', 'Nothing is counted yet.');

        $this->actingAsUserWith(['inventory-list']);
        $this->getJson('/api/inventory/counts')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson('/api/inventory/counts', ['location_id' => $store->id])->assertStatus(403);
    }
}
