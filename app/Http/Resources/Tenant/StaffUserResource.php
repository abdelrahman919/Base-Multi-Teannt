<?php

namespace App\Http\Resources\Tenant;

use App\Services\Impersonation\ImpersonationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Tenant\User */
class StaffUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'email'       => $this->email,
            'is_active'   => $this->is_active,
            'roles'       => $this->getRoleNames(),
            'permissions' => $this->getAllPermissions()->pluck('name')->values(),
            'last_login_at'  => $this->last_login_at?->toIso8601String(),
            'impersonating'  => $this->resolveImpersonatingField(),
        ];
    }

    /**
     * Resolve the `impersonating` field.
     *
     * Returns false for normal staff-session tokens.
     * Returns {id, name, type} when the current token is a staff-impersonation token,
     * so the frontend can display a banner ("You are acting as X — impersonated by Y").
     *
     * @return false|array{id: int, name: string, type: string}
     */
    private function resolveImpersonatingField(): bool|array
    {
        $token = $this->resource->currentAccessToken();

        // TransientToken is set by Sanctum's actingAs() in tests — has no name or id.
        // Checking for it prevents a TypeError on ->name access during test runs.
        if (! $token || $token instanceof \Laravel\Sanctum\TransientToken) {
            return false;
        }

        if ($token->name !== ImpersonationService::TOKEN_NAME) {
            return false;
        }

        $session = app(ImpersonationService::class)->getSessionByTokenId($token->id);

        if (! $session) {
            // Session record missing — should not happen in production, but degrade gracefully
            // rather than throwing. The token is still valid; only the audit context is missing.
            return false;
        }

        return [
            'id'   => $session['id'],
            'name' => $session['name'],
            'type' => $session['type'], // 'central_admin' or 'tenant_user'
        ];
    }
}
