<?php

namespace Tests\Feature\Products;

use App\Models\Product;
use Illuminate\Support\Str;
use Tests\Feature\ApiTestCase;
use Tests\Feature\Sales\SalesTestSetup;

class VariantModifierTest extends ApiTestCase
{
    use SalesTestSetup;

    private function group(array $over = []): array
    {
        return $this->postJson('/api/modifier-groups', $over + ['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'modifiers' => [
            ['name' => 'Regular', 'price' => 0], ['name' => 'Large', 'price' => 2000],
        ]])->assertCreated()->json('data');
    }

    public function test_modifier_groups_save_their_options_and_validate_limits(): void
    {
        $this->actingAsAdmin();
        $g = $this->group();
        $this->assertCount(2, $g['modifiers']);

        $this->putJson("/api/modifier-groups/{$g['id']}", ['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'modifiers' => [
            ['id' => $g['modifiers'][1]['id'], 'name' => 'Grande', 'price' => 2500], ['name' => 'Venti', 'price' => 4000],
        ]])->assertOk()->assertJsonPath('data.modifiers.0.name', 'Grande')->assertJsonCount(2, 'data.modifiers');
        $this->postJson('/api/modifier-groups', ['name' => 'Bad', 'min_select' => 3, 'max_select' => 1, 'modifiers' => [['name' => 'A', 'price' => 0]]])->assertStatus(422);

        $this->actingAsUserWith(['modifier-group-list']);
        $this->getJson('/api/modifier-groups')->assertOk();
        $this->postJson('/api/modifier-groups', ['name' => 'X'])->assertStatus(403);
    }

    public function test_sales_price_modifiers_and_snapshot_them(): void
    {
        $this->setUpStore();
        $this->actingAsAdmin();
        $this->openShift();
        $size = $this->group();
        $addons = $this->group(['name' => 'Add-ons', 'min_select' => 0, 'max_select' => 0, 'modifiers' => [['name' => 'Extra shot', 'price' => 3000], ['name' => 'Oat milk', 'price' => 2500]]]);
        $this->putJson("/api/products/{$this->coffee->id}", $this->coffee->only(['sku', 'name', 'unit', 'price', 'tax_class']) + ['modifier_group_ids' => [$size['id'], $addons['id']]])->assertOk()
            ->assertJsonPath('data.modifier_group_ids', [$size['id'], $addons['id']]);
        $large = $size['modifiers'][1]['id'];
        $shot = $addons['modifiers'][0]['id'];

        $line = fn (array $ids) => ['id' => (string) Str::ulid(), 'terminal_id' => $this->till->id,
            'lines' => [['product_id' => $this->coffee->id, 'quantity' => 2, 'modifier_ids' => $ids]], 'payments' => [['method' => 'cash', 'amount' => 50000]]];
        $this->postJson('/api/sales', $line([$shot]))->assertStatus(422)->assertJsonPath('message', 'Choose Size for Americano.');
        $this->postJson('/api/sales', $line([$large, $size['modifiers'][0]['id']]))->assertStatus(422);
        $this->postJson('/api/sales', $line([$large, 999999]))->assertStatus(422);

        $this->postJson('/api/sales', $line([$large, $shot]))->assertCreated()
            ->assertJsonPath('data.lines.0.price', 12000 + 2000 + 3000)
            ->assertJsonPath('data.total', 2 * 17000)
            ->assertJsonPath('data.lines.0.modifiers.1.name', 'Extra shot');
        $this->getJson('/api/register/catalog')->assertOk()->assertJsonCount(2, 'modifier_groups');
    }

    public function test_variants_belong_to_one_parent_and_the_parent_is_not_sold(): void
    {
        $this->setUpStore();
        $this->actingAsAdmin();
        $this->openShift();
        $shirt = Product::factory()->create(['name' => 'Shirt', 'price' => 30000, 'track_stock' => false]);
        $body = fn ($sku, $parent, $name) => ['sku' => $sku, 'name' => "Shirt {$name}", 'unit' => 'pc', 'price' => 30000, 'tax_class' => 'vatable', 'parent_id' => $parent, 'variant_name' => $name];

        $small = $this->postJson('/api/products', $body('SH-S', $shirt->id, 'Small'))->assertCreated()->assertJsonPath('data.parent.id', $shirt->id)->json('data');
        $this->postJson('/api/products', $body('SH-X', $small['id'], 'XS'))->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson('/api/products', ['variant_name' => null] + $body('SH-M', $shirt->id, 'M'))->assertStatus(422)->assertJsonValidationErrors('variant_name');
        $this->getJson("/api/products/{$shirt->id}")->assertJsonCount(1, 'data.variants');

        $sell = fn ($id) => $this->postJson('/api/sales', $this->ticket([[Product::find($id), 1]], [['method' => 'cash', 'amount' => 30000]]));
        $sell($shirt->id)->assertStatus(422)->assertJsonPath('message', 'Choose a variant of Shirt.');
        $sell($small['id'])->assertCreated();
        $this->deleteJson("/api/products/{$shirt->id}")->assertStatus(422);
    }
}
