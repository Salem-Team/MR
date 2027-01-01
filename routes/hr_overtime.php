<?php

use App\Http\Controllers\HR\OvertimeController;
use Illuminate\Support\Facades\Route;

Route::prefix('overtime')->name('overtime.')->middleware('can:hr.overtime.view')
    ->controller(OvertimeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('generate', 'generate')->name('generate')->middleware('can:hr.overtime.approve');
        Route::post('bulk-approve', 'bulkApprove')->name('bulk-approve');
        Route::post('bulk-reject', 'bulkReject')->name('bulk-reject');
        Route::post('{overtime}/manager-approve', 'managerApprove')->name('manager-approve');
        Route::post('{overtime}/manager-reject', 'managerReject')->name('manager-reject');
        Route::post('{overtime}/approve', 'approve')->name('approve')->middleware('can:hr.overtime.approve');
        Route::post('{overtime}/reject', 'reject')->name('reject')->middleware('can:hr.overtime.approve');
    });
