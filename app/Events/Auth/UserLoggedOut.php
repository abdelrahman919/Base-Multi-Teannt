<?php

namespace App\Events\Auth;

use App\Models\Tenant\User;

class UserLoggedOut
{
    public function __construct(
        public readonly User $user,
        public readonly string $ip,
        public readonly string $userAgent,
    ) {}
}
