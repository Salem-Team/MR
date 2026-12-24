<?php

use App\Http\Controllers\Platform\AuthController;
use App\Http\Controllers\Platform\SettingsController;
use App\Http\Controllers\Platform\TenantController;
use Illuminate\Support\Facades\Route;

/** Admin panel. Registered by PlatformServiceProvider on PLATFORM_ADMIN_DOMAIN only. */
Route::name('platform.')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(\App\Http\Middleware\Platform\RequirePlatformAdmin::class)->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('password', [AuthController::class, 'editPassword'])->name('password');
        Route::put('password', [AuthController::class, 'updatePassword']);

        // the shared sidebar treats "/" as the company dashboard, so the list has its own address
        Route::redirect('/', '/tenants');
        Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::get('tenants/create', [TenantController::class, 'create'])->name('tenants.create');
        Route::post('tenants', [TenantController::class, 'store'])->name('tenants.store');
        Route::get('tenants/{tenant}/edit', [TenantController::class, 'edit'])->name('tenants.edit');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        // POST, because PHP does not parse a multipart body (the logo) on PUT
        Route::post('tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
        Route::post('tenants/{tenant}/renew', [TenantController::class, 'renew'])->name('tenants.renew');
        Route::post('tenants/{tenant}/status', [TenantController::class, 'status'])->name('tenants.status');
        Route::post('tenants/{tenant}/retry', [TenantController::class, 'retry'])->name('tenants.retry');
    });

    // the frontend's connection check
    Route::get('ping', fn () => response()->noContent());

    // Nothing of the company app may answer on this host.
    Route::any('{any}', fn () => abort(404))->where('any', '.*');
});
