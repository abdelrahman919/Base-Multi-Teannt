<?php

namespace App\Listeners\Impersonation;

use App\Events\Impersonation\ImpersonationStarted;
use App\Events\Impersonation\ImpersonationStopped;
use App\Models\Central\Tenant;
use Illuminate\Support\Facades\DB;

class WriteTenantImpersonationLog
{
    /**
     * Write an impersonation_start or impersonation_stop row to the tenant's
     * auth_audit_logs table.
     *
     * Tenancy context:
     * - ImpersonationStarted from the CENTRAL path fires after tenancy()->end().
     *   The listener must re-initialize tenancy using $event->tenantId.
     * - ImpersonationStarted from the TENANT path fires while tenancy is already
     *   active — no lifecycle management needed.
     * - ImpersonationStopped always fires from a tenant route (auth:staff guard),
     *   so tenancy is always active.
     *
     * Failures are swallowed to the application error log.
     * An audit write failure must never surface as a user-facing error.
     */
    public function handle(ImpersonationStarted|ImpersonationStopped $event): void
    {
        try {
            if ($event instanceof ImpersonationStarted) {
                $this->handleStarted($event);
            } else {
                $this->handleStopped($event);
            }
        } catch (\Throwable $e) {
            logger()->error('impersonation_audit_log write failed', [
                'event' => get_class($event),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function handleStarted(ImpersonationStarted $event): void
    {
        $initialized = false;

        if (! app('tenancy')->initialized) {
            $tenant = Tenant::find($event->tenantId);

            if (! $tenant) {
                return;
            }

            tenancy()->initialize($tenant);
            $initialized = true;
        }

        try {
            DB::table('auth_audit_logs')->insert([
                'event'       => 'impersonation_start',
                'actor_type'  => 'staff_user',
                'actor_id'    => $event->target->id,
                'actor_email' => $event->target->email,
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent() ?? '',
                'metadata'    => json_encode([
                    'impersonator_id'   => $event->impersonatorId,
                    'impersonator_type' => $event->impersonatorType,
                ]),
                'created_at'  => now(),
            ]);
        } finally {
            if ($initialized) {
                tenancy()->end();
            }
        }
    }

    private function handleStopped(ImpersonationStopped $event): void
    {
        // Tenancy is always active when stop fires (auth:staff route).
        // If somehow it is not, initialize it.
        $initialized = false;

        if (! app('tenancy')->initialized) {
            $tenant = Tenant::find($event->tenantId);

            if (! $tenant) {
                return;
            }

            tenancy()->initialize($tenant);
            $initialized = true;
        }

        try {
            DB::table('auth_audit_logs')->insert([
                'event'       => 'impersonation_stop',
                'actor_type'  => 'staff_user',
                'actor_id'    => null,   // user is no longer resolvable after token deletion
                'actor_email' => null,
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent() ?? '',
                'metadata'    => json_encode(['token_id' => $event->tokenId]),
                'created_at'  => now(),
            ]);
        } finally {
            if ($initialized) {
                tenancy()->end();
            }
        }
    }
}
