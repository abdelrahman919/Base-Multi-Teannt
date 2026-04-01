<?php

namespace App\Listeners\Auth;

use App\Events\Auth\CustomerLoggedIn;
use App\Events\Auth\CustomerLoggedOut;
use App\Events\Auth\CustomerLoginFailed;
use App\Events\Auth\CustomerRegistered;
use App\Events\Auth\UserLoggedIn;
use App\Events\Auth\UserLoggedOut;
use App\Events\Auth\UserLoginFailed;
use Illuminate\Support\Facades\DB;

class WriteAuthAuditLog
{
    /**
     * Handle all auth events by writing an immutable row to auth_audit_logs.
     *
     * This listener is registered for 7 event types (see bootstrap/app.php).
     * Tenancy is always initialized when these events fire — they originate from
     * tenant-context services (StaffAuthService, CustomerAuthService).
     *
     * Failures are swallowed and logged to the application error log.
     * An audit write failure must never surface as a user-facing error.
     */
    public function handle(
        UserLoggedIn|UserLoggedOut|UserLoginFailed|
        CustomerLoggedIn|CustomerLoggedOut|CustomerLoginFailed|CustomerRegistered $event,
    ): void {
        try {
            DB::table('auth_audit_logs')->insert($this->buildRow($event));
        } catch (\Throwable $e) {
            logger()->error('auth_audit_log write failed', [
                'event' => get_class($event),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function buildRow(object $event): array
    {
        return match (true) {
            $event instanceof UserLoggedIn => [
                'event'       => 'login',
                'actor_type'  => 'staff_user',
                'actor_id'    => $event->user->id,
                'actor_email' => $event->user->email,
                'ip_address'  => $event->ip,
                'user_agent'  => $event->userAgent,
                'metadata'    => null,
                'created_at'  => now(),
            ],
            $event instanceof UserLoggedOut => [
                'event'       => 'logout',
                'actor_type'  => 'staff_user',
                'actor_id'    => $event->user->id,
                'actor_email' => $event->user->email,
                'ip_address'  => $event->ip,
                'user_agent'  => $event->userAgent,
                'metadata'    => null,
                'created_at'  => now(),
            ],
            $event instanceof UserLoginFailed => [
                'event'       => 'login_failed',
                'actor_type'  => 'staff_user',
                'actor_id'    => null,        // unknown — login failed before resolving user
                'actor_email' => $event->email,
                'ip_address'  => $event->ip,
                'user_agent'  => $event->userAgent,
                'metadata'    => null,
                'created_at'  => now(),
            ],
            $event instanceof CustomerLoggedIn => [
                'event'       => 'login',
                'actor_type'  => 'customer',
                'actor_id'    => $event->customer->id,
                'actor_email' => $event->customer->email,
                'ip_address'  => $event->ip,
                'user_agent'  => $event->userAgent,
                'metadata'    => null,
                'created_at'  => now(),
            ],
            $event instanceof CustomerLoggedOut => [
                'event'       => 'logout',
                'actor_type'  => 'customer',
                'actor_id'    => $event->customer->id,
                'actor_email' => $event->customer->email,
                'ip_address'  => $event->ip,
                'user_agent'  => $event->userAgent,
                'metadata'    => null,
                'created_at'  => now(),
            ],
            $event instanceof CustomerLoginFailed => [
                'event'       => 'login_failed',
                'actor_type'  => 'customer',
                'actor_id'    => null,
                'actor_email' => $event->email,
                'ip_address'  => $event->ip,
                'user_agent'  => $event->userAgent,
                'metadata'    => null,
                'created_at'  => now(),
            ],
            $event instanceof CustomerRegistered => [
                'event'       => 'register',
                'actor_type'  => 'customer',
                'actor_id'    => $event->customer->id,
                'actor_email' => $event->customer->email,
                'ip_address'  => $event->ip,
                'user_agent'  => $event->userAgent,
                'metadata'    => null,
                'created_at'  => now(),
            ],
        };
    }
}
