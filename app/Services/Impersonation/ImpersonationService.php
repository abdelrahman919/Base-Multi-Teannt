<?php

namespace App\Services\Impersonation;

use App\Events\Impersonation\ImpersonationStarted;
use App\Events\Impersonation\ImpersonationStopped;
use App\Models\Central\CentralAdmin;
use App\Models\Central\Tenant;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\DB;

class ImpersonationService
{
    public const TOKEN_NAME      = 'staff-impersonation';
    public const TOKEN_TTL_HOURS = 2;
    public const TYPE_CENTRAL    = 'central_admin';
    public const TYPE_TENANT     = 'tenant_user';

    // -------------------------------------------------------------------------
    // Public — Central Admin Path (cross-DB)
    // -------------------------------------------------------------------------

    /**
     * Central admin initiates impersonation of a tenant staff user.
     *
     * Handles the full tenancy lifecycle: the central route has no active tenancy,
     * so this method initializes it, acts, then ends it before returning.
     *
     * @return array{token: string, session_id: int}
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException  404 / 403 / 422
     */
    public function impersonateAsCentralAdmin(
        CentralAdmin $admin,
        string $tenantId,
        int $userId,
    ): array {
        // Load tenant from central DB — must exist before we can initialize tenancy.
        $tenant = Tenant::findOrFail($tenantId);

        tenancy()->initialize($tenant);

        try {
            $target = User::findOrFail($userId);

            $this->assertImpersonationAllowed($admin->id, self::TYPE_CENTRAL, $target);

            $newToken = $target->createToken(
                self::TOKEN_NAME,
                ['*'],
                now()->addHours(self::TOKEN_TTL_HOURS),
            );

            try {
                $sessionId = $this->writeSessionRecord(
                    impersonatorId:   $admin->id,
                    impersonatorType: self::TYPE_CENTRAL,
                    tenantId:         $tenantId,
                    target:           $target,
                    tokenId:          $newToken->accessToken->id,
                );
            } catch (\Throwable $e) {
                // Compensate: delete the token so no orphaned token exists without an audit record.
                $newToken->accessToken->delete();
                throw $e;
            }
        } finally {
            // Always revert tenancy, even if an exception was thrown above.
            tenancy()->end();
        }

        // Fire event after tenancy is ended — the listener re-initializes as needed.
        event(new ImpersonationStarted($admin->id, self::TYPE_CENTRAL, $target, $tenantId));

        return [
            'token'      => $newToken->plainTextToken,
            'session_id' => $sessionId,
        ];
    }

    // -------------------------------------------------------------------------
    // Public — Tenant Admin Path (same-DB)
    // -------------------------------------------------------------------------

    /**
     * Tenant admin initiates impersonation of another staff user within the same tenant.
     *
     * Tenancy is already initialized by InitializeTenancyByDomain middleware — no
     * lifecycle management needed here. Both users are in the active tenant DB.
     *
     * @return array{token: string, session_id: int}
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException  404 / 403 / 422
     */
    public function impersonateAsTenantAdmin(
        User $initiator,
        int $targetUserId,
    ): array {
        // Prevent chained impersonation: the initiator must not be holding an
        // impersonation token themselves.
        if ($initiator->currentAccessToken()->name === self::TOKEN_NAME) {
            abort(422, __('app.impersonation.chained_not_allowed'));
        }

        $target = User::findOrFail($targetUserId);

        $this->assertImpersonationAllowed($initiator->id, self::TYPE_TENANT, $target);

        $newToken = $target->createToken(
            self::TOKEN_NAME,
            ['*'],
            now()->addHours(self::TOKEN_TTL_HOURS),
        );

        try {
            $sessionId = $this->writeSessionRecord(
                impersonatorId:   $initiator->id,
                impersonatorType: self::TYPE_TENANT,
                tenantId:         tenant('id'),
                target:           $target,
                tokenId:          $newToken->accessToken->id,
            );
        } catch (\Throwable $e) {
            $newToken->accessToken->delete();
            throw $e;
        }

        event(new ImpersonationStarted($initiator->id, self::TYPE_TENANT, $target, tenant('id')));

        return [
            'token'      => $newToken->plainTextToken,
            'session_id' => $sessionId,
        ];
    }

    // -------------------------------------------------------------------------
    // Public — Stop
    // -------------------------------------------------------------------------

    /**
     * Stop an active impersonation session by revoking the bearer's current token.
     *
     * The token deletion is the security-critical action and happens first.
     * If the audit record update fails afterward, the token is already gone —
     * the security outcome is correct. The cleanup Artisan command reconciles
     * sessions where ended_at is null but the token no longer exists.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException  422 if not an impersonation token
     */
    public function stopImpersonation(User $user): void
    {
        if ($user->currentAccessToken()->name !== self::TOKEN_NAME) {
            abort(422, __('app.impersonation.no_active_session'));
        }

        $tokenId = $user->currentAccessToken()->id;

        // Delete the token first — this is the security action.
        $user->currentAccessToken()->delete();

        // Record the end. If this fails the token is already gone — acceptable.
        $this->closeSessionRecord($tokenId, 'manually_ended');

        event(new ImpersonationStopped($tokenId, tenant('id')));
    }

