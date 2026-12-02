<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RolePermissionsRequest;
use App\Models\Role;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\RoleService;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Roles & permissions (permission roles.manage). See docs/RBAC.md.
 */
class RoleController extends Controller
{
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::query()->withCount('permissions')->orderBy('id')->get(),
            'total' => count(PermissionCatalog::all()),
        ]);
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.edit', [
            'role' => $role,
            'editable' => RoleService::isEditable($role),
            'groups' => PermissionCatalog::grouped(),
            'granted' => $role->permissions()->pluck('slug')->all(),
        ]);
    }

    public function update(RolePermissionsRequest $request, Role $role, RoleService $roles): RedirectResponse
    {
        try {
            $roles->updatePermissions($role, (array) $request->validated('permissions', []), $request->user());
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.roles.index')->with('status', __('admin.roles.updated'));
    }
}
