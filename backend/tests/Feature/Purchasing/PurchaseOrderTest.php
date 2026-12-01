<?php

namespace Tests\Feature\Purchasing;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\Supplier;
use Tests\Feature\ApiTestCase;

class PurchaseOrderTest extends ApiTestCase
{
    public function test_draft_send_receive_in_parts(): void
    {
        $this->actingAsAdmin();
        $wh = Location::factory()->create(['type' => 'warehouse']);
        $supplier = Supplier::factory()->create();
        $milk = Product::factory()->create(['cost' => 9000]);
        $rice = Product::factory()->create(['unit' => 'kg']);

        $po = $this->postJson('/api/purchase-orders', ['supplier_id' => $supplier->id, 'location_id' => $wh->id, 'lines' => [
            ['product_id' => $milk->id, 'quantity' => 24, 'unit_cost' => 9250], ['product_id' => $rice->id, 'quantity' => 12.5, 'unit_cost' => 6000],
        ]])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.total', 24 * 9250 + 75000)->json('data');
        $this->assertStringStartsWith('PO-', $po['number']);

        $this->postJson("/api/purchase-orders/{$po['id']}/receive", ['lines' => [['line_id' => $po['lines'][0]['id'], 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonPath('message', 'Send the order before receiving it.');
        $this->postJson("/api/purchase-orders/{$po['id']}/order")->assertOk()->assertJsonPath('data.status', 'ordered');
        $this->putJson("/api/purchase-orders/{$po['id']}", ['supplier_id' => $supplier->id, 'location_id' => $wh->id, 'lines' => [['product_id' => $milk->id, 'quantity' => 1, 'unit_cost' => 1]]])
            ->assertStatus(422);

        $this->postJson("/api/purchase-orders/{$po['id']}/receive", ['reference' => 'DR-1', 'lines' => [['line_id' => $po['lines'][0]['id'], 'quantity' => 20, 'unit_cost' => 9300]]])
            ->assertCreated()->assertJsonPath('data.purchase_order_id', $po['id'])->assertJsonPath('data.supplier', $supplier->name);
        $this->getJson("/api/purchase-orders/{$po['id']}")->assertJsonPath('data.status', 'partial')->assertJsonCount(1, 'data.receipts');
        $this->assertSame(9300, $milk->fresh()->cost);

        $this->postJson("/api/purchase-orders/{$po['id']}/receive", ['lines' => [['line_id' => $po['lines'][0]['id'], 'quantity' => 5]]])
            ->assertStatus(422);
        $this->postJson("/api/purchase-orders/{$po['id']}/cancel")->assertStatus(422);
        $this->postJson("/api/purchase-orders/{$po['id']}/receive", ['lines' => [
            ['line_id' => $po['lines'][0]['id'], 'quantity' => 4], ['line_id' => $po['lines'][1]['id'], 'quantity' => 12.5],
        ]])->assertCreated();
        $this->getJson("/api/purchase-orders/{$po['id']}")->assertJsonPath('data.status', 'received');
        $this->assertSame(24.0, (float) StockLevel::where('product_id', $milk->id)->where('location_id', $wh->id)->value('quantity'));
        $this->getJson("/api/inventory/documents?supplier_id={$supplier->id}")->assertJsonPath('meta.total', 2);
    }

    public function test_drafts_are_editable_deletable_and_permissions_apply(): void
    {
        $this->actingAsAdmin();
        $loc = Location::factory()->create();
        $supplier = Supplier::factory()->create();
        $p = Product::factory()->create();
        $body = ['supplier_id' => $supplier->id, 'location_id' => $loc->id, 'lines' => [['product_id' => $p->id, 'quantity' => 2, 'unit_cost' => 500]]];
        $id = $this->postJson('/api/purchase-orders', $body)->json('data.id');
        $this->putJson("/api/purchase-orders/{$id}", ['lines' => [['product_id' => $p->id, 'quantity' => 3, 'unit_cost' => 500]]] + $body)->assertOk()->assertJsonPath('data.total', 1500);
        $this->postJson('/api/purchase-orders', ['lines' => []] + $body)->assertStatus(422)->assertJsonValidationErrors('lines');

        $this->actingAsUserWith(['purchase-order-list']);
        $this->getJson('/api/purchase-orders')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson('/api/purchase-orders', $body)->assertStatus(403);
        $this->postJson("/api/purchase-orders/{$id}/order")->assertStatus(403);

        $this->actingAsAdmin();
        $this->deleteJson("/api/purchase-orders/{$id}")->assertOk();
    }
}
