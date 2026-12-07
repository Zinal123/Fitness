<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Roles</h1>
    </x-slot>

    <div class="rounded-lg bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-gray-100 p-4">
            <p class="text-sm text-gray-500">A role is a named set of permissions. Assign roles to users to control what they can access.</p>
            @can('create', \Spatie\Permission\Models\Role::class)
                <a href="{{ route('admin.roles.create') }}" class="shrink-0 inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ New role</a>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">Permissions</th>
                        <th class="px-4 py-3">Users</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($roles as $role)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <x-role-badge :name="$role->name" />
                                @if (\App\Support\Rbac::isSystemRole($role->name))
                                    <span class="ms-2 text-xs text-gray-500">system</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ $role->name === 'super-admin' ? 'All (unrestricted)' : $role->permissions_count }}
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $role->users_count }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3">
                                    @can('view', $role)
                                        <a href="{{ route('admin.roles.show', $role) }}" class="text-gray-600 hover:underline">View</a>
                                    @endcan
                                    @can('update', $role)
                                        <a href="{{ route('admin.roles.edit', $role) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    @endcan
                                    @can('delete', $role)
                                        <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" onsubmit="return confirm('Delete role {{ $role->name }}?')">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 hover:underline">Delete</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
