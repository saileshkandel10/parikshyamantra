<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Roles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignRolesRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()
            ->with('roles')
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.$request->string('search').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->when($request->filled('role'), fn ($query) => $query->role($request->string('role')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user) => $this->present($user));

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'filters' => $request->only(['search', 'role', 'status']),
            'roles' => Role::orderBy('name')->pluck('name'),
            'canCreate' => $request->user()->can('users.create'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', User::class);

        return Inertia::render('Admin/Users/Create', [
            'roles' => Role::orderBy('name')->pluck('name'),
            'actorIsSuperAdmin' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function store(StoreUserRequest $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('create', User::class);

        $roles = $request->validated('roles') ?? [Roles::STUDENT];
        $this->guardPrivilegedRoles($request->user(), $roles);

        $user = DB::transaction(function () use ($request, $roles) {
            $user = User::create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'phone' => $request->validated('phone'),
                'password' => Hash::make($request->validated('password')),
                'status' => User::STATUS_ACTIVE,
            ]);
            $user->assignRole($roles);

            return $user;
        });

        $audit->log('user.created', $request->user(), $user, null, [
            'email' => $user->email,
            'roles' => $roles,
        ]);

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'User created. They must verify their email before using a portal.');
    }

    public function show(Request $request, User $user): Response
    {
        $this->authorize('view', $user);

        return Inertia::render('Admin/Users/Show', [
            'managedUser' => [
                ...$this->present($user->load('roles')),
                'phone_verified' => $user->phone_verified_at !== null,
                'email_verified' => $user->hasVerifiedEmail(),
                'suspended_at' => $user->suspended_at?->toIso8601String(),
                'suspension_reason' => $user->suspension_reason,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'organizations' => $user->activeOrganizations()->get()->map(fn ($org) => [
                    'id' => $org->id,
                    'name' => $org->name,
                    'membership_role' => $org->pivot->membership_role,
                ])->values(),
            ],
            'roles' => Role::orderBy('name')->pluck('name'),
            'loginHistory' => $user->loginHistories()->latest('id')->paginate(10)
                ->through(fn ($history) => [
                    'id' => $history->id,
                    'ip_address' => $history->ip_address,
                    'user_agent' => $history->user_agent,
                    'successful' => $history->successful,
                    'created_at' => $history->created_at?->toIso8601String(),
                ]),
            'abilities' => [
                'update' => $request->user()->can('update', $user),
                'assignRoles' => $request->user()->can('assignRoles', $user),
                'suspend' => $request->user()->can('suspend', $user),
                'actorIsSuperAdmin' => $request->user()->isSuperAdmin(),
                'isSelf' => $request->user()->is($user),
            ],
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $user);

        $old = $user->only(['name', 'email', 'phone']);
        $validated = $request->validated();

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        if ($user->isDirty('phone')) {
            $user->phone_verified_at = null;
        }

        $user->save();

        $audit->log('user.updated', $request->user(), $user, $old, $user->only(['name', 'email', 'phone']));

        return back()->with('success', 'User updated.');
    }

    public function updateRoles(AssignRolesRequest $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('assignRoles', $user);

        $newRoles = $request->validated('roles');
        $oldRoles = $user->getRoleNames()->all();

        // Nobody may remove their own Super Admin role (lockout guard) —
        // this binds even Super Admins despite Gate::before.
        if ($request->user()->is($user)
            && in_array(Roles::SUPER_ADMIN, $oldRoles, true)
            && ! in_array(Roles::SUPER_ADMIN, $newRoles, true)) {
            throw ValidationException::withMessages([
                'roles' => 'You cannot remove your own Super Admin role.',
            ]);
        }

        $this->guardPrivilegedRoles($request->user(), $newRoles);
        $this->guardPrivilegedRoles($request->user(), $oldRoles, removing: true);

        DB::transaction(fn () => $user->syncRoles($newRoles));

        $audit->log('user.roles-updated', $request->user(), $user,
            ['roles' => $oldRoles], ['roles' => $newRoles]);

        return back()->with('success', 'Roles updated.');
    }

    public function suspend(SuspendUserRequest $request, User $user, AuditLogger $audit): RedirectResponse
    {
        // Self-suspension binds everyone, including Super Admin.
        abort_if($request->user()->is($user), 403, 'You cannot suspend your own account.');

        $this->authorize('suspend', $user);

        $user->forceFill([
            'status' => User::STATUS_SUSPENDED,
            'suspended_at' => now(),
            'suspension_reason' => $request->validated('reason'),
        ])->save();

        // Kill existing database sessions immediately.
        DB::table('sessions')->where('user_id', $user->id)->delete();

        $audit->log('user.suspended', $request->user(), $user,
            ['status' => User::STATUS_ACTIVE],
            ['status' => User::STATUS_SUSPENDED, 'reason' => $request->validated('reason')]);

        return back()->with('success', 'User suspended.');
    }

    public function activate(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        abort_if($request->user()->is($user), 403, 'You cannot change your own account status.');

        $this->authorize('activate', $user);

        $user->forceFill([
            'status' => User::STATUS_ACTIVE,
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();

        $audit->log('user.activated', $request->user(), $user,
            ['status' => User::STATUS_SUSPENDED], ['status' => User::STATUS_ACTIVE]);

        return back()->with('success', 'User activated.');
    }

    /**
     * Only Super Admin may assign/remove Super Admin or Admin roles.
     *
     * @param  list<string>  $roles
     */
    private function guardPrivilegedRoles(User $actor, array $roles, bool $removing = false): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if (array_intersect($roles, Roles::privileged()) !== []) {
            abort(403, $removing
                ? 'Only a Super Admin may remove Super Admin or Admin roles.'
                : 'Only a Super Admin may assign Super Admin or Admin roles.');
        }
    }

    /** @return array<string, mixed> */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'roles' => $user->getRoleNames()->values()->all(),
            'avatar_url' => $user->avatar_url,
        ];
    }
}
