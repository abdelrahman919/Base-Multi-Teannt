<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class CentralAdmin extends Authenticatable
{
    use HasApiTokens;

    // Override so Sanctum's createToken() uses CentralPersonalAccessToken
    // (stored in central_admin_personal_access_tokens on the central DB).
    // newTokenModel() alone is insufficient — HasApiTokens::tokens() resolves
    // the model from the global Sanctum singleton, bypassing newTokenModel().
    public function tokens(): MorphMany
    {
        return $this->morphMany(CentralPersonalAccessToken::class, 'tokenable');
    }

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
