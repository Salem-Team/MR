<?php

use App\Http\Controllers\HR\WorkSiteController;
use Illuminate\Support\Facades\Route;

// تُضمَّن داخل مجموعة hr في routes/web.php. من يعدّل الموظف هو من يحدد موقعه، فالصلاحية واحدة
Route::post('work-sites/daily', [WorkSiteController::class, 'storeDaily'])->middleware('can:hr.employees.edit');
Route::delete('work-sites/daily/{dailyWorkSite}', [WorkSiteController::class, 'destroyDaily'])->middleware('can:hr.employees.edit');
Route::resource('work-sites', WorkSiteController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:hr.employees.edit');
