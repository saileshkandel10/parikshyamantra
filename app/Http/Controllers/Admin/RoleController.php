<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Roles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoleRequest;
use App\Http\Requests\Admin\UpdateRoleRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Role management is Super-Admin-only (roles.manage). System roles cannot
 * be deleted or renamed; the Super Admin role's permissions are locked.
 */
class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('roles.view'), 403);

        return Inertia::render('Admin/Roles/Index', [
            'roles' => Role::with('permissions')->withCount('users')->orderBy('name')->get()
                ->map(fn (Role $role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'is_system' => Roles::isSystem($role->name),
                    'is_super_admin' => $role->name === Roles::SUPER_ADMIN,
                    'users_count' => $role->users_count,
                    'permissions' => $role->permissions->pluck('name')->values()->all(),
                ])->values(),
            'permissions' => Permission::orderBy('name')->pluck('name'),
            'canManage' => $request->user()->can('roles.manage'),
        ]);
    }

    public function store(StoreRoleRequest $request, AuditLogger $audit): RedirectResponse
    {
        $role = DB::transaction(function () use ($request) {
            $role = Role::create(['name' => $request->validated('name'), 'guard_name' => 'web']);
            $role->syncPermissions($request->validated('permissions') ?? []);

            return $role;
        });

        $audit->log('role.created', $request->user(), $role, null, [
            'name' => $role->name,
            'permissions' => $request->validated('permissions') ?? [],
        ]);

        return back()->with('success', 'Role created.');
    }

    public function update(UpdateRoleRequest $request, Role $role, AuditLogger $audit): RedirectResponse
    {
        if ($role->name === Roles::SUPER_ADMIN) {
            throw ValidationException::withMessages([
                'permissions' => 'The Super Admin role always holds every permission and cannot be edited.',
            ]);
        }

        $old = $role->permissions->pluck('name')->all();
        $new = $request->validated('permissions');

        DB::transaction(fn () => $role->syncPermissions($new));

        $audit->log('role.permissions-updated', $request->user(), $role,
            ['permissions' => $old], ['permissions' => $new]);

        return back()->with('success', 'Role permissions updated.');
    }

    public function destroy(Request $request, Role $role, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('roles.manage'), 403);

        if (Roles::isSystem($role->name)) {
            throw ValidationException::withMessages([
                'role' => 'System roles cannot be deleted.',
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'This role is still assigned to users. Remove it from them first.',
            ]);
        }

        $name = $role->name;
        $role->delete();

        $audit->log('role.deleted', $request->user(), null, ['name' => $name], null);

        return back()->with('success', 'Role deleted.');
    }
}
