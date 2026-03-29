<?php

namespace App\Http\Controllers\Tenant\Auth;

use App\Enums\CustomerAuthMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Customer\EmailLoginRequest;
use App\Http\Requests\Tenant\Customer\RegisterRequest;
use App\Http\Resources\Tenant\CustomerResource;
use App\Services\Tenant\Customer\CustomerAuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAuthController extends Controller
{
    /**
     * Detect the auth method from the incoming request.
     *
     * Currently only EMAIL_PASSWORD is active. Future methods:
     *   - OTP    — Block 7: check for 'phone' key presence → return CustomerAuthMethod::OTP
     *   - GOOGLE — future: check for 'provider' === 'google' → return CustomerAuthMethod::GOOGLE
     *
     * Adding a new method requires only updating this method and registering
     * the corresponding handler in AppServiceProvider — no other changes needed.
     */
    private function detectMethod(Request $request): CustomerAuthMethod
    {
        return CustomerAuthMethod::EMAIL_PASSWORD;
    }

    /**
     * Authenticate a customer.
     *
     * POST /customer/auth/login
     */
    public function login(Request $request, CustomerAuthService $service): JsonResponse
    {
        $method = $this->detectMethod($request);

        // Validate the request according to the detected method.
        // When OTP is added, this match will resolve an OtpLoginRequest instead.
        $validated = match ($method) {
            CustomerAuthMethod::EMAIL_PASSWORD => $request->validate((new EmailLoginRequest())->rules()),
        };

        $result = $service->login($method, $validated);

        return ApiResponse::success(
            [
                'customer' => new CustomerResource($result['customer']),
                'token'    => $result['token'],
            ],
            'Logged in successfully.',
        );
    }

    /**
     * Register a new customer account.
     *
     * POST /customer/auth/register
     */
    public function register(RegisterRequest $request, CustomerAuthService $service): JsonResponse
    {
        $result = $service->register(CustomerAuthMethod::EMAIL_PASSWORD, $request->validated());

        return ApiResponse::success(
            [
                'customer' => new CustomerResource($result['customer']),
                'token'    => $result['token'],
            ],
            'Registered successfully.',
            201,
        );
    }

    /**
     * Revoke the current customer token.
     *
     * POST /customer/auth/logout  (auth:customer)
     */
    public function logout(Request $request, CustomerAuthService $service): JsonResponse
    {
        $service->logout($request->user('customer'));

        return ApiResponse::success(null, 'Logged out successfully.');
    }

    /**
     * Return the authenticated customer's profile.
     *
     * GET /customer/auth/me  (auth:customer)
     */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(
            new CustomerResource($request->user('customer')),
            'Profile fetched successfully.',
        );
    }
}
