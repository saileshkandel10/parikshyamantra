<?php

use App\Domain\Identity\Roles;
use App\Http\Controllers\QuestionBank\PassageController;
use App\Http\Controllers\QuestionBank\QuestionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Question Bank Routes (Phase 4)
|--------------------------------------------------------------------------
| Same controllers/pages under /admin/questions (staff incl. reviewers
| and content editors) and /teacher/questions (teachers manage their
| own). Controllers authorize via QuestionPolicy; answer keys are never
| exposed to unauthorized users. No public question pages.
*/

$register = function (string $portal, array $roles) {
    Route::prefix($portal)
        ->name($portal.'.')
        ->middleware(['auth', 'verified', 'role:'.implode('|', $roles)])
        ->group(function () use ($portal) {
            Route::prefix('questions')->name('questions.')
                ->group(function () {
                    Route::get('/', [QuestionController::class, 'index'])->name('index');
                    Route::get('/create', [QuestionController::class, 'create'])->name('create');
                    Route::post('/', [QuestionController::class, 'store'])->name('store');
                    Route::post('/bulk', [QuestionController::class, 'bulk'])->name('bulk');
                    Route::post('/check-duplicates', [QuestionController::class, 'checkDuplicates'])->name('check-duplicates');
                    Route::get('/review-queue', [QuestionController::class, 'reviewQueue'])->name('review-queue');
                    Route::get('/import', [QuestionController::class, 'importPage'])->name('import');
                    Route::post('/import', [QuestionController::class, 'import'])->name('import.store');
                    Route::get('/import/template', [QuestionController::class, 'importTemplate'])->name('import.template');
                    Route::get('/export', [QuestionController::class, 'export'])->name('export');
                    Route::get('/{question}', [QuestionController::class, 'show'])->whereNumber('question')->name('show');
                    Route::get('/{question}/edit', [QuestionController::class, 'edit'])->whereNumber('question')->name('edit');
                    Route::match(['put', 'patch', 'post'], '/{question}', [QuestionController::class, 'update'])->whereNumber('question')->name('update');
                    Route::delete('/{question}', [QuestionController::class, 'destroy'])->whereNumber('question')->name('destroy');
                    Route::post('/{question}/transition', [QuestionController::class, 'transition'])->whereNumber('question')->name('transition');
                    Route::post('/{question}/assign-reviewer', [QuestionController::class, 'assignReviewer'])->whereNumber('question')->name('assign-reviewer');
                    Route::post('/{question}/comments', [QuestionController::class, 'comment'])->whereNumber('question')->name('comments.store');
                    Route::get('/{question}/images/{image}', [QuestionController::class, 'image'])
                        ->whereNumber(['question', 'image'])->name('image');
                    Route::get('/{question}/options/{option}/image', [QuestionController::class, 'optionImage'])
                        ->whereNumber(['question', 'option'])->name('option-image');
                });

            Route::prefix('passages')->name('passages.')
                ->group(function () {
                    Route::get('/', [PassageController::class, 'index'])->name('index');
                    Route::post('/', [PassageController::class, 'store'])->name('store');
                    Route::match(['put', 'patch', 'post'], '/{passage}', [PassageController::class, 'update'])->whereNumber('passage')->name('update');
                    Route::delete('/{passage}', [PassageController::class, 'destroy'])->whereNumber('passage')->name('destroy');
                });
        });
};

$register('admin', Roles::adminPortal());
$register('teacher', Roles::teacherPortal());
