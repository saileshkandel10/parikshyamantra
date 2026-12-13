<?php

use App\Domain\Identity\Roles;
use App\Http\Controllers\Teacher\DashboardController;
use Illuminate\Support\Facades\Route;

Route::prefix('teacher')
    ->name('teacher.')
    ->middleware(['auth', 'verified', 'role:'.implode('|', Roles::teacherPortal())])
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
    });
