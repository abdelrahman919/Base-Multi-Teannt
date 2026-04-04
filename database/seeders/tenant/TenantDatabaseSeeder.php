<?php

namespace Database\Seeders\Tenant;

use Illuminate\Database\Seeder;

/**
 * Master seeder for a freshly provisioned tenant database.
 *
 * Invocation:
 *   Called automatically by TenancyServiceProvider's SeedDatabase job on every
 *   new tenant. DB connection is already switched to the tenant's own database
 *   before this runs.
 *
 *   To run manually (ensure tenancy is initialized first):
 *     php artisan db:seed --class=Database\\Seeders\\Tenant\\TenantDatabaseSeeder
 *
 * Order matters — permissions and roles must exist before users are assigned roles.
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TenantPermissionSeeder::class,
            TenantSuperUserSeeder::class,
        ]);
    }
}
