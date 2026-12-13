<?php

use App\Domain\Identity\Roles;
use App\Http\Controllers\Student\DashboardController;
use Illuminate\Support\Facades\Route;

Route::prefix('student')
    ->name('student.')
    ->middleware(['auth', 'verified', 'role:'.Roles::STUDENT])
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
    });
