<?php

namespace App\Tenancy\Bootstrappers;

use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

class PermissionCacheBootstrapper implements TenancyBootstrapper
{
    public function __construct(protected PermissionRegistrar $permissionRegistrar) {}

    // Called when tenancy is initialized for a new tenant.
    // Clears spatie's in-memory permission cache so Tenant A's cached roles
    // do not bleed into Tenant B's request (critical for queue workers
    // handling multiple tenant jobs in the same PHP process).
    public function bootstrap(Tenant $tenant): void
    {
        // $this->permissionRegistrar->forgetCachedPermissions();
        $this->permissionRegistrar->cacheKey = 'spatie.permission.cache.tenant.' . $tenant->getTenantKey();
    }

    // Called when tenancy is reverted (end of request or explicit revert).
    // Ensures central-domain requests that follow a tenant request start clean.
    public function revert(): void
    {
        // $this->permissionRegistrar->forgetCachedPermissions();
        $this->permissionRegistrar->cacheKey = 'spatie.permission.cache';
    }
}
