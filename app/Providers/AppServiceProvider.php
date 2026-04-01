<?php

namespace App\Providers;

use App\Models\Central\CentralAdmin;
use App\Models\MultiGuardPersonalAccessToken;
use App\Models\Tenant\User as TenantUser;
use App\Services\Impersonation\ImpersonationService;
use App\Services\Tenant\Customer\CustomerAuthService;
use App\Services\Tenant\Customer\Handlers\EmailPasswordAuthHandler;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Tell Sanctum to use our multi-guard token model so that findToken()
        // searches both the central DB (CentralAdmin) and tenant DB (staff/customer).
        Sanctum::usePersonalAccessTokenModel(MultiGuardPersonalAccessToken::class);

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
        Event::listen(\App\Events\Auth\UserLoggedIn::class,        \App\Listeners\Auth\WriteAuthAuditLog::class);
        Event::listen(\App\Events\Auth\UserLoggedOut::class,       \App\Listeners\Auth\WriteAuthAuditLog::class);
        Event::listen(\App\Events\Auth\UserLoginFailed::class,     \App\Listeners\Auth\WriteAuthAuditLog::class);
        Event::listen(\App\Events\Auth\CustomerLoggedIn::class,    \App\Listeners\Auth\WriteAuthAuditLog::class);
        Event::listen(\App\Events\Auth\CustomerLoggedOut::class,   \App\Listeners\Auth\WriteAuthAuditLog::class);
        Event::listen(\App\Events\Auth\CustomerLoginFailed::class, \App\Listeners\Auth\WriteAuthAuditLog::class);
        Event::listen(\App\Events\Auth\CustomerRegistered::class,  \App\Listeners\Auth\WriteAuthAuditLog::class);
        Event::listen(\App\Events\Impersonation\ImpersonationStarted::class, \App\Listeners\Impersonation\WriteTenantImpersonationLog::class);
        Event::listen(\App\Events\Impersonation\ImpersonationStopped::class, \App\Listeners\Impersonation\WriteTenantImpersonationLog::class);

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
            // BUT ONLY when tenancy is initialized (request came through a tenant domain)
            // AND the current token is a normal staff session (not an impersonation token).
            //
            // The app('tenancy')->initialized check prevents a TenantUser token from
            // receiving a bypass on central routes where tenancy is never initialized.
            //
            // The TOKEN_NAME check prevents privilege escalation: if someone impersonates
            // a super_tenant user, the impersonator must not inherit the Gate bypass —
            // they should be bound by the impersonated user's Spatie permissions only.
            if (
                $user instanceof TenantUser
                && app('tenancy')->initialized
                && $user->hasRole('super_tenant')
                && $user->currentAccessToken()->name !== ImpersonationService::TOKEN_NAME
            ) {
                return true;
            }

            // Returning null defers to the next Gate check / Policy.
            // Never return false here — that would hard-deny ALL abilities.
            return null;
        });
    }
}
