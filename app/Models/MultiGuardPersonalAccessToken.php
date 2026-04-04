<?php

namespace App\Models;

use App\Models\Central\CentralPersonalAccessToken;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum token model registered globally via Sanctum::usePersonalAccessTokenModel().
 *
 * Sanctum calls `(new static)::findToken()` on every authenticated request.
 * We have two token tables: central_admin_personal_access_tokens (central DB)
 * and personal_access_tokens (each tenant DB). This model's findToken() checks
 * both so any guard can authenticate.
 */
class MultiGuardPersonalAccessToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    /**
     * @return PersonalAccessToken|HasAbilities|null
     */
    public static function findToken($token)
    {
        // 1. Try central admin tokens first (central DB).
        $central = CentralPersonalAccessToken::findToken($token);

        if ($central !== null) {
            return $central;
        }

        // 2. Fall back to tenant personal_access_tokens (current DB connection).
        return parent::findToken($token);
    }
}
