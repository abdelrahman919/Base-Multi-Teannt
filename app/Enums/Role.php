<?php

namespace App\Enums;

enum Role: string
{
    // Conceptual only — NOT seeded as Spatie roles in tenant DBs.
    case SUPER_ADMIN = 'super_admin'; // CentralAdmin.is_super_admin DB column
    case CUSTOMER    = 'customer';    // Soft marker for customer-type users; no Spatie involvement

    // Seeded as Spatie roles in every tenant DB on provisioning.
    case SUPER_TENANT     = 'super_tenant';     // Full Gate bypass within own tenant (break-glass)
    case TENANT_ADMIN     = 'tenant_admin';     // Full access within tenant
    case BRANCH_MANAGER   = 'branch_manager';   // Manage assigned branches only
    case CHECKIN_STAFF    = 'checkin_staff';    // Scan QR codes + read-only booking view
    case SERVICE_PROVIDER = 'service_provider'; // Manage own services + view related bookings
    case REPORTING_ONLY   = 'reporting_only';   // Read-only reports and dashboard

    /**
     * Returns true for roles that are seeded as Spatie roles in every tenant DB.
     * Use this to determine which roles to create during tenant provisioning.
     */
    public function isTenantSpatie(): bool
    {
        return in_array($this, [
            self::SUPER_TENANT,
            self::TENANT_ADMIN,
            self::BRANCH_MANAGER,
            self::CHECKIN_STAFF,
            self::SERVICE_PROVIDER,
            self::REPORTING_ONLY,
        ], strict: true);
    }
}
