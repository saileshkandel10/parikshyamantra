<?php

use App\Domain\Identity\Roles;
use App\Http\Controllers\Student\DashboardController;
use App\Http\Controllers\Student\MyInstitutionsController;
use Illuminate\Support\Facades\Route;

Route::prefix('student')
    ->name('student.')
    ->middleware(['auth', 'verified', 'role:'.Roles::STUDENT])
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/institutions', [MyInstitutionsController::class, 'index'])->name('institutions.index');
        Route::get('/institutions/schedules', [MyInstitutionsController::class, 'schedules'])->name('institutions.schedules');
        Route::get('/institutions/attendance', [MyInstitutionsController::class, 'attendance'])->name('institutions.attendance');
    });
