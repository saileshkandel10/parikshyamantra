<?php

use App\Domain\Identity\Roles;
use App\Http\Controllers\Institution\DashboardController;
use App\Http\Controllers\Institution\InvitationController;
use App\Http\Controllers\Institution\OrganizationController;
use App\Http\Controllers\Institution\PortalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Institution Routes
|--------------------------------------------------------------------------
| Dashboard: Institution Owner/Admin/Staff only, listing only their own
| organizations. Organization detail/member routes additionally admit
| teacher roles and central admins at the route level, but
| OrganizationPolicy decides per-organization access — a member or
| teacher of organization A gets 403 for organization B.
*/

Route::prefix('institution')
    ->name('institution.')
    ->middleware(['auth', 'verified'])
    ->group(function () {
        Route::get('/', DashboardController::class)
            ->middleware('role:'.implode('|', Roles::institutionPortal()))
            ->name('dashboard');

        $organizationRoles = array_merge(
            Roles::institutionPortal(),
            Roles::teacherPortal(),
            [Roles::SUPER_ADMIN, Roles::ADMIN],
        );

        Route::middleware('role:'.implode('|', $organizationRoles))->group(function () {
            Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])
                ->name('organizations.show');
            Route::post('/organizations/{organization}/members', [OrganizationController::class, 'storeMember'])
                ->name('organizations.members.store');
            Route::patch('/organizations/{organization}/members/{member}', [OrganizationController::class, 'updateMember'])
                ->name('organizations.members.update');
            Route::delete('/organizations/{organization}/members/{member}', [OrganizationController::class, 'destroyMember'])
                ->name('organizations.members.destroy');
        });
    });

