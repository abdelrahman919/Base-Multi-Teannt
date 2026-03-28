<?php

namespace App\Models\Central;

use Laravel\Sanctum\PersonalAccessToken;

class CentralPersonalAccessToken extends PersonalAccessToken
{
    // Lives on the central DB — central admin tokens never touch any tenant DB.
    protected $connection = 'central';

    protected $table = 'central_admin_personal_access_tokens';
}
