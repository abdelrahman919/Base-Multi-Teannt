<?php

namespace App\Models\Tenant;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Customer extends Authenticatable
{
    use HasApiTokens;

    protected $connection = 'tenant';

    protected $table = 'customers';

    // No HasRoles — customers are identified by Sanctum token abilities only.
    // No spatie involvement for customers.

    protected $fillable = [
        'name',
        'phone',
        'email',
        'password',
        'is_active',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password'           => 'hashed',
            'is_active'          => 'boolean',
            'phone_verified_at'  => 'datetime',
            'last_login_at'      => 'datetime',
        ];
    }
}
