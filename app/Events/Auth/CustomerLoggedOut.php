<?php

namespace App\Events\Auth;

use App\Models\Tenant\Customer;

class CustomerLoggedOut
{
    public function __construct(
        public readonly Customer $customer,
        public readonly string $ip,
        public readonly string $userAgent,
    ) {}
}
