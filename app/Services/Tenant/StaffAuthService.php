<?php

namespace App\Services\Tenant;

use App\Models\Tenant\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StaffAuthService
{
    /**
     * Authenticate a tenant staff user with email + password.
     *
     * Tenancy is already initialized by InitializeTenancyByDomain middleware
     * before this service is called, so all queries run on the tenant DB.
     *
     * @param  array{email: string, password: string}  $credentials
     * @return array{user: User, token: string}
     *
     * @throws AuthenticationException  on invalid credentials
     * @throws HttpException            (403) on inactive account
     */
    public function login(array $credentials): array
    {
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw new AuthenticationException('Invalid credentials.');
        }

        if (! $user->is_active) {
            abort(403, 'Account is inactive.');
        }

        // Token name 'staff-session' establishes the naming convention.
        // Impersonation tokens will use 'staff-impersonation' so they can be
        // distinguished via $user->currentAccessToken()->name.
        $token = $user->createToken('staff-session', ['*'])->plainTextToken;

        $user->update(['last_login_at' => now()]);

        return compact('user', 'token');
    }

    /**
     * Revoke the current access token for the given staff user.
     */
    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }
}
