<?php

use App\Http\Controllers\HR\InsuranceController;
use Illuminate\Support\Facades\Route;

Route::get('insurance', [InsuranceController::class, 'index'])
    ->name('insurance.index')->middleware(['ensure.user.active', 'can:hr.employees.view']);

Route::middleware(['ensure.user.active', 'can:settings.system.view'])->group(function () {
    Route::get('insurance-plans', [InsuranceController::class, 'plans'])->name('insurance-plans.index');
    Route::post('insurance-plans', [InsuranceController::class, 'storePlan'])->name('insurance-plans.store')->middleware('can:settings.system.edit');
    Route::put('insurance-plans/{plan}', [InsuranceController::class, 'updatePlan'])->name('insurance-plans.update')->middleware('can:settings.system.edit');
    Route::delete('insurance-plans/{plan}', [InsuranceController::class, 'destroyPlan'])->name('insurance-plans.destroy')->middleware('can:settings.system.edit');
});
