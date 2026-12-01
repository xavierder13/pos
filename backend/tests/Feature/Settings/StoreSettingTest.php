<?php

namespace Tests\Feature\Settings;

use Tests\Feature\ApiTestCase;

class StoreSettingTest extends ApiTestCase
{
    private function body(array $over = []): array
    {
        return $over + ['business_name' => 'Suki Corner Inc.', 'trade_name' => 'Suki Corner', 'tin' => '123-456-789', 'branch_code' => '000',
            'vat_registered' => true, 'vat_rate_bp' => 1200, 'sc_pwd_discount_bp' => 2000, 'max_discount_bp' => 1500,
            'loyalty_enabled' => true, 'points_earn_per' => 10000, 'point_value' => 100, 'receipt_footer' => 'Salamat po!'];
    }

    public function test_everyone_reads_only_the_permission_edits_and_it_is_audited(): void
    {
        $this->actingAsUserWith([]);
        $this->getJson('/api/store-settings')->assertOk()->assertJsonPath('data.vat_rate_bp', 1200);
        $this->putJson('/api/store-settings', $this->body())->assertStatus(403);

        $this->actingAsUserWith(['store-setting-edit']);
        $this->putJson('/api/store-settings', $this->body())->assertOk()->assertJsonPath('data.trade_name', 'Suki Corner');
        $this->putJson('/api/store-settings', $this->body(['vat_rate_bp' => 'x', 'business_name' => '']))->assertStatus(422)
            ->assertJsonValidationErrors(['vat_rate_bp', 'business_name']);
        $this->getJson('/api/register/catalog')->assertStatus(403);

        $this->actingAsAdmin();
        $this->getJson('/api/audit-trail?record=Store Settings')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/register/catalog')->assertOk()->assertJsonPath('settings.receipt_footer', 'Salamat po!');
    }
}
