<?php

namespace App\Providers;

use App\Models\Central\CentralAdmin;
use App\Models\Tenant\User as TenantUser;
use App\Services\Tenant\Customer\CustomerAuthService;
use App\Services\Tenant\Customer\Handlers\EmailPasswordAuthHandler;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind CustomerAuthService with all active auth handlers.
        // To add a new customer auth method, implement CustomerAuthHandlerInterface
        // and add it to this array — no other changes needed.
        $this->app->bind(CustomerAuthService::class, fn() => new CustomerAuthService([
            new EmailPasswordAuthHandler(),
            // new OtpAuthHandler(),    — Block 7
            // new SocialAuthHandler(), — future (Google, Apple, etc.)
        ]));
    }

    public function boot(): void
    {
        Gate::before(function ($user, string $ability): ?bool {
            // BYPASS 1: Central super admin — bypasses all Gate/Policy checks.
            //
            // Cross-context escalation is structurally impossible:
            // CentralAdmin tokens are stored in central_admin_personal_access_tokens
            // on the central DB and are never found in tenant personal_access_tokens
            // tables, so a CentralAdmin can never authenticate on a tenant route.
            if ($user instanceof CentralAdmin && $user->is_super_admin === true) {
                return true;
            }

            // BYPASS 2: Tenant super_tenant role — bypasses all Gate/Policy checks,
            // BUT ONLY when tenancy is initialized (request came through a tenant domain).
            //
            // The app('tenancy')->initialized check prevents a TenantUser token from
            // receiving a bypass on central routes where tenancy is never initialized.
            //
            // TODO(impersonation): When impersonation tokens are implemented, add:
            //   && $user->currentAccessToken()->name !== 'staff-impersonation'
            // to prevent privilege escalation when acting as a super_tenant user via
            // impersonation. A token holder should not inherit the bypass unless they
            // were explicitly granted super_tenant themselves.
            if (
                $user instanceof TenantUser
                && app('tenancy')->initialized
                && $user->hasRole('super_tenant')
            ) {
                return true;
            }

            // Returning null defers to the next Gate check / Policy.
            // Never return false here — that would hard-deny ALL abilities.
            return null;
        });
    }
}
