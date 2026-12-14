<?php

use App\Http\Controllers\Public\AboutController;
use App\Http\Controllers\Public\ExaminationDirectoryController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\InstitutionProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes (SEO-accessible, no authentication)
|--------------------------------------------------------------------------
*/

Route::name('public.')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/about', [\App\Http\Controllers\Public\ContentController::class,'about'])->name('about');

    // Public examination directory (active records + published current
    // syllabus versions only; see ExaminationDirectoryController).
    Route::get('/examinations', [ExaminationDirectoryController::class, 'index'])->name('examinations.index');
    Route::get('/examinations/category/{slug}', [ExaminationDirectoryController::class, 'category'])->name('examinations.category');
    Route::get('/examinations/{slug}', [ExaminationDirectoryController::class, 'show'])->name('examinations.show');

    // Public institution profile: verified + public institutions only,
    // no member data (see InstitutionProfileController).
    Route::get('/institutions/{slug}', InstitutionProfileController::class)->name('institutions.show');
});
