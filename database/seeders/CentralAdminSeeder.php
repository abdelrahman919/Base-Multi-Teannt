<?php

namespace Database\Seeders;

use App\Models\Central\CentralAdmin;
use Illuminate\Database\Seeder;

/**
 * Seeds the central database with required platform-level data.
 *
 * Includes:
 *   - Default super admin account (credentials come from env so they are
 *     never hard-coded and can differ per environment).
 *
 * Idempotent: uses firstOrCreate so re-running is safe.
 *
 * Usage:
 *   php artisan db:seed --class=CentralAdminSeeder
 *   (or called automatically from DatabaseSeeder)
 *
 * Required env vars (fall back to insecure defaults for local dev only):
 *   SUPER_ADMIN_NAME, SUPER_ADMIN_EMAIL, SUPER_ADMIN_PASSWORD
 */
class CentralAdminSeeder extends Seeder
{
    public function run(): void
    {
        CentralAdmin::firstOrCreate(
            ['email' => env('SUPER_ADMIN_EMAIL', 'admin@platform.test')],
            [
                'name'           => env('SUPER_ADMIN_NAME', 'Super Admin'),
                'password'       => env('SUPER_ADMIN_PASSWORD', 'password'),
                'is_super_admin' => true,
            ]
        );

        $this->command->info('Central super admin seeded.');
    }
}
