<?php

namespace App\Services\Tenant\Customer\Handlers;

use App\Enums\CustomerAuthMethod;
use App\Events\Auth\CustomerLoggedIn;
use App\Events\Auth\CustomerLoginFailed;
use App\Events\Auth\CustomerRegistered;
use App\Models\Tenant\Customer;
use App\Services\Tenant\Customer\Contracts\CustomerAuthHandlerInterface;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EmailPasswordAuthHandler implements CustomerAuthHandlerInterface
{
    public function supports(CustomerAuthMethod $method): bool
    {
        return $method === CustomerAuthMethod::EMAIL_PASSWORD;
    }

    /**
     * @param  array{email: string, password: string}  $credentials
     * @return array{customer: Customer, token: string}
     *
     * @throws AuthenticationException   on invalid credentials
     * @throws ValidationException       when the account has no password set
     */
    public function login(array $credentials): array
    {
        $customer = Customer::where('email', $credentials['email'])->first();

        if (! $customer) {
            event(new CustomerLoginFailed(
                $credentials['email'],
                request()->ip() ?? '',
                request()->userAgent() ?? '',
            ));

            throw new AuthenticationException(__('app.auth.invalid_credentials'));
        }

        if (! $customer->is_active) {
            abort(403, __('app.auth.account_inactive'));
        }

        // Customer may have been created via OTP (no password set).
        // Attempting password login on such an account would always fail
        // silently — surface a clear error instead.
        if (is_null($customer->password)) {
            throw ValidationException::withMessages([
                'email' => ['This account does not support password login.'],
            ]);
        }

        if (! Hash::check($credentials['password'], $customer->password)) {
            event(new CustomerLoginFailed(
                $credentials['email'],
                request()->ip() ?? '',
                request()->userAgent() ?? '',
            ));

            throw new AuthenticationException(__('app.auth.invalid_credentials'));
        }

        $token = $customer->createToken('customer-session')->plainTextToken;

        $customer->update(['last_login_at' => now()]);

        event(new CustomerLoggedIn($customer, request()->ip() ?? '', request()->userAgent() ?? ''));

        return compact('customer', 'token');
    }

    /**
     * @param  array{name: string, email: string, password: string}  $data
     * @return array{customer: Customer, token: string}
     */
    public function register(array $data): array
    {
        $customer = Customer::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        $token = $customer->createToken('customer-session')->plainTextToken;

        event(new CustomerRegistered($customer, request()->ip() ?? '', request()->userAgent() ?? ''));

        return compact('customer', 'token');
    }
}
