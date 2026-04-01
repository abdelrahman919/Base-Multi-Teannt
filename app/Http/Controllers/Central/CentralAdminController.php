<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\Auth\LoginRequest;
use App\Http\Resources\Central\CentralAdminResource;
use App\Services\Central\CentralAuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CentralAdminController extends Controller
{
    /**
     * Authenticate a central admin and issue a Sanctum token.
     *
     * POST /central/auth/login
     */
    public function login(LoginRequest $request, CentralAuthService $service): JsonResponse
    {
        $result = $service->login($request->validated());

        return ApiResponse::success(
            [
                'admin' => new CentralAdminResource($result['admin']),
                'token' => $result['token'],
            ],
            __('app.auth.logged_in'),
        );
    }

    /**
     * Revoke the current admin token.
     *
     * POST /central/auth/logout  (auth:central)
     */
    public function logout(Request $request, CentralAuthService $service): JsonResponse
    {
        $service->logout($request->user('central'));

        return ApiResponse::success(null, __('app.auth.logged_out'));
    }

    /**
     * Return the authenticated central admin's profile.
     *
     * GET /central/auth/me  (auth:central)
     */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(
            new CentralAdminResource($request->user('central')),
            __('app.auth.admin_fetched'),
        );
    }
}
