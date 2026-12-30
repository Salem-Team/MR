<?php

use App\Http\Controllers\HR\JobApplicantController;
use App\Http\Controllers\HR\JobOpeningController;
use Illuminate\Support\Facades\Route;

// تُضمَّن داخل مجموعة hr في routes/web.php
Route::prefix('recruitment')->name('recruitment.')->middleware('can:hr.recruitment.view')->group(function () {
    Route::get('openings', [JobOpeningController::class, 'index'])->name('openings.index');
    Route::post('openings', [JobOpeningController::class, 'store'])->name('openings.store')->middleware('can:hr.recruitment.manage');
    Route::put('openings/{opening}', [JobOpeningController::class, 'update'])->name('openings.update')->middleware('can:hr.recruitment.manage');

    Route::get('applicants', [JobApplicantController::class, 'index'])->name('applicants.index');
    Route::post('applicants', [JobApplicantController::class, 'store'])->name('applicants.store')->middleware('can:hr.recruitment.manage');
    Route::post('applicants/parse-cv', [JobApplicantController::class, 'parseCv'])->name('applicants.parse-cv')->middleware(['can:hr.recruitment.manage', 'throttle:30,1']);
    Route::get('applicants/{applicant}', [JobApplicantController::class, 'show'])->name('applicants.show')->whereNumber('applicant');
    Route::put('applicants/{applicant}/status', [JobApplicantController::class, 'updateStatus'])->name('applicants.status')->middleware('can:hr.recruitment.manage');
    Route::get('applicants/{applicant}/cv', [JobApplicantController::class, 'downloadCv'])->name('applicants.cv');
});
