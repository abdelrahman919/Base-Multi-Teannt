<?php

namespace App\Http\Controllers\Tenant\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\Auth\LoginRequest;
use App\Http\Resources\Tenant\StaffUserResource;
use App\Services\Tenant\StaffAuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    /**
     * Authenticate a tenant staff user and issue a Sanctum token.
     *
     * POST /auth/login
     */
    public function login(LoginRequest $request, StaffAuthService $service): JsonResponse
    {
        $result = $service->login($request->validated());

        return ApiResponse::success(
            [
                'user'  => new StaffUserResource($result['user']),
                'token' => $result['token'],
            ],
            'Logged in successfully.',
        );
    }

    /**
     * Revoke the current staff token.
     *
     * POST /auth/logout  (auth:staff)
     */
    public function logout(Request $request, StaffAuthService $service): JsonResponse
    {
        $service->logout($request->user('staff'));

        return ApiResponse::success(null, 'Logged out successfully.');
    }

    /**
     * Return the authenticated staff user's profile with roles and permissions.
     *
     * GET /auth/me  (auth:staff)
     */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(
            new StaffUserResource($request->user('staff')),
            'User fetched successfully.',
        );
    }
}
