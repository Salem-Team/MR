<?php

use App\Http\Controllers\Finance\FinanceSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('finance/settings', [FinanceSettingsController::class, 'index'])
    ->name('finance.settings')->middleware(['auth:web', 'ensure.user.active']);
