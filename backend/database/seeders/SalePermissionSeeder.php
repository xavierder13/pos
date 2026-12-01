<?php

namespace Database\Seeders;

use App\Support\Rbac;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

/**
 * Sales: see sales and returns, void a sale of an open shift, take returns, discount above the store limit.
 */
class SalePermissionSeeder extends Seeder
{
    /**
     * @return array<int, string>
     */
    public static function permissions(): array
    {
        return [
            'sale-list',
            'sale-void',
            'sale-return',
            'sale-discount-override',
        ];
    }

    public function run(): void
    {
        foreach (self::permissions() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => Rbac::GUARD]);
        }
    }
}
