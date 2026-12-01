<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Shift;
use App\Models\StockLevel;
use App\Models\Terminal;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Str;

// A store with a till, an open shift, and a few products with stock.
trait SalesTestSetup
{
    protected Location $store;

    protected Terminal $till;

    protected Product $coffee;   // ₱120 vatable, senior/PWD eligible, not stocked

    protected Product $milk;     // ₱115 vatable, eligible, 20 in stock

    protected Product $eggs;     // ₱135 exempt, eligible, 10 in stock

    protected Product $soap;     // ₱89 vatable, not eligible, 5 in stock

    protected function setUpStore(): void
    {
        $this->store = Location::factory()->create(['code' => 'MAIN', 'name' => 'Main Store']);
        $this->till = Terminal::factory()->create(['code' => 'MAIN01', 'name' => 'Till 1', 'location_id' => $this->store->id]);
        $this->coffee = Product::factory()->create(['name' => 'Americano', 'price' => 12000, 'tax_class' => 'vatable', 'sc_pwd_eligible' => true, 'track_stock' => false]);
        $this->milk = Product::factory()->create(['name' => 'Milk', 'price' => 11500, 'tax_class' => 'vatable', 'sc_pwd_eligible' => true]);
        $this->eggs = Product::factory()->create(['name' => 'Eggs', 'price' => 13500, 'tax_class' => 'exempt', 'sc_pwd_eligible' => true]);
        $this->soap = Product::factory()->create(['name' => 'Dish Soap', 'price' => 8900, 'tax_class' => 'vatable', 'sc_pwd_eligible' => false]);

        $admin = User::factory()->create();
        app(InventoryService::class)->opening(['location_id' => $this->store->id, 'lines' => [
            ['product_id' => $this->milk->id, 'quantity' => 20], ['product_id' => $this->eggs->id, 'quantity' => 10],
            ['product_id' => $this->soap->id, 'quantity' => 5],
        ]], $admin->id);
    }

    protected function openShift(int $float = 100000): Shift
    {
        return Shift::create(['terminal_id' => $this->till->id, 'user_id' => User::factory()->create()->id, 'status' => 'open',
            'opening_float' => $float, 'opened_at' => now()]);
    }

    /**
     * @param  array<int, array{0: Product, 1: int|float|string}>  $items
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function ticket(array $items, array $payments, array $extra = []): array
    {
        return $extra + [
            'id' => (string) Str::ulid(),
            'terminal_id' => $this->till->id,
            'lines' => array_map(fn ($i) => ['product_id' => $i[0]->id, 'quantity' => $i[1]], $items),
            'payments' => $payments,
        ];
    }

    protected function onHand(Product $p): float
    {
        return (float) StockLevel::where('product_id', $p->id)->where('location_id', $this->store->id)->value('quantity');
    }

    protected function customer(int $points = 0): Customer
    {
        return Customer::factory()->create(['points' => $points]);
    }
}
