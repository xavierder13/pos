<?php

namespace Database\Seeders;

use App\Support\Rbac;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

/**
 * POS ↔ ERP: the connection (Administration → ERP Connection) and the sync log (shift uploads, pulls, retry).
 */
class ErpPermissionSeeder extends Seeder
{
    /**
     * @return array<int, string>
     */
    public static function permissions(): array
    {
        return [
            'erp-connection-edit',   // the ERP address and API client credentials, test the connection
            'erp-sync-list',         // the sync log: shift uploads and pulls
            'erp-sync-run',          // send / retry uploads, pull now
        ];
    }

    public function run(): void
    {
        foreach (self::permissions() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => Rbac::GUARD]);
        }
    }
}
