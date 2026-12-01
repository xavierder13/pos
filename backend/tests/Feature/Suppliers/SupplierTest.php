<?php

namespace Tests\Feature\Suppliers;

use App\Models\Supplier;
use Tests\Feature\ApiTestCase;

class SupplierTest extends ApiTestCase
{
    public function test_list_is_paginated_and_searchable(): void
    {
        $this->actingAsAdmin();
        Supplier::factory()->create(['name' => 'Findme Trading']);
        Supplier::factory()->count(3)->create();

        $this->getJson('/api/suppliers?search=Findme')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_create_show_update_delete(): void
    {
        $this->actingAsAdmin();

        $id = $this->postJson('/api/suppliers', ['name' => 'Dairy Co', 'payment_terms' => 30, 'email' => 'orders@dairy.test'])
            ->assertCreated()->assertJsonPath('data.code', fn ($c) => str_starts_with($c, 'SUP-'))->json('data.id');
        $this->getJson("/api/suppliers/{$id}")->assertOk()->assertJsonPath('data.payment_terms', 30);
        $this->putJson("/api/suppliers/{$id}", ['name' => 'Dairy Corp', 'active' => false])->assertOk()->assertJsonPath('data.active', false);
        $this->deleteJson("/api/suppliers/{$id}")->assertOk();
        $this->assertDatabaseMissing('suppliers', ['id' => $id]);
    }

    public function test_validation_and_permissions(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/suppliers', ['email' => 'bad'])->assertStatus(422)->assertJsonValidationErrors(['name', 'email']);

        $this->actingAsUserWith(['supplier-list']);
        $this->getJson('/api/suppliers')->assertOk();
        $this->postJson('/api/suppliers', ['name' => 'Nope'])->assertStatus(403);
    }

    public function test_changes_are_audited(): void
    {
        $this->actingAsAdmin();
        $id = $this->postJson('/api/suppliers', ['name' => 'Audited'])->json('data.id');

        $this->getJson("/api/audit-trail?record=Supplier&record_id={$id}")->assertOk()->assertJsonPath('meta.total', fn ($n) => $n >= 1);
    }
}