    // -------------------------------------------------------------------------
    // Public — Lookup (used by StaffUserResource)
    // -------------------------------------------------------------------------

    /**
     * Look up an active impersonation session by tenant token ID.
     *
     * Called by StaffUserResource to populate the `impersonating` field on
     * GET /auth/me. Tenancy must already be initialized when this method is
     * called (which is always the case on tenant routes).
     *
     * @return array{id: int, name: string, type: string}|null
     */
    public function getSessionByTokenId(int $tokenId): ?array
    {
        $row = DB::connection('central')
            ->table('impersonation_sessions')
            ->where('token_id', $tokenId)
            ->whereNull('ended_at')
            ->first(['impersonator_id', 'impersonator_type']);

        if (! $row) {
            return null;
        }

        $name = $this->resolveImpersonatorName($row->impersonator_id, $row->impersonator_type);

        return [
            'id'   => $row->impersonator_id,
            'name' => $name,
            'type' => $row->impersonator_type,
        ];
    }

    // -------------------------------------------------------------------------
    // Private — Guards
    // -------------------------------------------------------------------------

    /**
     * Enforce all safety invariants shared between both impersonation paths.
     *
     * Order matters: self-check first (cheapest), then role check (in-memory after
     * Spatie cache warm), then DB audit query (most expensive) last.
     */
    private function assertImpersonationAllowed(
        int $initiatorId,
        string $initiatorType,
        User $target,
    ): void {
        // 1. No self-impersonation on the tenant path.
        //    For central path: structurally impossible (different ID spaces), but
        //    checked anyway for documentation clarity.
        if ($initiatorType === self::TYPE_TENANT && $initiatorId === $target->id) {
            abort(422, __('app.impersonation.self_not_allowed'));
        }

        // 2. No upward escalation — cannot impersonate a super_tenant user.
        if ($target->hasRole('super_tenant')) {
            abort(403, __('app.impersonation.super_tenant_not_allowed'));
        }

        // 3. No double-impersonation — target must not already be in an open session.
        $alreadyBeingImpersonated = DB::connection('central')
            ->table('impersonation_sessions')
            ->where('impersonated_user_id', $target->id)
            ->whereNull('ended_at')
            ->exists();

        if ($alreadyBeingImpersonated) {
            abort(422, __('app.impersonation.already_being_impersonated'));
        }
    }

    // -------------------------------------------------------------------------
    // Private — Audit Record Writes
    // -------------------------------------------------------------------------

    /**
     * Insert a new row into impersonation_sessions on the central DB.
     * Returns the new record's ID.
     */
    private function writeSessionRecord(
        int $impersonatorId,
        string $impersonatorType,
        string $tenantId,
        User $target,
        int $tokenId,
    ): int {
        return DB::connection('central')
            ->table('impersonation_sessions')
            ->insertGetId([
                'impersonator_id'         => $impersonatorId,
                'impersonator_type'       => $impersonatorType,
                'tenant_id'               => $tenantId,
                'impersonated_user_id'    => $target->id,
                'impersonated_user_name'  => $target->name,
                'impersonated_user_email' => $target->email,
                'token_id'                => $tokenId,
                'started_at'              => now(),
                'created_at'              => now(),
                'updated_at'              => now(),
            ]);
    }

    /**
     * Mark an impersonation session as ended.
     */
    private function closeSessionRecord(int $tokenId, string $endReason): void
    {
        DB::connection('central')
            ->table('impersonation_sessions')
            ->where('token_id', $tokenId)
            ->whereNull('ended_at')
            ->update([
                'ended_at'   => now(),
                'end_reason' => $endReason,
                'updated_at' => now(),
            ]);
    }

    // -------------------------------------------------------------------------
    // Private — Helpers
    // -------------------------------------------------------------------------

    /**
     * Resolve a human-readable name for the impersonator.
     * Central admins are on the central DB; tenant users are on the active tenant DB.
     */
    private function resolveImpersonatorName(int $impersonatorId, string $impersonatorType): string
    {
        if ($impersonatorType === self::TYPE_CENTRAL) {
            $row = DB::connection('central')
                ->table('central_admins')
                ->where('id', $impersonatorId)
                ->value('name');

            return $row ?? 'Unknown Admin';
        }

        // Tenant user — tenancy must be initialized (always true on tenant routes).
        $row = DB::table('users')
            ->where('id', $impersonatorId)
            ->value('name');

        return $row ?? 'Unknown User';
    }
}
