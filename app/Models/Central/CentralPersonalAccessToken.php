<?php

namespace App\Models\Central;

use Laravel\Sanctum\PersonalAccessToken;

class CentralPersonalAccessToken extends PersonalAccessToken
{
    // Lives on the central DB — central admin tokens never touch any tenant DB.
    protected $connection = 'central';

    protected $table = 'central_admin_personal_access_tokens';

    /**
     * Find a token by its plain-text value, searching the central DB table.
     */
    public static function findToken($token): ?static
    {
        if (! str_contains($token, '|')) {
            return static::where('token', hash('sha256', $token))->first();
        }

        [$id, $plainToken] = explode('|', $token, 2);

        $instance = static::find($id);

        if ($instance && hash_equals($instance->token, hash('sha256', $plainToken))) {
            return $instance;
        }

        return null;
    }
}
