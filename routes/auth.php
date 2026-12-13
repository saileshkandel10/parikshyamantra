<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\MobileVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\InstitutionApplicationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TeacherApplicationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication, profile and application routes (Phase 2 Identity)
|--------------------------------------------------------------------------
| Public registration creates Student accounts only. There is NO public
| Super Admin registration — see `php artisan app:create-super-admin`.
| Portal dashboards additionally require a verified email; profile and
| application pages remain reachable while verification is pending.
*/

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:10,1');

    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:20,1');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])
        ->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Email verification (signed links, throttled resend).
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')->name('verification.send');

    // Mobile OTP verification (code never returned over HTTP).
    Route::get('/verify-mobile', [MobileVerificationController::class, 'show'])
        ->name('mobile.verification.show');
    Route::post('/verify-mobile/send', [MobileVerificationController::class, 'send'])
        ->middleware('throttle:5,10')->name('mobile.verification.send');
    Route::post('/verify-mobile', [MobileVerificationController::class, 'verify'])
        ->middleware('throttle:10,10')->name('mobile.verification.verify');

    // Profile, password, sessions, login history.
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->name('profile.password.update');
    Route::delete('/profile/sessions/others', [ProfileController::class, 'destroyOtherSessions'])
        ->name('profile.sessions.destroy-others');
    Route::delete('/profile/sessions/{session}', [ProfileController::class, 'destroySession'])
        ->name('profile.sessions.destroy');

    // Teacher / institution applications (reviewed by central admin).
    Route::get('/applications/teacher', [TeacherApplicationController::class, 'show'])
        ->name('applications.teacher.show');
    Route::post('/applications/teacher', [TeacherApplicationController::class, 'store'])
        ->middleware('throttle:10,60')->name('applications.teacher.store');
    Route::get('/applications/institution', [InstitutionApplicationController::class, 'show'])
        ->name('applications.institution.show');
    Route::post('/applications/institution', [InstitutionApplicationController::class, 'store'])
        ->middleware('throttle:10,60')->name('applications.institution.store');
});
