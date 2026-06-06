<?php

namespace Database\Seeders\Tenant;

use App\Enums\Role;
use App\Models\Tenant\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

/**
 * Seeds the initial super-tenant user into a freshly provisioned tenant database.
 *
 * This seeder is skipped silently when no credentials are provided (e.g. during
 * automated provisioning tests or when the caller will create the user separately).
 *
 * Credentials are injected via seeder parameters rather than env vars so that the
 * provisioning service can pass them in at call time:
 *
 *   $this->call(TenantSuperUserSeeder::class, false, [
 *       'name'     => 'Ahmad Hassan',
 *       'email'    => 'admin@tenant.com',
 *       'password' => 'secret123',
 *   ]);
 *
 * TenantPermissionSeeder MUST run before this seeder so that the super_tenant role
 * exists in the tenant DB when assignRole() is called.
 */
class TenantSuperUserSeeder extends Seeder
{
    public function __construct(
        private readonly ?string $name     = null,
        private readonly ?string $email    = null,
        private readonly ?string $password = null,
    ) {}

    public function run(): void
    {
        // Skip if no credentials were provided — the provisioning service will
        // create the user explicitly after seeding if needed.
        if (! $this->email || ! $this->password) {
            Log::info('TenantSuperUserSeeder: no credentials provided, skipping user creation.');
            return;
        }

        /** @var User $user */
        $user = User::firstOrCreate(
            ['email' => $this->email],
            [
                'name'     => $this->name ?? $this->email,
                'password' => $this->password, // cast to hashed via User model
            ],
        );

        // Assign super_tenant role. syncRoles replaces any existing roles so this
        // is idempotent when re-seeded.
        $user->syncRoles([Role::SUPER_TENANT->value]);
    }
}
