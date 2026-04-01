<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ImpersonateStaffUserRequest;
use App\Services\Impersonation\ImpersonationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    /**
     * Tenant admin impersonates another staff user within their own tenant.
     *
     * POST /staff/users/{userId}/impersonate  (auth:staff + role:tenant_admin)
     *
     * Returns a time-limited 'staff-impersonation' Sanctum token valid for 2 hours.
     * The client swaps their current token for this one to act as the target user.
     */
    public function impersonate(
        ImpersonateStaffUserRequest $request,
        int $userId,
        ImpersonationService $service,
    ): JsonResponse {
        $result = $service->impersonateAsTenantAdmin(
            $request->user('staff'),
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

    /**
     * Stop the current impersonation session by revoking the bearer's token.
     *
     * POST /staff/impersonation/stop  (auth:staff)
     *
     * The 'staff-impersonation' token IS a valid auth:staff token, so the guard
     * resolves it normally. The service verifies the token name before acting.
     * After this call the token is revoked and the client must use their original
     * staff-session token to continue.
     */
    public function stop(
        Request $request,
        ImpersonationService $service,
    ): JsonResponse {
        $service->stopImpersonation($request->user('staff'));

        return ApiResponse::success(null, __('app.impersonation.ended'));
    }
}
