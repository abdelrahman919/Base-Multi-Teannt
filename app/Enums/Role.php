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

    /**
     * Returns true for roles that are seeded as Spatie roles in every tenant DB.
     * Use this to determine which roles to create during tenant provisioning.
     */
    public function isTenantSpatie(): bool
    {
        return in_array($this, [
            self::SUPER_TENANT,
            self::TENANT_ADMIN,
        ], strict: true);
    }
}
