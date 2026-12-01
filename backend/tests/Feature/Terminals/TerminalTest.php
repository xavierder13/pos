<?php

namespace Tests\Feature\Terminals;

use App\Models\Location;
use App\Models\Terminal;
use Tests\Feature\ApiTestCase;

class TerminalTest extends ApiTestCase
{
    public function test_list_is_paginated_and_searchable(): void
    {
        $this->actingAsAdmin();
        Terminal::factory()->create(['name' => 'Findme Till']);
        Terminal::factory()->count(3)->create();

        $this->getJson('/api/terminals?search=Findme')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonStructure(['data' => [['location' => ['id', 'code', 'name']]]]);
    }

    public function test_create_show_update_delete_and_counters_are_read_only(): void
    {
        $this->actingAsAdmin();
        $store = Location::factory()->create(['type' => 'store']);

        $id = $this->postJson('/api/terminals', ['code' => 't9', 'name' => 'Till 9', 'location_id' => $store->id, 'machine_id' => 'MIN1', 'last_invoice_no' => 500])
            ->assertCreated()->assertJsonPath('data.code', 'T9')->assertJsonPath('data.last_invoice_no', 0)->json('data.id');
        $this->getJson("/api/terminals/{$id}")->assertOk()->assertJsonPath('data.machine_id', 'MIN1');
        $this->putJson("/api/terminals/{$id}", ['code' => 'T9', 'name' => 'Till Nine', 'location_id' => $store->id, 'active' => false])
            ->assertOk()->assertJsonPath('data.active', false);
        $this->deleteJson("/api/terminals/{$id}")->assertOk();
        $this->assertDatabaseMissing('terminals', ['id' => $id]);
    }

    public function test_validation_and_permissions(): void
    {
        $this->actingAsAdmin();
        $warehouse = Location::factory()->create(['type' => 'warehouse']);
        $this->postJson('/api/terminals', [])->assertStatus(422)->assertJsonValidationErrors(['code', 'name', 'location_id']);
        $this->postJson('/api/terminals', ['code' => 'W', 'name' => 'W', 'location_id' => $warehouse->id])
            ->assertStatus(422)->assertJsonValidationErrors('location_id');

        $this->actingAsUserWith(['terminal-list']);
        $this->getJson('/api/terminals')->assertOk();
        $this->postJson('/api/terminals', ['name' => 'Nope'])->assertStatus(403);
    }

    public function test_changes_are_audited(): void
    {
        $this->actingAsAdmin();
        $store = Location::factory()->create(['type' => 'store']);
        $id = $this->postJson('/api/terminals', ['code' => 'AUD', 'name' => 'Audited', 'location_id' => $store->id])->json('data.id');

        $this->getJson("/api/audit-trail?record=Terminal&record_id={$id}")->assertOk()->assertJsonPath('meta.total', 1);
    }
}
