<?php

namespace Database\Seeders;

use App\Support\Rbac;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

/**
 * Purchase orders: see, draft, edit / send / cancel, receive deliveries into stock.
 */
class PurchaseOrderPermissionSeeder extends Seeder
{
    /**
     * @return array<int, string>
     */
    public static function permissions(): array
    {
        return [
            'purchase-order-list',
            'purchase-order-create',
            'purchase-order-edit',
            'purchase-order-receive',
        ];
    }

    public function run(): void
    {
        foreach (self::permissions() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => Rbac::GUARD]);
        }
    }
}
