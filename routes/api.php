<?php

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

Route::prefix('central')->group(function (): void {

    // ---------------------------------------------------------------------------
    // Central admin auth (no guard — these issue the token)
    // ---------------------------------------------------------------------------
    Route::prefix('auth')->group(function (): void {
        Route::post('login', fn () => response()->json(['message' => 'central admin login stub']))->name('central.auth.login');
        Route::post('logout', fn () => response()->json(['message' => 'central admin logout stub']))->middleware('auth:central')->name('central.auth.logout');
        Route::get('me', fn () => response()->json(['message' => 'central admin me stub']))->middleware('auth:central')->name('central.auth.me');
    });

    // ---------------------------------------------------------------------------
    // Central management routes (all require auth:central)
    // ---------------------------------------------------------------------------
    Route::middleware('auth:central')->group(function (): void {
        // Tenant provisioning, subscription management, platform settings, etc.
        // All central management routes go here as features are built.
        Route::get('dashboard', fn () => response()->json(['message' => 'central dashboard stub']))->name('central.dashboard');
    });

});
