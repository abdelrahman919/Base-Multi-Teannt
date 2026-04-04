<?php

use App\Http\Controllers\Central\CentralAdminController;
use App\Http\Controllers\Central\ImpersonationController as CentralImpersonationController;
use App\Http\Controllers\Central\TenantController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central API Routes
|--------------------------------------------------------------------------
|
| These routes are only accessible on central domains (admin.platform.com,
| localhost, 127.0.0.1 — see config/tenancy.php central_domains).
|
| No tenancy bootstrapping happens here — these routes always hit the
| central DB and use the `central` guard exclusively.
|
| Guard: auth:central — CentralAdmin (email + password, Sanctum token)
|
*/

foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)->prefix('central')->group(function () {

        // -------------------------------------------------------------------------
        // Central admin auth (no guard — these issue the token)
        // -------------------------------------------------------------------------
        Route::prefix('auth')->group(function (): void {
            Route::post('login',  [CentralAdminController::class, 'login'])->name('central.auth.login');
            Route::post('logout', [CentralAdminController::class, 'logout'])->middleware('auth:central')->name('central.auth.logout');
            Route::get('me',      [CentralAdminController::class, 'me'])->middleware('auth:central')->name('central.auth.me');
        });

        // -------------------------------------------------------------------------
        // Central management routes (all require auth:central)
        // -------------------------------------------------------------------------
        Route::middleware('auth:central')->group(function (): void {
            // Tenant provisioning, subscription management, platform settings, etc.
            // All central management routes go here as features are built (Blocks 2, 3, 13).
            Route::get('dashboard', fn () => response()->json(['message' => 'central dashboard stub']))->name('central.dashboard');

            // Tenant management
            // Route::post('tenants', [TenantController::class, 'store'])->name('central.tenants.store');
            Route::prefix('tenants')->group(function (): void {
                Route::post('/', [TenantController::class, 'store'])->name('central.tenants.store');
                Route::delete('/{tenant}', [TenantController::class, 'delete'])->name('central.tenants.delete');
            });

            // Impersonation — central admin impersonates a tenant staff user
            Route::post(
                'tenants/{tenantId}/users/{userId}/impersonate',
                [CentralImpersonationController::class, 'impersonate'],
            )->name('central.impersonation.start');
        });

    });

}
