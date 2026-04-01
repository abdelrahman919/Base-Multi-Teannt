<?php

use App\Http\Controllers\Tenant\Auth\AuthController;
use App\Http\Controllers\Tenant\Auth\CustomerAuthController;
use App\Http\Controllers\Tenant\ImpersonationController as TenantImpersonationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| These routes are only accessible on tenant domains. The
| InitializeTenancyByDomain middleware (registered in bootstrap/app.php)
| runs before any route here, switching the DB connection to the tenant's
| own database and clearing the spatie permission cache.
|
| Guards:
|   auth:staff    — Tenant\User (email + password, Sanctum token)
|   auth:customer — Tenant\Customer (email+password now; OTP in Block 7)
|
*/

// ---------------------------------------------------------------------------
// Staff auth (no guard — these issue the token)
// ---------------------------------------------------------------------------
Route::prefix('auth')->group(function (): void {
    Route::post('login',  [AuthController::class, 'login'])->name('staff.auth.login');
    Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:staff')->name('staff.auth.logout');
    Route::get('me',      [AuthController::class, 'me'])->middleware('auth:staff')->name('staff.auth.me');
});

// ---------------------------------------------------------------------------
// Customer auth (email+password active; OTP wired in Block 7 without
// touching these route definitions or the CustomerAuthController)
// ---------------------------------------------------------------------------
Route::prefix('customer/auth')->group(function (): void {
    Route::post('login',    [CustomerAuthController::class, 'login'])->name('customer.auth.login');
    Route::post('register', [CustomerAuthController::class, 'register'])->name('customer.auth.register');
    Route::post('logout',   [CustomerAuthController::class, 'logout'])->middleware('auth:customer')->name('customer.auth.logout');
    Route::get('me',        [CustomerAuthController::class, 'me'])->middleware('auth:customer')->name('customer.auth.me');
});

// ---------------------------------------------------------------------------
// Staff protected routes
// ---------------------------------------------------------------------------
Route::prefix('staff')->middleware('auth:staff')->group(function (): void {
    // All tenant staff management routes go here.
    // Role-gated sub-groups will be added as features are built.
    Route::get('/', fn () => response()->json(['message' => 'staff area stub']))->name('staff.index');

    // ---------------------------------------------------------------------------
    // Impersonation
    // ---------------------------------------------------------------------------

    // Stop — declared before {userId} group to avoid any routing ambiguity.
    // The bearer of a staff-impersonation token calls this to end the session.
    Route::post('impersonation/stop', [TenantImpersonationController::class, 'stop'])
        ->name('staff.impersonation.stop');

    // Start — tenant_admin role required.
    Route::middleware('role:tenant_admin')->group(function (): void {
        Route::post('users/{userId}/impersonate', [TenantImpersonationController::class, 'impersonate'])
            ->name('staff.impersonation.start');
    });
});

// ---------------------------------------------------------------------------
// Guest / customer OTP flows (no guard) — implemented in Block 7
// ---------------------------------------------------------------------------
Route::prefix('guest')->group(function (): void {
    Route::post('otp/request', fn () => response()->json(['message' => 'otp request stub']))->name('customer.otp.request');
    Route::post('otp/verify',  fn () => response()->json(['message' => 'otp verify stub']))->name('customer.otp.verify');
});

// ---------------------------------------------------------------------------
// Customer protected routes
// ---------------------------------------------------------------------------
Route::middleware('auth:customer')->group(function (): void {
    Route::get('bookings', fn () => response()->json(['message' => 'customer bookings stub']))->name('customer.bookings');
    Route::get('profile',  fn () => response()->json(['message' => 'customer profile stub']))->name('customer.profile');
});
