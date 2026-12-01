<?php

namespace Tests\Feature\Register;

use App\Models\Product;
use Tests\Feature\ApiTestCase;

class LargeCatalogTest extends ApiTestCase
{
    public function test_a_large_catalog_is_searched_not_loaded(): void
    {
        $this->actingAsUserWith(['register-use']);
        config(['app.register_catalog_limit' => 3]);
        Product::factory()->count(3)->create();
        $tea = Product::factory()->create(['name' => 'Green Tea', 'sku' => 'TEA-1', 'barcode' => '4801234567890']);
        Product::factory()->create(['name' => 'Green Tea Large', 'parent_id' => $tea->id, 'variant_name' => 'Large']);

        $this->getJson('/api/register/catalog')->assertOk()->assertJsonPath('large_catalog', true)->assertJsonCount(0, 'products');
        $this->getJson('/api/register/products?search=4801234567890')->assertOk()->assertJsonPath('data.0.id', $tea->id)->assertJsonPath('data.0.variants_count', 1);
        $this->getJson('/api/register/products?search=green')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/register/products?parent_id={$tea->id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.variant_name', 'Large');
        $this->getJson('/api/register/products')->assertOk()->assertJsonCount(4, 'data');   // variants hidden without a search

        config(['app.register_catalog_limit' => 100]);
        $this->getJson('/api/register/catalog')->assertOk()->assertJsonPath('large_catalog', false)->assertJsonCount(5, 'products');

        $this->actingAsUserWith(['product-list']);
        $this->getJson('/api/register/products?search=tea')->assertStatus(403);
    }
}
