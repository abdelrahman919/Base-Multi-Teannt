<?php

namespace Database\Seeders\Tenant;

use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Seeds all permissions and default roles into a tenant DB.
 *
 * This seeder runs inside tenant context — the DB connection has already
 * been switched to the tenant's own database before it is called.
 *
 * Invocation:
 *   Called by TenancyServiceProvider's SeedDatabase job on every new tenant.
 *   Can also be run manually: php artisan db:seed --class=Database\\Seeders\\Tenant\\TenantPermissionSeeder
 *   (ensure you initialize tenancy first when running manually)
 *
 * Design:
 *   Uses firstOrCreate throughout so re-running is idempotent.
 *   syncPermissions replaces the full permission set on each run — safe for re-seeding.
 */
class TenantPermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions so Spatie picks up new records.
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Seed every permission slug (guard_name must match Tenant\User::$guard_name).
        foreach (PermissionRegistry::allSlugs() as $slug) {
            Permission::firstOrCreate([
                'name'       => $slug,
                'guard_name' => 'staff',
            ]);
        }

        // 2. Create all default tenant roles.
        $roles = [];
        foreach (PermissionRegistry::tenantRoles() as $roleName) {
            $roles[$roleName] = Role::firstOrCreate([
                'name'       => $roleName,
                'guard_name' => 'staff',
            ]);
        }

        // 3. Assign permissions to each role according to the registry map.
        foreach (PermissionRegistry::rolePermissionMap() as $roleName => $permSlugs) {
            if (isset($roles[$roleName])) {
                $roles[$roleName]->syncPermissions($permSlugs);
            }
        }
    }
}
