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

        $this->getJson('/api/terminals?search=Findme')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_create_show_update_delete(): void
    {
        $this->actingAsAdmin();
        $store = Location::factory()->create();

        $id = $this->postJson('/api/terminals', ['code' => 'main01', 'name' => 'Till 1', 'location_id' => $store->id, 'machine_id' => 'MIN-1'])
            ->assertCreated()->assertJsonPath('data.code', 'MAIN01')->assertJsonPath('data.next_invoice_no', 1)->json('data.id');
        $this->getJson("/api/terminals/{$id}")->assertOk()->assertJsonPath('data.machine_id', 'MIN-1')->assertJsonPath('data.location.id', $store->id);
        $this->putJson("/api/terminals/{$id}", ['code' => 'MAIN01', 'name' => 'Front Till', 'location_id' => $store->id, 'active' => false])
            ->assertOk()->assertJsonPath('data.active', false);
        $this->deleteJson("/api/terminals/{$id}")->assertOk();
        $this->assertDatabaseMissing('terminals', ['id' => $id]);
    }

    public function test_a_terminal_must_be_at_a_store_and_sequences_are_not_fields(): void
    {
        $this->actingAsAdmin();
        $warehouse = Location::factory()->create(['type' => 'warehouse']);
        $this->postJson('/api/terminals', ['code' => 'W1', 'name' => 'Nope', 'location_id' => $warehouse->id])
            ->assertStatus(422)->assertJsonValidationErrors('location_id');

        $t = Terminal::factory()->create();
        $this->putJson("/api/terminals/{$t->id}", ['code' => $t->code, 'name' => $t->name, 'location_id' => $t->location_id, 'next_invoice_no' => 99, 'grand_total' => 5])->assertOk();
        $this->assertSame(1, $t->fresh()->next_invoice_no);
        $this->assertSame(0, $t->fresh()->grand_total);
    }

    public function test_validation_and_permissions(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/terminals', [])->assertStatus(422)->assertJsonValidationErrors(['code', 'name', 'location_id']);

        $this->actingAsUserWith(['terminal-list']);
        $this->getJson('/api/terminals')->assertOk();
        $this->postJson('/api/terminals', ['name' => 'Nope'])->assertStatus(403);
    }

    public function test_changes_are_audited(): void
    {
        $this->actingAsAdmin();
        $store = Location::factory()->create();
        $id = $this->postJson('/api/terminals', ['code' => 'A1', 'name' => 'Audited', 'location_id' => $store->id])->json('data.id');

        $this->getJson("/api/audit-trail?record=Terminal&record_id={$id}")->assertOk()->assertJsonPath('meta.total', 1);
    }
}
