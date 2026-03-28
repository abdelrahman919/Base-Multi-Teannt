<?php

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
|   auth:customer — Tenant\Customer (OTP only, Sanctum token)
|
*/

// ---------------------------------------------------------------------------
// Staff auth (no guard — these issue the token)
// ---------------------------------------------------------------------------
Route::prefix('auth')->group(function (): void {
    Route::post('login', fn () => response()->json(['message' => 'staff login stub']))->name('staff.auth.login');
    Route::post('logout', fn () => response()->json(['message' => 'staff logout stub']))->middleware('auth:staff')->name('staff.auth.logout');
    Route::get('me', fn () => response()->json(['message' => 'staff me stub']))->middleware('auth:staff')->name('staff.auth.me');
});

// ---------------------------------------------------------------------------
// Staff protected routes
// ---------------------------------------------------------------------------
Route::prefix('staff')->middleware('auth:staff')->group(function (): void {
    // All tenant staff management routes go here.
    // Role-gated sub-groups will be added as features are built.
    // Example: Route::middleware('role:tenant_admin')->group(...)
    Route::get('/', fn () => response()->json(['message' => 'staff area stub']))->name('staff.index');
});

// ---------------------------------------------------------------------------
// Guest / customer OTP flows (no guard)
// ---------------------------------------------------------------------------
Route::prefix('guest')->group(function (): void {
    Route::post('otp/request', fn () => response()->json(['message' => 'otp request stub']))->name('customer.otp.request');
    Route::post('otp/verify', fn () => response()->json(['message' => 'otp verify stub']))->name('customer.otp.verify');
});

// ---------------------------------------------------------------------------
// Customer protected routes
// ---------------------------------------------------------------------------
Route::middleware('auth:customer')->group(function (): void {
    Route::get('bookings', fn () => response()->json(['message' => 'customer bookings stub']))->name('customer.bookings');
    Route::get('profile', fn () => response()->json(['message' => 'customer profile stub']))->name('customer.profile');
});
