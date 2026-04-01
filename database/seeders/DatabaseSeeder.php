<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Central database seeder entry point.
 *
 * Only seeds central-level data (admins, platform config, etc.).
 * Tenant-level data (permissions, roles, staff) is seeded separately
 * via Database\Seeders\Tenant\TenantPermissionSeeder, which runs
 * automatically on each new tenant through TenancyServiceProvider.
 *
 * Usage:
 *   php artisan db:seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CentralAdminSeeder::class,
        ]);
    }
}
