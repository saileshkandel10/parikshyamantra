<?php

namespace App\Http\Middleware;

use App\Domain\Identity\DemoAccounts;
use App\Models\Organization;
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
            // Android APK download (null until ANDROID_APK_URL is set;
            // download buttons render only when present).
            'androidApkUrl' => config('app.android_apk_url') ?: null,
            'androidApkVersion' => config('app.android_apk_version') ?: null,
            'androidApkSize' => config('app.android_apk_size') ?: null,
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
            'navigation' => fn () => app(\App\Domain\Content\NavigationService::class)->forUser($user),
            'demo_accounts' => $request->routeIs('login') ? DemoAccounts::panelData() : null,
            // Phase 8 institution context for the org switcher. Only the
            // user's own active memberships are listed; the current org
            // comes from the slug route parameter.
            'institution' => fn () => $this->institutionContext($request),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }

    private function institutionContext(Request $request): ?array
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }
        $organizations = $user->activeOrganizations()->orderBy('name')
            ->get(['organizations.id', 'organizations.name', 'organizations.slug'])
            ->map(fn ($org) => [
                'id' => $org->id, 'name' => $org->name, 'slug' => $org->slug,
                'membership_role' => $org->pivot->membership_role,
            ])->values()->all();

        $current = null;
        $param = $request->route('organization');
        if ($param instanceof Organization) {
            $isMember = $user->belongsToOrganization($param);
            if ($isMember || $user->isCentralAdmin()) {
                $current = [
                    'id' => $param->id, 'name' => $param->name, 'slug' => $param->slug,
                    'membership_role' => $user->organizationRole($param),
                    'permissions' => $user->orgPermissions($param),
                ];
            }
        }

        return ['organizations' => $organizations, 'current' => $current];
    }
}
