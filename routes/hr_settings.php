<?php

use App\Http\Controllers\HR\HrSettingsController;
use App\Http\Controllers\HR\LeaveTypeController;
use Illuminate\Support\Facades\Route;

// تُضمَّن داخل مجموعة hr في routes/web.php
Route::get('settings', [HrSettingsController::class, 'index'])->name('settings')->middleware('ensure.user.active');

Route::prefix('leave-types')->name('leave-types.')->middleware(['ensure.user.active', 'can:settings.system.view'])->group(function () {
    Route::get('/', [LeaveTypeController::class, 'index'])->name('index');
    Route::post('/', [LeaveTypeController::class, 'store'])->name('store')->middleware('can:settings.system.edit');
    Route::put('{leaveType}', [LeaveTypeController::class, 'update'])->name('update')->middleware('can:settings.system.edit')->whereNumber('leaveType');
});
