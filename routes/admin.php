<?php

use App\Domain\Identity\Roles;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InstitutionAdminController;
use App\Http\Controllers\Admin\InstitutionApplicationController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\TeacherApplicationController;
use App\Http\Controllers\Admin\Directory\ExamLevelController;
use App\Http\Controllers\Admin\Directory\ExamOrganizationController;
use App\Http\Controllers\Admin\Directory\ExaminationCategoryController;
use App\Http\Controllers\Admin\Directory\ExaminationController;
use App\Http\Controllers\Admin\Directory\ExaminationReferenceController;
use App\Http\Controllers\Admin\Directory\SubjectController;
use App\Http\Controllers\Admin\Directory\SubtopicController;
use App\Http\Controllers\Admin\Directory\SyllabusItemController;
use App\Http\Controllers\Admin\Directory\SyllabusVersionController;
use App\Http\Controllers\Admin\Directory\SyllabusVersionSubjectController;
use App\Http\Controllers\Admin\Directory\TopicController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes (central platform administration)
|--------------------------------------------------------------------------
| Staff roles only + verified email. Sections inside are additionally
| gated by permissions (controllers authorize again via Policies).
| Role/permission management is Super-Admin-only.
*/

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'verified', 'role:'.implode('|', Roles::adminPortal())])
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('/users/create', [UserController::class, 'create'])
            ->middleware('permission:users.create')->name('users.create');
        Route::middleware('permission:users.view')->group(function () {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        });
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('permission:users.create')->name('users.store');
        Route::patch('/users/{user}', [UserController::class, 'update'])
            ->middleware('permission:users.update')->name('users.update');
        Route::put('/users/{user}/roles', [UserController::class, 'updateRoles'])
            ->middleware('permission:users.assign-roles')->name('users.roles.update');
        Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])
            ->middleware('permission:users.suspend')->name('users.suspend');
        Route::post('/users/{user}/activate', [UserController::class, 'activate'])
            ->middleware('permission:users.suspend')->name('users.activate');

        Route::get('/roles', [RoleController::class, 'index'])
            ->middleware('permission:roles.view')->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])
            ->middleware('permission:roles.manage')->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])
            ->middleware('permission:roles.manage')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:roles.manage')->name('roles.destroy');

        Route::get('/permissions', [PermissionController::class, 'index'])
            ->middleware('permission:permissions.view')->name('permissions.index');
        Route::post('/permissions', [PermissionController::class, 'store'])
            ->middleware('permission:permissions.manage')->name('permissions.store');
        Route::delete('/permissions/{permission}', [PermissionController::class, 'destroy'])
            ->middleware('permission:permissions.manage')->name('permissions.destroy');

        Route::middleware('permission:teacher-applications.review')->group(function () {
            Route::get('/teacher-applications', [TeacherApplicationController::class, 'index'])
                ->name('teacher-applications.index');
            Route::get('/teacher-applications/{teacherApplication}', [TeacherApplicationController::class, 'show'])
                ->name('teacher-applications.show');
            Route::post('/teacher-applications/{teacherApplication}/review', [TeacherApplicationController::class, 'review'])
                ->name('teacher-applications.review');
        });

        Route::middleware('permission:institution-applications.review')->group(function () {
            Route::get('/institution-applications', [InstitutionApplicationController::class, 'index'])
                ->name('institution-applications.index');
            Route::get('/institution-applications/{institutionApplication}', [InstitutionApplicationController::class, 'show'])
                ->name('institution-applications.show');
            Route::post('/institution-applications/{institutionApplication}/review', [InstitutionApplicationController::class, 'review'])
                ->name('institution-applications.review');
        });

        Route::get('/organizations', [OrganizationController::class, 'index'])
            ->middleware('permission:organizations.view')->name('organizations.index');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('permission:audit.view')->name('audit.index');
    
        /*
        |------------------------------------------------------------------
        | Examination Directory (Phase 3) — 10 modules, shared CRUD shape:
        | index/create/store/show/edit/update/destroy(soft)/restore/
        | force-destroy(Super Admin)/toggle/bulk. Controllers authorize
        | via DirectoryPolicy (directory.view/manage/delete, content.manage
        | for syllabus-content modules).
        |------------------------------------------------------------------
        */
        $directoryModules = [
            'categories' => ExaminationCategoryController::class,
            'exam-organizations' => ExamOrganizationController::class,
            'examinations' => ExaminationController::class,
            'exam-levels' => ExamLevelController::class,
            'syllabus-versions' => SyllabusVersionController::class,
            'subjects' => SubjectController::class,
            'topics' => TopicController::class,
            'subtopics' => SubtopicController::class,
            'syllabus-items' => SyllabusItemController::class,
            'references' => ExaminationReferenceController::class,
        ];

        foreach ($directoryModules as $segment => $controller) {
            Route::prefix($segment)->name($segment.'.')->group(function () use ($controller) {
                Route::get('/', [$controller, 'index'])->name('index');
                Route::get('/create', [$controller, 'create'])->name('create');
                Route::post('/', [$controller, 'store'])->name('store');
                Route::post('/bulk', [$controller, 'bulk'])->name('bulk');
                Route::get('/{id}', [$controller, 'show'])->whereNumber('id')->name('show');
                Route::get('/{id}/edit', [$controller, 'edit'])->whereNumber('id')->name('edit');
                Route::match(['put', 'patch', 'post'], '/{id}', [$controller, 'update'])->whereNumber('id')->name('update');
                Route::delete('/{id}', [$controller, 'destroy'])->whereNumber('id')->name('destroy');
                Route::post('/{id}/restore', [$controller, 'restore'])->whereNumber('id')->name('restore');
                Route::delete('/{id}/force', [$controller, 'forceDestroy'])->whereNumber('id')->name('force-destroy');
                Route::post('/{id}/toggle', [$controller, 'toggle'])->whereNumber('id')->name('toggle');
            });
        }

        // Syllabus version extras: publish + subject attachments.
        Route::post('/syllabus-versions/{id}/publish', [SyllabusVersionController::class, 'publish'])
            ->whereNumber('id')->name('syllabus-versions.publish');
        Route::post('/syllabus-versions/{id}/subjects', [SyllabusVersionSubjectController::class, 'store'])
            ->whereNumber('id')->name('syllabus-versions.subjects.store');
        Route::match(['put', 'patch'], '/syllabus-versions/{id}/subjects/{subjectId}', [SyllabusVersionSubjectController::class, 'update'])
            ->whereNumber(['id', 'subjectId'])->name('syllabus-versions.subjects.update');
        Route::delete('/syllabus-versions/{id}/subjects/{subjectId}', [SyllabusVersionSubjectController::class, 'destroy'])
            ->whereNumber(['id', 'subjectId'])->name('syllabus-versions.subjects.destroy');
    
        // Phase 8: institution verification, subscription plans, invoices.
        Route::get('/institutions', [InstitutionAdminController::class, 'institutions'])
            ->middleware('permission:institutions.view')->name('institutions.index');
        Route::post('/institutions/{organization}/verify', [InstitutionAdminController::class, 'verify'])
            ->middleware('permission:institutions.verify')->name('institutions.verify');
        Route::get('/subscription-plans', [InstitutionAdminController::class, 'plans'])
            ->middleware('permission:subscriptions.manage')->name('subscription-plans.index');
        Route::post('/subscription-plans', [InstitutionAdminController::class, 'storePlan'])
            ->middleware('permission:subscriptions.manage')->name('subscription-plans.store');
        Route::match(['put', 'patch'], '/subscription-plans/{plan}', [InstitutionAdminController::class, 'updatePlan'])
            ->middleware('permission:subscriptions.manage')->name('subscription-plans.update');
        Route::get('/institution-invoices', [InstitutionAdminController::class, 'invoices'])
            ->middleware('permission:invoices.manage')->name('institution-invoices.index');
        Route::post('/institution-invoices', [InstitutionAdminController::class, 'storeInvoice'])
            ->middleware('permission:invoices.manage')->name('institution-invoices.store');
        Route::post('/institution-invoices/{invoice}/mark-paid', [InstitutionAdminController::class, 'markInvoicePaid'])
            ->middleware('permission:invoices.manage')->name('institution-invoices.mark-paid');
        Route::post('/institution-invoices/{invoice}/cancel', [InstitutionAdminController::class, 'cancelInvoice'])
            ->middleware('permission:invoices.manage')->name('institution-invoices.cancel');
});
