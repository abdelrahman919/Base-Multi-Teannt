<?php

namespace App\Events\Impersonation;

use App\Models\Tenant\User;

class ImpersonationStarted
{
    public function __construct(
        public readonly int $impersonatorId,
        public readonly string $impersonatorType,  // ImpersonationService::TYPE_CENTRAL | TYPE_TENANT
        public readonly User $target,
        public readonly string $tenantId,
    ) {}
}
