<?php

use App\Http\Controllers\HR\SalaryAdjustmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('salary-adjustments')->name('salary-adjustments.')->middleware('can:hr.salary_adjustment.view')
    ->controller(SalaryAdjustmentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store')->middleware('can:hr.salary_adjustment.create');
        Route::post('{adjustment}/manager-approve', 'managerApprove')->name('manager-approve');
        Route::post('{adjustment}/manager-reject', 'managerReject')->name('manager-reject');
        Route::post('{adjustment}/approve', 'approve')->name('approve')->middleware('can:hr.salary_adjustment.approve');
        Route::post('{adjustment}/reject', 'reject')->name('reject')->middleware('can:hr.salary_adjustment.approve');
    });
