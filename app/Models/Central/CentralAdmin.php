<?php

namespace App\Models\Central;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class CentralAdmin extends Authenticatable
{
    use HasApiTokens;

    protected $connection = 'central';

    protected $table = 'central_admins';

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_super_admin',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password'           => 'hashed',
            'is_super_admin'     => 'boolean',
            'email_verified_at'  => 'datetime',
            'last_login_at'      => 'datetime',
        ];
    }

}
