<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PermissionRequest;
use App\Support\Audit;
use App\Support\Rbac;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Permission::class, 'permission');
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));

        $permissions = Permission::query()
            ->with('roles:id,name')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->get();

        return view('admin.permissions.index', [
            'groups' => $permissions->groupBy(fn (Permission $p) => Rbac::moduleOf($p->name)),
        ]);
    }

    public function create(): View
    {
        return view('admin.permissions.create');
    }

    public function store(PermissionRequest $request): RedirectResponse
    {
        $permission = Permission::create(['name' => $request->input('name'), 'guard_name' => 'web']);

        Audit::record('permission.created', $permission, "Permission {$permission->name} created");

        return redirect()->route('admin.permissions.index')->with('success', "Permission {$permission->name} created.");
    }

    public function show(Permission $permission): RedirectResponse
    {
        return redirect()->route('admin.permissions.index', ['search' => $permission->name]);
    }

    public function edit(Permission $permission): View
    {
        [$module, $action] = array_pad(explode('.', $permission->name, 2), 2, '');

        return view('admin.permissions.edit', ['permission' => $permission, 'module' => $module, 'actionName' => $action]);
    }

    public function update(PermissionRequest $request, Permission $permission): RedirectResponse
    {
        $old = $permission->name;
        $permission->update(['name' => $request->input('name')]);

        Audit::record('permission.updated', $permission, "Permission renamed {$old} → {$permission->name}", ['name' => [$old, $permission->name]]);

        return redirect()->route('admin.permissions.index')->with('success', "Permission {$permission->name} updated.");
    }

    public function destroy(Permission $permission): RedirectResponse
    {
        $name = $permission->name;
        $permission->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Audit::record('permission.deleted', null, "Permission {$name} deleted");

        return redirect()->route('admin.permissions.index')->with('success', "Permission {$name} deleted.");
    }
}
