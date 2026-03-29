<?php

namespace App\Services\Tenant\Customer;

use App\Enums\CustomerAuthMethod;
use App\Models\Tenant\Customer;
use App\Services\Tenant\Customer\Contracts\CustomerAuthHandlerInterface;
use RuntimeException;

/**
 * Orchestrates customer authentication by delegating to method-specific handlers.
 *
 * Handlers are registered in AppServiceProvider::register(). To add a new
 * auth method (OTP, Google, Apple), implement CustomerAuthHandlerInterface
 * and add the handler to the binding — no changes to this class or the controller.
 *
 * Current handlers:
 *   - EmailPasswordAuthHandler  (active)
 *   - OtpAuthHandler            (Block 7 — not yet implemented)
 *   - SocialAuthHandler         (future — not yet implemented)
 */
class CustomerAuthService
{
    /** @param CustomerAuthHandlerInterface[] $handlers */
    public function __construct(private array $handlers = []) {}

    /**
     * Add a handler at runtime after construction.
     *
     * NOTE: This method is not used in normal operation. Handlers are injected
     * via the constructor through the AppServiceProvider container binding:
     *
     *   $this->app->bind(CustomerAuthService::class, fn() => new CustomerAuthService([
     *       new EmailPasswordAuthHandler(),
     *   ]));
     *
     * When Laravel resolves CustomerAuthService from the container, the handlers
     * array is already populated — resolveHandler() will never see an empty list.
     * This method exists for test overrides or runtime plugin scenarios only.
     */
    public function addHandler(CustomerAuthHandlerInterface $handler): void
    {
        $this->handlers[] = $handler;
    }

    /**
     * Authenticate a customer using the specified method.
     *
     * @param  array<string, mixed>  $credentials
     * @return array{customer: Customer, token: string}
     */
    public function login(CustomerAuthMethod $method, array $credentials): array
    {
        return $this->resolveHandler($method)->login($credentials);
    }

    /**
     * Register a new customer using the specified method.
     *
     * @param  array<string, mixed>  $data
     * @return array{customer: Customer, token: string}
     */
    public function register(CustomerAuthMethod $method, array $data): array
    {
        return $this->resolveHandler($method)->register($data);
    }

    /**
     * Revoke the customer's current access token.
     */
    public function logout(Customer $customer): void
    {
        $customer->currentAccessToken()->delete();
    }

    /**
     * Find the handler that supports the given method.
     *
     * @throws RuntimeException  if no handler supports the method
     */
    private function resolveHandler(CustomerAuthMethod $method): CustomerAuthHandlerInterface
    {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($method)) {
                return $handler;
            }
        }

        throw new RuntimeException("No customer auth handler registered for method: {$method->value}");
    }
}