/*
|--------------------------------------------------------------------------
| Phase 8: slug-scoped institution portal
|--------------------------------------------------------------------------
| /institution/{organization:slug}/... — PortalController resolves the
| organization, requires active membership (central admin bypass) and
| checks the organization-role permission for every module. Cross-org
| child ids are scoped to the organization and return 403/404.
*/
Route::prefix('institution/{organization:slug}')
    ->name('institution.org.')
    ->middleware(['auth', 'verified'])
    ->group(function () {
        Route::get('/', [PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('/profile', [PortalController::class, 'profile'])->name('profile');
        Route::match(['put', 'patch'], '/profile', [PortalController::class, 'updateProfile'])->name('profile.update');

        Route::get('/members', [PortalController::class, 'members'])->name('members');
        Route::post('/roles', [PortalController::class, 'storeRole'])->name('roles.store');
        Route::match(['put', 'patch'], '/roles/{role}', [PortalController::class, 'updateRole'])->name('roles.update');
        Route::delete('/roles/{role}', [PortalController::class, 'destroyRole'])->name('roles.destroy');
        Route::match(['put', 'patch'], '/members/{member}/role', [PortalController::class, 'updateMemberRole'])->name('members.role');
        Route::delete('/members/{member}', [PortalController::class, 'removeMember'])->name('members.destroy');
        Route::post('/invitations', [PortalController::class, 'invite'])->middleware('throttle:30,60')->name('invitations.store');
        Route::post('/invitations/{invitation}/resend', [PortalController::class, 'resendInvitation'])->name('invitations.resend');
        Route::delete('/invitations/{invitation}', [PortalController::class, 'revokeInvitation'])->name('invitations.destroy');

        Route::get('/students', [PortalController::class, 'students'])->name('students');
        Route::post('/students', [PortalController::class, 'addStudent'])->name('students.store');
        Route::get('/students/import-template', [PortalController::class, 'importTemplate'])->name('students.import-template');
        Route::post('/students/import', [PortalController::class, 'importStudents'])->middleware('throttle:10,60')->name('students.import');
        Route::get('/students/import-report', [PortalController::class, 'importReportDownload'])->name('students.import-report');
        Route::get('/students/{student}', [PortalController::class, 'studentDetail'])->whereNumber('student')->name('students.show');
        Route::delete('/students/{student}', [PortalController::class, 'removeStudent'])->whereNumber('student')->name('students.destroy');

        Route::get('/groups', [PortalController::class, 'groups'])->name('groups');
        Route::post('/groups', [PortalController::class, 'storeGroup'])->name('groups.store');
        Route::get('/groups/{group}', [PortalController::class, 'groupDetail'])->whereNumber('group')->name('groups.show');
        Route::match(['put', 'patch'], '/groups/{group}', [PortalController::class, 'updateGroup'])->whereNumber('group')->name('groups.update');
        Route::delete('/groups/{group}', [PortalController::class, 'destroyGroup'])->whereNumber('group')->name('groups.destroy');
        Route::post('/groups/{group}/students', [PortalController::class, 'addGroupStudent'])->whereNumber('group')->name('groups.students.store');
        Route::delete('/groups/{group}/students/{student}', [PortalController::class, 'removeGroupStudent'])->whereNumber(['group', 'student'])->name('groups.students.destroy');
        Route::post('/groups/{group}/teachers', [PortalController::class, 'addGroupTeacher'])->whereNumber('group')->name('groups.teachers.store');
        Route::delete('/groups/{group}/teachers/{teacher}', [PortalController::class, 'removeGroupTeacher'])->whereNumber(['group', 'teacher'])->name('groups.teachers.destroy');

        Route::get('/teachers', [PortalController::class, 'teachers'])->name('teachers');
        Route::post('/teachers', [PortalController::class, 'addTeacher'])->name('teachers.store');
        Route::delete('/teachers/{teacher}', [PortalController::class, 'removeTeacher'])->whereNumber('teacher')->name('teachers.destroy');

        Route::get('/courses', [PortalController::class, 'courses'])->name('courses');
        Route::post('/courses/assign', [PortalController::class, 'assignCourse'])->name('courses.assign');
        Route::delete('/courses/assignments/{assignment}', [PortalController::class, 'unassignCourse'])->whereNumber('assignment')->name('courses.unassign');

        Route::get('/tests', [PortalController::class, 'tests'])->name('tests');
        Route::post('/tests/assign', [PortalController::class, 'assignTest'])->name('tests.assign');
        Route::delete('/tests/assignments/{assignment}', [PortalController::class, 'unassignTest'])->whereNumber('assignment')->name('tests.unassign');

        Route::get('/schedules', [PortalController::class, 'schedules'])->name('schedules');
        Route::post('/schedules', [PortalController::class, 'storeSchedule'])->name('schedules.store');
        Route::match(['put', 'patch'], '/schedules/{schedule}', [PortalController::class, 'updateSchedule'])->whereNumber('schedule')->name('schedules.update');
        Route::delete('/schedules/{schedule}', [PortalController::class, 'destroySchedule'])->whereNumber('schedule')->name('schedules.destroy');

        Route::get('/attendance', [PortalController::class, 'attendance'])->name('attendance');
        Route::post('/attendance', [PortalController::class, 'storeAttendance'])->name('attendance.store');
        Route::match(['put', 'patch'], '/attendance/records/{record}', [PortalController::class, 'updateAttendanceRecord'])->whereNumber('record')->name('attendance.record.update');

        Route::get('/analytics', [PortalController::class, 'analytics'])->name('analytics');
        Route::get('/reports', [PortalController::class, 'reports'])->name('reports');
        Route::get('/reports/export/{type}', [PortalController::class, 'export'])->name('reports.export');

        Route::get('/subscription', [PortalController::class, 'subscription'])->name('subscription');
        Route::post('/subscription/upgrade', [PortalController::class, 'requestUpgrade'])->name('subscription.upgrade');
        Route::get('/invoices', [PortalController::class, 'invoices'])->name('invoices');
        Route::get('/invoices/{invoice}/print', [PortalController::class, 'invoicePrint'])->whereNumber('invoice')->name('invoices.print');
    });

/* Invitation acceptance: token link, existing or new account. */
Route::middleware('throttle:20,60')->group(function () {
    Route::get('/institution/invitations/{token}', [InvitationController::class, 'show'])
        ->name('institution.invitations.show');
    Route::post('/institution/invitations/{token}/accept', [InvitationController::class, 'accept'])
        ->name('institution.invitations.accept');
});
