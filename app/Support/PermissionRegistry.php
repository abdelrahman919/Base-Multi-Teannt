<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\Permissions\RolePermission;
use App\Enums\Permissions\StaffPermission;

/**
 * Single source of truth for all permission slugs and their assignment to default roles.
 *
 * Used by:
 *  - TenantPermissionSeeder  — seeds permissions + roles on tenant provisioning
 *  - PermissionSyncService   — reconciles permissions when a tenant's tier changes
 *
 * To add domain-specific permissions:
 *  1. Create a new enum in App\Enums\Permissions (e.g. ProductPermission)
 *  2. Import it here and add it to allSlugs()
 *  3. Map it to roles in rolePermissionMap()
 */
class PermissionRegistry
{
    /**
     * Every permission slug that must be seeded into the tenant DB.
     * This is the authoritative union of all permission enum cases.
     *
     * @return string[]
     */
    public static function allSlugs(): array
    {
        return array_merge(
            array_column(StaffPermission::cases(), 'value'),
            array_column(RolePermission::cases(), 'value'),
        );
    }

    /**
     * Role slugs to seed as Spatie roles in every tenant DB (guard_name = 'staff').
     * Excludes conceptual-only roles (SUPER_ADMIN, CUSTOMER).
     *
     * @return string[]
     */
    public static function tenantRoles(): array
    {
        return array_values(
            array_map(
                fn(Role $r) => $r->value,
                array_filter(Role::cases(), fn(Role $r) => $r->isTenantSpatie())
            )
        );
    }

    /**
     * Maps each default role slug to the permission slugs it should receive on seeding.
     *
     * @return array<string, string[]>
     */
    public static function rolePermissionMap(): array
    {
        $all = self::allSlugs();

        return [
            // Break-glass role — Gate bypass handles the actual bypass,
            // but we sync all permissions for Spatie consistency.
            Role::SUPER_TENANT->value => $all,

            // Full access within the tenant.
            Role::TENANT_ADMIN->value => $all,
        ];
    }
}
