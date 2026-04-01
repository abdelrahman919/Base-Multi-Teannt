<?php

namespace App\Events\Impersonation;

class ImpersonationStopped
{
    public function __construct(
        public readonly int $tokenId,
        public readonly string $tenantId,
    ) {}
}
