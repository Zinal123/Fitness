<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoleRequest;
use App\Services\UserService;
use App\Support\Audit;
use App\Support\Rbac;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Role::class, 'role');
    }

    public function index(): View
    {
        $roles = Role::query()
            ->withCount(['permissions', 'users'])
            ->orderBy('name')
            ->get();

        return view('admin.roles.index', compact('roles'));
    }

    public function create(): View
    {
        return view('admin.roles.create', ['groups' => $this->permissionGroups()]);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $role = Role::create(['name' => $request->validated('name'), 'guard_name' => 'web']);
        $role->syncPermissions(UserService::ids($request->validated('permissions', [])));

        Audit::record('role.created', $role, "Role {$role->name} created with ".$role->permissions()->count().' permissions', [
            'permissions' => [[], $role->permissions()->pluck('name')->sort()->values()->all()],
        ]);

        return redirect()->route('admin.roles.show', $role)->with('success', "Role {$role->name} created.");
    }

    public function show(Role $role): View
    {
        $role->load('permissions')->loadCount('users');

        return view('admin.roles.show', [
            'role' => $role,
            'groups' => $this->permissionGroups(),
            'granted' => $role->permissions->pluck('id')->all(),
        ]);
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.edit', [
            'role' => $role,
            'groups' => $this->permissionGroups(),
            'granted' => $role->permissions->pluck('id')->all(),
        ]);
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $oldName = $role->name;
        $before = $role->permissions()->pluck('name')->sort()->values()->all();

        if (! Rbac::isSystemRole($role->name)) {
            $role->update(['name' => $request->validated('name')]);
        }

        $role->syncPermissions(UserService::ids($request->validated('permissions', [])));
        $after = $role->permissions()->pluck('name')->sort()->values()->all();

        // The permission list is the part that matters for security: record exactly what was granted and taken away.
        if ($before !== $after || $oldName !== $role->name) {
            $added = array_values(array_diff($after, $before));
            $removed = array_values(array_diff($before, $after));

            $changes = [];
            if ($oldName !== $role->name) {
                $changes['name'] = [$oldName, $role->name];
            }
            if ($added) {
                $changes['permissions_added'] = [[], $added];
            }
            if ($removed) {
                $changes['permissions_removed'] = [$removed, []];
            }

            Audit::record('role.permissions_changed', $role, "Role {$role->name} changed: +".count($added).' / -'.count($removed).' permissions', $changes);
        }

        return redirect()->route('admin.roles.show', $role)->with('success', "Role {$role->name} updated.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->users()->exists()) {
            return back()->with('error', "Role {$role->name} is still assigned to users. Reassign them first.");
        }

        $role->delete();

        Audit::record('role.deleted', null, "Role {$role->name} deleted");

        return redirect()->route('admin.roles.index')->with('success', "Role {$role->name} deleted.");
    }

    /** Permissions grouped by module, e.g. ["users" => [Permission, ...], ...]. */
    private function permissionGroups()
    {
        return Permission::orderBy('name')->get()->groupBy(fn (Permission $p) => Rbac::moduleOf($p->name));
    }
}
