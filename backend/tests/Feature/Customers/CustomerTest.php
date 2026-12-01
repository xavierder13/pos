<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use Tests\Feature\ApiTestCase;

class CustomerTest extends ApiTestCase
{
    public function test_list_is_paginated_and_searchable_by_name_or_phone(): void
    {
        $this->actingAsAdmin();
        Customer::factory()->create(['name' => 'Findme Santos', 'phone' => '09171234567']);
        Customer::factory()->count(3)->create();

        $this->getJson('/api/customers?search=Findme')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/customers?search=0917123')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_create_gets_a_code_and_points_are_not_a_field(): void
    {
        $this->actingAsAdmin();

        $id = $this->postJson('/api/customers', ['name' => 'Lola Nena', 'sc_pwd_type' => 'senior', 'sc_pwd_id' => 'SC-123', 'points' => 500])
            ->assertCreated()->assertJsonPath('data.code', fn ($c) => str_starts_with($c, 'CUS-'))->assertJsonPath('data.points', 0)->json('data.id');
        $this->getJson("/api/customers/{$id}")->assertOk()->assertJsonPath('data.sc_pwd_id', 'SC-123');
        $this->putJson("/api/customers/{$id}", ['name' => 'Nena Cruz', 'active' => false])
            ->assertOk()->assertJsonPath('data.active', false)->assertJsonPath('data.code', fn ($c) => str_starts_with($c, 'CUS-'));
        $this->deleteJson("/api/customers/{$id}")->assertOk();
        $this->assertDatabaseMissing('customers', ['id' => $id]);
    }

    public function test_validation_and_permissions(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/customers', ['sc_pwd_type' => 'senior'])->assertStatus(422)->assertJsonValidationErrors(['name', 'sc_pwd_id']);

        // the register may look customers up
        $this->actingAsUserWith(['register-use']);
        $this->getJson('/api/customers')->assertOk();
        $this->postJson('/api/customers', ['name' => 'Nope'])->assertStatus(403);
    }

    public function test_changes_are_audited(): void
    {
        $this->actingAsAdmin();
        $id = $this->postJson('/api/customers', ['name' => 'Audited'])->json('data.id');

        $this->getJson("/api/audit-trail?record=Customer&record_id={$id}")->assertOk()->assertJsonPath('meta.total', fn ($n) => $n >= 1);
    }
}
