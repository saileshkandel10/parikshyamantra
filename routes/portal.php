<?php
use App\Domain\Identity\Roles;
use App\Http\Controllers\LMS\ManageController;
use App\Http\Controllers\Student\PortalController;
use App\Models\Certificate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/* Phase 6 — Student Portal + minimal LMS management. */

Route::prefix('student')->name('student.')
    ->middleware(['auth','verified','role:'.Roles::STUDENT])
    ->group(function () {
        Route::get('/directory',[PortalController::class,'directory'])->name('directory');
        Route::get('/my-examinations',[PortalController::class,'myExaminations'])->name('my-examinations');
        Route::post('/goals',[PortalController::class,'storeGoal'])->name('goals.store');
        Route::patch('/goals/{goal}',[PortalController::class,'updateGoal'])->whereNumber('goal')->name('goals.update');
        Route::delete('/goals/{goal}',[PortalController::class,'destroyGoal'])->whereNumber('goal')->name('goals.destroy');
        Route::get('/practice-tests',[PortalController::class,'practiceTests'])->name('practice-tests');
        Route::get('/mock-tests',[PortalController::class,'mockTests'])->name('mock-tests');
        Route::get('/courses',[PortalController::class,'courses'])->name('courses.index');
        Route::get('/courses/{course}',[PortalController::class,'courseShow'])->whereNumber('course')->name('courses.show');
        Route::post('/courses/{course}/enroll',[PortalController::class,'enroll'])->whereNumber('course')->name('courses.enroll');
        Route::get('/courses/{course}/lessons/{lesson}',[PortalController::class,'lessonShow'])
            ->whereNumber(['course','lesson'])->name('lessons.show');
        Route::post('/courses/{course}/lessons/{lesson}/complete',[PortalController::class,'completeLesson'])
            ->whereNumber(['course','lesson'])->name('lessons.complete');
        Route::get('/materials',[PortalController::class,'materials'])->name('materials.index');
        Route::get('/materials/{material}/download',[PortalController::class,'downloadMaterial'])
            ->whereNumber('material')->name('materials.download');
        Route::get('/bookmarks',[PortalController::class,'bookmarks'])->name('bookmarks.index');
        Route::post('/bookmarks/toggle',[PortalController::class,'toggleBookmark'])->name('bookmarks.toggle');
        Route::get('/history',[PortalController::class,'history'])->name('history');
        Route::get('/results',[PortalController::class,'results'])->name('results');
        Route::get('/analytics',[\App\Http\Controllers\AI\AnalyticsAiController::class,'studentAnalytics'])->name('analytics');
        Route::get('/weak-topics',[PortalController::class,'weakTopics'])->name('weak-topics');
        Route::get('/certificates',[PortalController::class,'certificates'])->name('certificates');
        Route::get('/orders',[PortalController::class,'orders'])->name('orders');
        Route::get('/notifications',[PortalController::class,'notifications'])->name('notifications');
        Route::post('/notifications/read-all',[PortalController::class,'markAllNotificationsRead'])->name('notifications.read-all');
        Route::post('/notifications/{id}/read',[PortalController::class,'markNotificationRead'])->name('notifications.read');
    });

/* Minimal course/material management under admin + teacher portals. */
$lms = function (string $portal, array $roles) {
    Route::prefix($portal)->name($portal.'.')
        ->middleware(['auth','verified','role:'.implode('|',$roles)])
        ->group(function () {
            Route::prefix('courses')->name('courses.')->group(function () {
                Route::get('/',[ManageController::class,'courses'])->name('index');
                Route::get('/create',[ManageController::class,'createCourse'])->name('create');
                Route::post('/',[ManageController::class,'storeCourse'])->name('store');
                Route::get('/{course}',[ManageController::class,'showCourse'])->whereNumber('course')->name('show');
                Route::get('/{course}/edit',[ManageController::class,'editCourse'])->whereNumber('course')->name('edit');
                Route::match(['put','patch','post'],'/{course}',[ManageController::class,'updateCourse'])->whereNumber('course')->name('update');
                Route::delete('/{course}',[ManageController::class,'destroyCourse'])->whereNumber('course')->name('destroy');
                Route::post('/{course}/enroll-student',[ManageController::class,'enrollStudent'])->whereNumber('course')->name('enroll-student');
                Route::post('/{course}/lessons',[ManageController::class,'storeLesson'])->whereNumber('course')->name('lessons.store');
                Route::match(['put','patch','post'],'/{course}/lessons/{lesson}',[ManageController::class,'updateLesson'])
                    ->whereNumber(['course','lesson'])->name('lessons.update');
                Route::delete('/{course}/lessons/{lesson}',[ManageController::class,'destroyLesson'])
                    ->whereNumber(['course','lesson'])->name('lessons.destroy');
            });
            Route::prefix('materials')->name('materials.')->group(function () {
                Route::get('/',[ManageController::class,'materials'])->name('index');
                Route::post('/',[ManageController::class,'storeMaterial'])->name('store');
                Route::match(['put','patch','post'],'/{material}',[ManageController::class,'updateMaterial'])
                    ->whereNumber('material')->name('update');
                Route::delete('/{material}',[ManageController::class,'destroyMaterial'])
                    ->whereNumber('material')->name('destroy');
            });
        });
};
$lms('admin', Roles::adminPortal());
$lms('teacher', Roles::teacherPortal());

Route::prefix('admin')->name('admin.')
    ->middleware(['auth','verified','role:'.implode('|',Roles::adminPortal())])
    ->group(function () {
        Route::get('/certificates',[ManageController::class,'certificates'])->name('certificates.index');
        Route::post('/certificates',[ManageController::class,'issueCertificate'])->name('certificates.store');
        Route::post('/certificates/{certificate}/revoke',[ManageController::class,'revokeCertificate'])
            ->whereNumber('certificate')->name('certificates.revoke');
        Route::get('/orders',[ManageController::class,'orders'])->name('orders.index');
    });

/* Public certificate verification — name/title/date/validity only. */
Route::get('/certificates/verify/{code}', function (string $code) {
    $cert = Certificate::where('verification_code',$code)
        ->with(['user:id,name','course:id,title_en','examTest:id,title_en'])->first();
    return Inertia::render('Public/CertificateVerify',[
        'certificate'=>$cert ? [
            'valid'=>$cert->status==='issued',
            'status'=>$cert->status,
            'holder'=>$cert->user?->name,
            'title_en'=>$cert->title_en,'title_ne'=>$cert->title_ne,
            'certificate_number'=>$cert->certificate_number,
            'issued_at'=>$cert->issued_at?->format('d M Y'),
            'course'=>$cert->course?->title_en,'test'=>$cert->examTest?->title_en,
        ] : null,
    ]);
})->name('certificates.verify');
