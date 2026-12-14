<?php

namespace App\Http\Middleware;

use App\Domain\Identity\DemoAccounts;
use App\Services\PortalResolver;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
                'locale' => app()->getLocale(),
            ],
            // Only non-sensitive identity data is shared with the frontend.
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'avatar_url' => $user->avatar_url,
                    'email_verified' => $user->hasVerifiedEmail(),
                    'phone_verified' => $user->phone_verified_at !== null,
                    'roles' => $user->getRoleNames()->values()->all(),
                    'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
                    'portals' => app(PortalResolver::class)->portalsFor($user),
                    'unread_notifications' => $user->unreadNotifications()->count(),
                ] : null,
            ],
            // Demo accounts panel data — login page only, and only
            // when demo mode is explicitly enabled via env.
            'demo_accounts' => $request->routeIs('login') ? DemoAccounts::panelData() : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
