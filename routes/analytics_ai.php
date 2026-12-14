<?php

use App\Domain\Identity\Roles;
use App\Http\Controllers\AI\AnalyticsAiController;
use Illuminate\Support\Facades\Route;

/* Phase 11 — Analytics & AI Learning. */

Route::prefix('student')->name('student.')
    ->middleware(['auth', 'verified', 'role:' . Roles::STUDENT])
    ->group(function () {
        Route::get('/analytics/export', [AnalyticsAiController::class, 'studentAnalyticsExport'])->name('analytics.export');
        Route::get('/assistant', [AnalyticsAiController::class, 'assistantPage'])->name('assistant');
        Route::post('/assistant', [AnalyticsAiController::class, 'assistantSend'])->name('assistant.send');
        Route::post('/assistant/new', [AnalyticsAiController::class, 'assistantNew'])->name('assistant.new');
        Route::get('/summaries', [AnalyticsAiController::class, 'summariesPage'])->name('summaries');
        Route::post('/summaries', [AnalyticsAiController::class, 'summarize'])->name('summaries.store');
        Route::get('/planner', [AnalyticsAiController::class, 'plannerPage'])->name('planner');
        Route::post('/planner', [AnalyticsAiController::class, 'plannerGenerate'])->name('planner.generate');
        Route::patch('/planner/tasks/{task}', [AnalyticsAiController::class, 'plannerTaskUpdate'])
            ->whereNumber('task')->name('planner.tasks.update');
        Route::post('/attempt-questions/{attemptQuestion}/explain', [AnalyticsAiController::class, 'explainAttemptQuestion'])
            ->whereNumber('attemptQuestion')->name('attempt-questions.explain');
    });

Route::prefix('teacher')->name('teacher.')
    ->middleware(['auth', 'verified', 'role:' . implode('|', Roles::teacherPortal())])
    ->group(function () {
        Route::get('/analytics', [AnalyticsAiController::class, 'teacherAnalytics'])->name('analytics');
        Route::get('/ai-questions', fn (\Illuminate\Http\Request $r) => app(AnalyticsAiController::class)->aiQuestionsPage($r, 'teacher'))
            ->name('ai-questions.index');
        Route::post('/ai-questions/generate', [AnalyticsAiController::class, 'aiQuestionsGenerate'])->name('ai-questions.generate');
        Route::post('/ai-questions/save', [AnalyticsAiController::class, 'aiQuestionsSave'])->name('ai-questions.save');
        Route::post('/questions/{question}/explanation-draft', [AnalyticsAiController::class, 'explanationGenerate'])
            ->whereNumber('question')->name('questions.explanation-draft');
        Route::post('/explanation-drafts/{draft}/review', [AnalyticsAiController::class, 'explanationReview'])
            ->whereNumber('draft')->name('explanation-drafts.review');
        Route::get('/summaries', [AnalyticsAiController::class, 'summariesPage'])->name('summaries');
        Route::post('/summaries', [AnalyticsAiController::class, 'summarize'])->name('summaries.store');
    });

Route::prefix('admin')->name('admin.')
    ->middleware(['auth', 'verified', 'role:' . implode('|', Roles::adminPortal())])
    ->group(function () {
        Route::get('/analytics', [AnalyticsAiController::class, 'adminAnalytics'])
            ->middleware('permission:analytics.view')->name('analytics');
        Route::get('/analytics/export', [AnalyticsAiController::class, 'adminAnalyticsExport'])
            ->middleware('permission:analytics.view')->name('analytics.export');
        Route::get('/ai-settings', [AnalyticsAiController::class, 'aiSettingsPage'])->name('ai-settings');
        Route::post('/ai-settings', [AnalyticsAiController::class, 'aiSettingsUpdate'])->name('ai-settings.update');
        Route::get('/ai-questions', fn (\Illuminate\Http\Request $r) => app(AnalyticsAiController::class)->aiQuestionsPage($r, 'admin'))
            ->name('ai-questions.index');
        Route::post('/ai-questions/generate', [AnalyticsAiController::class, 'aiQuestionsGenerate'])->name('ai-questions.generate');
        Route::post('/ai-questions/save', [AnalyticsAiController::class, 'aiQuestionsSave'])->name('ai-questions.save');
        Route::post('/questions/{question}/explanation-draft', [AnalyticsAiController::class, 'explanationGenerate'])
            ->whereNumber('question')->name('questions.explanation-draft');
        Route::post('/explanation-drafts/{draft}/review', [AnalyticsAiController::class, 'explanationReview'])
            ->whereNumber('draft')->name('explanation-drafts.review');
    });
