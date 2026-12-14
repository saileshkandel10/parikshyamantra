<?php

use App\Http\Controllers\Public\AboutController;
use App\Http\Controllers\Public\BrandAssetController;
use App\Http\Controllers\Public\CatalogueController;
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

    // Public catalogues + unified search (published/platform content only).
    Route::get('/courses', [CatalogueController::class, 'courses'])->name('courses.index');
    Route::get('/courses/{slug}', [CatalogueController::class, 'course'])->name('courses.show');
    Route::get('/mock-tests', [CatalogueController::class, 'mockTests'])->name('mock-tests.index');
    Route::get('/search', [CatalogueController::class, 'search'])->name('search');
    Route::post('/app-waitlist', [CatalogueController::class, 'waitlist'])
        ->middleware('throttle:10,60')->name('app-waitlist');

    // Brand logo assets (see BrandAssetController).
    Route::get('/fonts/{file}', [BrandAssetController::class, 'font'])->name('brand.font');
    Route::get('/images/{file}', [BrandAssetController::class, 'image'])
        ->where('file', '[A-Za-z0-9._-]+')->name('brand.image');
    Route::get('/site.webmanifest', [BrandAssetController::class, 'manifest'])->name('brand.manifest');
});
