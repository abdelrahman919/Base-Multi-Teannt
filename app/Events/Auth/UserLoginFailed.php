<?php

namespace App\Events\Auth;

class UserLoginFailed
{
    public function __construct(
        public readonly string $email,
        public readonly string $ip,
        public readonly string $userAgent,
    ) {}
}
