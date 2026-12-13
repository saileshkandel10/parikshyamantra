<?php

use App\Domain\Identity\Roles;
use App\Http\Controllers\Institution\DashboardController;
use App\Http\Controllers\Institution\OrganizationController;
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
