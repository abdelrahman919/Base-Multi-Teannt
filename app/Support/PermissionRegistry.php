<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\Permissions\BookingPermission;
use App\Enums\Permissions\BranchPermission;
use App\Enums\Permissions\CheckinPermission;
use App\Enums\Permissions\ReportPermission;
use App\Enums\Permissions\RolePermission;
use App\Enums\Permissions\ServicePermission;
use App\Enums\Permissions\StaffPermission;
use App\Enums\Permissions\ThemePermission;
use App\Enums\Permissions\VenuePermission;

/**
 * Single source of truth for all permission slugs and their assignment to default roles.
 *
 * Used by:
 *  - TenantPermissionSeeder  — seeds permissions + roles on tenant provisioning
 *  - PermissionSyncService   — reconciles permissions when a tenant's tier changes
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
            array_column(BookingPermission::cases(), 'value'),
            array_column(VenuePermission::cases(), 'value'),
            array_column(ServicePermission::cases(), 'value'),
            array_column(ReportPermission::cases(), 'value'),
            array_column(ThemePermission::cases(), 'value'),
            array_column(StaffPermission::cases(), 'value'),
            array_column(CheckinPermission::cases(), 'value'),
            array_column(BranchPermission::cases(), 'value'),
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
     * This map is the input to TenantPermissionSeeder::run() and
     * PermissionSyncService::reconcile(). Keep it in sync with the Role enum.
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

            // Manage assigned branches; read-only on most admin areas.
            Role::BRANCH_MANAGER->value => [
                BookingPermission::VIEW_ANY->value,
                BookingPermission::VIEW_OWN->value,
                BookingPermission::UPDATE->value,
                BookingPermission::CANCEL->value,
                BookingPermission::EXPORT->value,
                VenuePermission::VIEW->value,
                VenuePermission::UPDATE->value,
                VenuePermission::BLOCK_DATES->value,
                ServicePermission::VIEW->value,
                ReportPermission::VIEW->value,
                ReportPermission::EXPORT->value,
                ThemePermission::VIEW->value,
                StaffPermission::VIEW->value,
                CheckinPermission::VIEW_LOG->value,
                BranchPermission::VIEW->value,
                BranchPermission::UPDATE->value,
            ],

            // Scan QR codes at entry; read-only booking view.
            Role::CHECKIN_STAFF->value => [
                BookingPermission::VIEW_ANY->value,
                BookingPermission::VIEW_OWN->value,
                VenuePermission::VIEW->value,
                CheckinPermission::PERFORM_SCAN->value,
                CheckinPermission::VIEW_LOG->value,
            ],

            // Manage own services; view bookings that include their service.
            Role::SERVICE_PROVIDER->value => [
                BookingPermission::VIEW_OWN->value,
                VenuePermission::VIEW->value,
                ServicePermission::VIEW->value,
                ServicePermission::CREATE->value,
                ServicePermission::UPDATE->value,
            ],

            // Read-only access to reports and dashboard.
            Role::REPORTING_ONLY->value => [
                BookingPermission::VIEW_ANY->value,
                BookingPermission::EXPORT->value,
                VenuePermission::VIEW->value,
                ServicePermission::VIEW->value,
                ReportPermission::VIEW->value,
                ReportPermission::EXPORT->value,
                CheckinPermission::VIEW_LOG->value,
                BranchPermission::VIEW->value,
            ],
        ];
    }
}
