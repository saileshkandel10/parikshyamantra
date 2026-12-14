<?php
use App\Domain\Identity\Roles;
use App\Http\Controllers\Admin\MarketplaceAdminController;
use App\Http\Controllers\Marketplace\AssignmentController;
use App\Http\Controllers\Marketplace\CourseTeamController;
use App\Http\Controllers\Marketplace\EarningsController;
use App\Http\Controllers\Marketplace\LiveClassController;
use App\Http\Controllers\Marketplace\TeacherProfileController;
use App\Http\Controllers\Student\PortalController;
use Illuminate\Support\Facades\Route;

/* Phase 7 — Multi-Teacher LMS and Marketplace. */

// Public teacher profile (verified + public only).
Route::get('/teachers/{slug}', [TeacherProfileController::class, 'publicShow'])
    ->name('public.teachers.show');

// Shared course-team actions under admin + teacher portals.
$team = function (string $portal, array $roles) {
    Route::prefix($portal)->name($portal.'.')
        ->middleware(['auth','verified','role:'.implode('|', $roles)])
        ->group(function () {
            Route::post('/courses/{course}/workflow', [CourseTeamController::class,'workflow'])
                ->whereNumber('course')->name('courses.workflow');
            Route::post('/courses/{course}/instructors', [CourseTeamController::class,'storeInstructor'])
                ->whereNumber('course')->name('courses.instructors.store');
            Route::patch('/courses/{course}/instructors/{instructor}', [CourseTeamController::class,'updateInstructor'])
                ->whereNumber(['course','instructor'])->name('courses.instructors.update');
            Route::delete('/courses/{course}/instructors/{instructor}', [CourseTeamController::class,'destroyInstructor'])
                ->whereNumber(['course','instructor'])->name('courses.instructors.destroy');
            Route::post('/courses/{course}/sections', [CourseTeamController::class,'storeSection'])
                ->whereNumber('course')->name('courses.sections.store');
            Route::patch('/courses/{course}/sections/{section}', [CourseTeamController::class,'updateSection'])
                ->whereNumber(['course','section'])->name('courses.sections.update');
            Route::delete('/courses/{course}/sections/{section}', [CourseTeamController::class,'destroySection'])
                ->whereNumber(['course','section'])->name('courses.sections.destroy');
            Route::post('/courses/{course}/sections/{section}/move', [CourseTeamController::class,'moveSection'])
                ->whereNumber(['course','section'])->name('courses.sections.move');
            Route::post('/courses/{course}/lessons/{lesson}/move', [CourseTeamController::class,'moveLesson'])
                ->whereNumber(['course','lesson'])->name('courses.lessons.move');
            Route::get('/courses/{course}/students', [CourseTeamController::class,'students'])
                ->whereNumber('course')->name('courses.students');
            Route::delete('/courses/{course}/students/{enrollment}', [CourseTeamController::class,'removeStudent'])
                ->whereNumber(['course','enrollment'])->name('courses.students.destroy');
            Route::post('/courses/{course}/announcements', [CourseTeamController::class,'storeAnnouncement'])
                ->whereNumber('course')->name('courses.announcements.store');
            Route::delete('/courses/{course}/announcements/{announcement}', [CourseTeamController::class,'destroyAnnouncement'])
                ->whereNumber(['course','announcement'])->name('courses.announcements.destroy');

            Route::prefix('assignments')->name('assignments.')->group(function () {
                Route::get('/', [AssignmentController::class,'index'])->name('index');
                Route::post('/', [AssignmentController::class,'store'])->name('store');
                Route::patch('/{assignment}', [AssignmentController::class,'update'])
                    ->whereNumber('assignment')->name('update');
                Route::delete('/{assignment}', [AssignmentController::class,'destroy'])
                    ->whereNumber('assignment')->name('destroy');
                Route::get('/{assignment}/submissions', [AssignmentController::class,'submissions'])
                    ->whereNumber('assignment')->name('submissions');
            });
            Route::post('/assignment-submissions/{submission}/grade', [AssignmentController::class,'grade'])
                ->whereNumber('submission')->name('assignment-submissions.grade');
            Route::get('/assignment-submissions/{submission}/file', [AssignmentController::class,'downloadSubmission'])
                ->whereNumber('submission')->name('assignment-submissions.file');

            Route::prefix('live-classes')->name('live-classes.')->group(function () {
                Route::get('/', [LiveClassController::class,'index'])->name('index');
                Route::post('/', [LiveClassController::class,'store'])->name('store');
                Route::patch('/{liveClass}', [LiveClassController::class,'update'])
                    ->whereNumber('liveClass')->name('update');
                Route::delete('/{liveClass}', [LiveClassController::class,'destroy'])
                    ->whereNumber('liveClass')->name('destroy');
                Route::post('/{liveClass}/transition', [LiveClassController::class,'transition'])
                    ->whereNumber('liveClass')->name('transition');
            });
        });
};
$team('admin', Roles::adminPortal());
$team('teacher', Roles::teacherPortal());

