<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Models\Central\Tenant;
use App\Models\Tenant\User;
use App\Enums\Role;
use Database\Seeders\Tenant\TenantSuperUserSeeder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Orchestrates the full tenant provisioning sequence.
 *
 * ── Why no DB::transaction() ────────────────────────────────────────────────
 * stancl/tenancy's TenantCreated job pipeline (CreateDatabase → MigrateDatabase
 * → SeedDatabase) runs synchronously but switches the active DB connection
 * mid-flight. Any outer transaction opened on the central connection is
 * invisible to those jobs, and the jobs themselves open their own connections.
 * Wrapping the whole thing in a central-DB transaction would leave the tenant
 * DB created/migrated but then rolled back on the central side — partial state.
 *
 * The community-standard pattern for stancl/tenancy v3 is manual compensating
 * cleanup: catch every exception, attempt to delete the partially created
 * Tenant model (which fires TenantDeleted → DeleteDatabase), then re-throw.
 * This is the approach used here.
 *
 * ── Sequence ────────────────────────────────────────────────────────────────
 * 1. Check no tenant with this slug/id already exists (guard).
 * 2. Create Tenant row in central DB (fires TenantCreated event).
 *    → CreateDatabase, MigrateDatabase, SeedDatabase jobs run synchronously.
 *    → SeedDatabase runs TenantDatabaseSeeder (permissions + roles, no user).
 * 3. Create domain row (subdomain mapping).
 * 4. If admin credentials were supplied, initialize tenancy context, create
 *    the super_tenant user in the tenant DB, then end tenancy.
 * 5. Return the provisioned Tenant with its domains eager-loaded.
 *
 * On any exception after step 2, the Tenant record is deleted which cascades
 * to DeleteDatabase — best-effort cleanup before re-throwing.
 */
class TenantProvisioningService
{
    /**
     * Provision a new tenant.
     *
     * @param  string                                                      $slug         Used as the tenant ID and subdomain.
     * @param  string                                                      $name         Human-readable display name.
     * @param  array{name: string, email: string, password: string}|null  $adminCreds   Optional initial super_tenant user credentials.
     * @param  string                                                      $status       'active' or 'suspended'.
     * @return Tenant                                                       The freshly provisioned tenant (domains eager-loaded).
     *
     * @throws \RuntimeException  If a tenant with the given slug already exists.
     * @throws Throwable          Re-thrown after cleanup on any provisioning failure.
     */
    public function provision(
        string  $slug,
        string  $name,
        ?array  $adminCreds = null,
        string  $status     = 'active',
    ): Tenant {
        // ── Guard: idempotency check ─────────────────────────────────────────
        if (Tenant::find($slug) !== null) {
            throw new \RuntimeException("A tenant with slug '{$slug}' already exists.");
        }

        // ── Step 1: Create Tenant row + fire provisioning job pipeline ───────
        // Saving the Tenant model fires TenantCreated → CreateDatabase →
        // MigrateDatabase → SeedDatabase (all synchronous, shouldBeQueued=false).
        $tenant = null;

        try {
            $tenant = Tenant::create([
                'id'     => $slug,
                'name'   => $name,
                'status' => $status,
            ]);
        } catch (Throwable $e) {
            // Tenant::create() fires TenantCreated synchronously, so the tenant row
            // may already be persisted even though an exception was thrown (e.g. the
            // CreateDatabase job failed after the INSERT committed). Clean up if so.
            Log::error('TenantProvisioningService: failed during tenant creation / DB provisioning.', [
                'slug'  => $slug,
                'error' => $e->getMessage(),
            ]);

            if ($tenant !== null) {
                $this->attemptRollback($tenant);
            }

            throw $e;
        }

        // From this point forward any exception must attempt cleanup.
        try {
            // ── Step 2: Create subdomain mapping ────────────────────────────
            $tenant->createDomain(['domain' => "{$slug}." . config('app.domain_suffix')]);

            // ── Step 3: Create initial super_tenant user (if credentials given) ──
            if ($adminCreds !== null) {
                $this->createSuperTenantUser($tenant, $adminCreds);
            }
        } catch (Throwable $e) {
            // Compensating cleanup — delete the tenant which fires TenantDeleted
            // → DeleteDatabase, removing the partially provisioned tenant DB.
            Log::error('TenantProvisioningService: provisioning failed after tenant creation, attempting rollback.', [
                'tenant_id' => $tenant->id,
                'error'     => $e->getMessage(),
            ]);

            $this->attemptRollback($tenant);

            throw $e;
        }

        return $tenant->load('domains');
    }

    /**
     * Initialize tenancy for the given tenant, create the super_tenant user
     * inside that tenant's DB, then revert to central context.
     *
     * @param  array{name: string, email: string, password: string}  $creds
     */
    private function createSuperTenantUser(Tenant $tenant, array $creds): void
    {
        tenancy()->initialize($tenant);

        try {
            /** @var User $user */
            $user = User::firstOrCreate(
                ['email' => $creds['email']],
                [
                    'name'     => $creds['name'],
                    'password' => $creds['password'],
                ],
            );

            $user->syncRoles([Role::SUPER_TENANT->value]);
        } finally {
            // Always revert — even if user creation throws, we must not leave
            // the request stuck in tenant context.
            tenancy()->end();
        }
    }

    /**
     * Best-effort compensating rollback: delete the Tenant record which fires
     * TenantDeleted → DeleteDatabase. Swallows its own exceptions so the
     * original error is not obscured.
     */
    private function attemptRollback(Tenant $tenant): void
    {
        try {
            $tenant->delete();
        } catch (Throwable $rollbackException) {
            // Log but do not re-throw — the original exception takes precedence.
            Log::critical('TenantProvisioningService: rollback also failed. Manual cleanup required.', [
                'tenant_id'        => $tenant->id,
                'rollback_error'   => $rollbackException->getMessage(),
            ]);
        }
    }
}
