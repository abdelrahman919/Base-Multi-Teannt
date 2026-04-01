<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\ImpersonateTenantUserRequest;
use App\Services\Impersonation\ImpersonationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ImpersonationController extends Controller
{
    /**
     * Central admin impersonates a tenant staff user.
     *
     * POST /central/tenants/{tenantId}/users/{userId}/impersonate  (auth:central)
     *
     * Returns a time-limited 'staff-impersonation' Sanctum token valid for 2 hours.
     * The client uses this token on the tenant's subdomain with the auth:staff guard.
     */
    public function impersonate(
        ImpersonateTenantUserRequest $request,
        string $tenantId,
        int $userId,
        ImpersonationService $service,
    ): JsonResponse {
        $result = $service->impersonateAsCentralAdmin(
            $request->user('central'),
            $tenantId,
            $userId,
        );

        return ApiResponse::success(
            [
                'token'      => $result['token'],
                'session_id' => $result['session_id'],
                'expires_in' => ImpersonationService::TOKEN_TTL_HOURS * 3600,
            ],
            __('app.impersonation.started'),
            201,
        );
    }
}
