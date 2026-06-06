<?php

namespace App\Services\Central;

use App\Models\Central\CentralAdmin;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;

class CentralAuthService
{
    /**
     * Authenticate a central admin with email + password.
     *
     * @param  array{email: string, password: string}  $credentials
     * @return array{admin: CentralAdmin, token: string}
     *
     * @throws AuthenticationException  on invalid credentials
     */
    public function login(array $credentials): array
    {
        $admin = CentralAdmin::where('email', $credentials['email'])->first();

        if (! $admin || ! Hash::check($credentials['password'], $admin->password)) {
            throw new AuthenticationException(__('app.auth.invalid_credentials'));
        }

        // Token stored in personal_access_tokens on the central DB (via
        // CentralAdmin's $connection = 'central'). Token name 'central-session'
        // establishes the naming convention.
        $token = $admin->createToken('central-session')->plainTextToken;

        $admin->update(['last_login_at' => now()]);

        return compact('admin', 'token');
    }

    /**
     * Revoke the current access token for the given admin.
     */
    public function logout(CentralAdmin $admin): void
    {
        $admin->currentAccessToken()->delete();
    }
}
