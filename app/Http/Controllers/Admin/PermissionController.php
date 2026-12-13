<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\PermissionMatrix;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePermissionRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;

/**
 * Permission management is Super-Admin-only (permissions.manage).
 * System permissions cannot be deleted.
 */
class PermissionController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('permissions.view'), 403);

        return Inertia::render('Admin/Permissions/Index', [
            'permissions' => Permission::withCount(['roles', 'users'])->orderBy('name')->get()
                ->map(fn (Permission $permission) => [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'is_system' => PermissionMatrix::isSystem($permission->name),
                    'roles_count' => $permission->roles_count,
                    'users_count' => $permission->users_count,
                ])->values(),
            'canManage' => $request->user()->can('permissions.manage'),
        ]);
    }

    public function store(StorePermissionRequest $request, AuditLogger $audit): RedirectResponse
    {
        $permission = Permission::create([
            'name' => $request->validated('name'),
            'guard_name' => 'web',
        ]);

        $audit->log('permission.created', $request->user(), $permission, null, ['name' => $permission->name]);

        return back()->with('success', 'Permission created.');
    }

    public function destroy(Request $request, Permission $permission, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('permissions.manage'), 403);

        if (PermissionMatrix::isSystem($permission->name)) {
            throw ValidationException::withMessages([
                'permission' => 'System permissions cannot be deleted.',
            ]);
        }

        $name = $permission->name;
        $permission->delete();

        $audit->log('permission.deleted', $request->user(), null, ['name' => $name], null);

        return back()->with('success', 'Permission deleted.');
    }
}
