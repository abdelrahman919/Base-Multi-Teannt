<?php

declare(strict_types=1);

return [

    'auth' => [
        'invalid_credentials' => 'Invalid credentials.',
        'account_inactive'    => 'Account is inactive.',
        'logged_in'           => 'Logged in successfully.',
        'logged_out'          => 'Logged out successfully.',
        'registered'          => 'Registered successfully.',
        'user_fetched'        => 'User fetched successfully.',
        'profile_fetched'     => 'Profile fetched successfully.',
        'admin_fetched'       => 'Admin fetched successfully.',
    ],

    'impersonation' => [
        'started'                    => 'Impersonation started.',
        'ended'                      => 'Impersonation ended.',
        'chained_not_allowed'        => 'Cannot initiate impersonation while holding an impersonation token.',
        'no_active_session'          => 'No active impersonation session to stop.',
        'self_not_allowed'           => 'Cannot impersonate yourself.',
        'super_tenant_not_allowed'   => 'Cannot impersonate a super_tenant user.',
        'already_being_impersonated' => 'This user is already being impersonated in an active session.',
    ],

    'tenants' => [
        'provisioned'   => 'Tenant provisioned successfully.',
        'deleted'       => 'Tenant deleted successfully.',
        'already_exists' => 'A tenant with this slug already exists.',
    ],

    'audit' => [
        'events' => [
            'login'               => 'Successful login',
            'logout'              => 'Logged out',
            'login_failed'        => 'Failed login attempt',
            'register'            => 'Account created',
            'impersonation_start' => 'Impersonation session started',
            'impersonation_stop'  => 'Impersonation session ended',
        ],
    ],

];
