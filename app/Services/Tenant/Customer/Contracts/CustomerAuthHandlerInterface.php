<?php

namespace App\Services\Tenant\Customer\Contracts;

use App\Enums\CustomerAuthMethod;
use App\Models\Tenant\Customer;

/**
 * Contract for pluggable customer authentication strategies.
 *
 * Each auth method (email+password, OTP, Google OAuth, etc.) implements this
 * interface and registers itself in CustomerAuthService via AppServiceProvider.
 * Adding a new method requires zero changes to existing handlers or the controller.
 *
 * --- HOW TO ADD A NEW AUTH HANDLER ---
 *
 * 1. Create a new class in app/Services/Tenant/Customer/Handlers/:
 *
 *      class GoogleAuthHandler implements CustomerAuthHandlerInterface
 *
 * 2. Add a case to the CustomerAuthMethod enum:
 *
 *      case GOOGLE = 'google';
 *
 * 3. Implement supports() — return true for your enum case:
 *
 *      public function supports(CustomerAuthMethod $method): bool
 *      {
 *          return $method === CustomerAuthMethod::GOOGLE;
 *      }
 *
 * 3. Implement login() and register() with your auth logic.
 *    Throw AuthenticationException on invalid credentials.
 *    Return ['customer' => Customer, 'token' => string].
 *
 * 4. Register the handler in AppServiceProvider::register():
 *
 *      $this->app->bind(CustomerAuthService::class, fn() => new CustomerAuthService([
 *          new EmailPasswordAuthHandler(),
 *          new GoogleAuthHandler(),   // ← add here
 *      ]));
 *
 * 6. Add detection logic in CustomerAuthController::detectMethod():
 *
 *      if ($request->has('provider') && $request->input('provider') === 'google') {
 *          return CustomerAuthMethod::GOOGLE;
 *      }
 *
 * 6. If your method needs different request validation, add a new FormRequest
 *    under app/Http/Requests/Tenant/Customer/ and wire it in the controller's
 *    match() block inside login().
 *
 * That's it — no changes to CustomerAuthService, existing handlers, or routes.
 */
interface CustomerAuthHandlerInterface
{
    /**
     * Returns true if this handler is responsible for the given method.
     */
    public function supports(CustomerAuthMethod $method): bool;

    /**
     * Authenticate an existing customer.
     *
     * @param  array<string, mixed>  $credentials
     * @return array{customer: Customer, token: string}
     */
    public function login(array $credentials): array;

    /**
     * Register a new customer account.
     *
     * @param  array<string, mixed>  $data
     * @return array{customer: Customer, token: string}
     */
    public function register(array $data): array;
}