// Teacher-only: profile, invitations, earnings, payouts.
Route::prefix('teacher')->name('teacher.')
    ->middleware(['auth','verified','role:'.implode('|', Roles::teacherPortal())])
    ->group(function () {
        Route::get('/profile', [TeacherProfileController::class,'show'])->name('profile.show');
        Route::patch('/profile', [TeacherProfileController::class,'update'])->name('profile.update');
        Route::get('/invitations', [CourseTeamController::class,'invitations'])->name('invitations.index');
        Route::post('/invitations/{instructor}/respond', [CourseTeamController::class,'respondInvitation'])
            ->whereNumber('instructor')->name('invitations.respond');
        Route::get('/earnings', [EarningsController::class,'index'])->name('earnings.index');
        Route::get('/payouts', [EarningsController::class,'payouts'])->name('payouts.index');
        Route::post('/payouts', [EarningsController::class,'storePayout'])
            ->middleware('throttle:10,60')->name('payouts.store');
    });

// Admin / accountant marketplace management.
Route::prefix('admin')->name('admin.')
    ->middleware(['auth','verified','role:'.implode('|', Roles::adminPortal())])
    ->group(function () {
        Route::get('/course-reviews', [MarketplaceAdminController::class,'courseReviews'])->name('course-reviews.index');
        Route::get('/teachers', [MarketplaceAdminController::class,'teachers'])->name('teachers.index');
        Route::patch('/teachers/{profile}', [MarketplaceAdminController::class,'updateTeacher'])
            ->whereNumber('profile')->name('teachers.update');
        Route::get('/commission-rules', [MarketplaceAdminController::class,'commissionRules'])->name('commission-rules.index');
        Route::post('/commission-rules', [MarketplaceAdminController::class,'storeCommissionRule'])->name('commission-rules.store');
        Route::patch('/commission-rules/{rule}', [MarketplaceAdminController::class,'updateCommissionRule'])
            ->whereNumber('rule')->name('commission-rules.update');
        Route::delete('/commission-rules/{rule}', [MarketplaceAdminController::class,'destroyCommissionRule'])
            ->whereNumber('rule')->name('commission-rules.destroy');
        Route::get('/finance', [MarketplaceAdminController::class,'finance'])->name('finance.index');
        Route::post('/finance/manual-orders', [MarketplaceAdminController::class,'storeManualOrder'])->name('finance.manual-orders.store');
        Route::post('/finance/orders/{order}/mark-paid', [MarketplaceAdminController::class,'markOrderPaid'])
            ->whereNumber('order')->name('finance.orders.mark-paid');
        Route::post('/finance/orders/{order}/refund', [MarketplaceAdminController::class,'refundOrder'])
            ->whereNumber('order')->name('finance.orders.refund');
        Route::get('/payouts', [MarketplaceAdminController::class,'payouts'])->name('payouts.index');
        Route::post('/payouts/{payout}/review', [MarketplaceAdminController::class,'reviewPayout'])
            ->whereNumber('payout')->name('payouts.review');
    });

// Student: assignment submission, live join/recording, lesson PDF.
Route::prefix('student')->name('student.')
    ->middleware(['auth','verified','role:'.Roles::STUDENT])
    ->group(function () {
        Route::post('/courses/{course}/assignments/{assignment}/submit', [AssignmentController::class,'submit'])
            ->whereNumber(['course','assignment'])->name('assignments.submit');
        Route::get('/assignment-submissions/{submission}/file', [AssignmentController::class,'downloadSubmission'])
            ->whereNumber('submission')->name('assignment-submissions.file');
        Route::get('/live-classes/{liveClass}/join', [LiveClassController::class,'join'])
            ->whereNumber('liveClass')->name('live-classes.join');
        Route::get('/live-classes/{liveClass}/recording', [LiveClassController::class,'recording'])
            ->whereNumber('liveClass')->name('live-classes.recording');
        Route::get('/courses/{course}/lessons/{lesson}/file', [PortalController::class,'downloadLessonFile'])
            ->whereNumber(['course','lesson'])->name('lessons.file');
    });
