<?php

use App\Http\Controllers\HR\PenaltyController;
use App\Http\Controllers\HR\TrainingController;
use Illuminate\Support\Facades\Route;

// تُضمَّن داخل مجموعة hr في routes/web.php.
// العرض والترشيح بلا صلاحية هنا: متاحان لكل مدير له مرؤوسون، والفحص في TrainingController::viewer
Route::prefix('training')->name('training.')->controller(TrainingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{course}', 'show')->name('show')->whereNumber('course');
    Route::post('{course}/nominations', 'nominate')->name('nominate');
    Route::delete('nominations/{nomination}', 'withdraw')->name('withdraw');
    Route::middleware('can:hr.training.manage')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::put('{course}', 'update')->name('update')->whereNumber('course');
        Route::delete('{course}', 'destroy')->name('destroy')->whereNumber('course');
        Route::post('nominations/bulk-approve', 'bulkApprove')->name('bulk-approve');
        Route::post('nominations/bulk-reject', 'bulkReject')->name('bulk-reject');
        Route::post('nominations/{nomination}/approve', 'approve')->name('approve');
        Route::post('nominations/{nomination}/reject', 'reject')->name('reject');
    });
});

Route::prefix('penalties')->name('penalties.')->middleware('can:hr.penalties.view')->controller(PenaltyController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::middleware('can:hr.penalties.manage')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::delete('{penalty}', 'destroy')->name('destroy')->whereNumber('penalty');
        Route::post('types', 'storeType')->name('types.store');
        Route::put('types/{type}', 'updateType')->name('types.update');
        Route::delete('types/{type}', 'destroyType')->name('types.destroy');
    });
});
