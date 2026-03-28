<?php

namespace App\Models\Central;

use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    protected $connection = 'central';

    // Tenant attributes stored in JSON `data` column via stancl's magic property system.
    // Access as $tenant->name, $tenant->slug, $tenant->status — no explicit cast needed.
    public static function getCustomColumns(): array
    {
        return ['id', 'tenancy_db_name'];
    }
}
