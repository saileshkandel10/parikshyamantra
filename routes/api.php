<?php

use App\Services\PortalResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (Sanctum; Flutter-compatible)
|--------------------------------------------------------------------------
|
| Phase 2 keeps /api/health and enriches /api/user with roles,
| permissions and portals. Token-issuing auth endpoints for the Flutter
| app arrive with the API phase; business endpoints will be versioned
| under /api/v1.
|
*/

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'time' => now()->toIso8601String(),
    ]);
})->name('api.health');

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('/user', function (Request $request, PortalResolver $portals) {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'email_verified' => $user->hasVerifiedEmail(),
            'phone_verified' => $user->phone_verified_at !== null,
            'status' => $user->status,
            'roles' => $user->getRoleNames()->values()->all(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            'portals' => $portals->portalsFor($user),
        ]);
    })->name('api.user');
});
