<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Permissions</h1>
    </x-slot>

    <div class="space-y-6">
        <div class="flex flex-col gap-3 rounded-lg bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <form method="GET" action="{{ route('admin.permissions.index') }}" class="flex gap-2">
                <input aria-label="Search permissions" type="search" name="search" value="{{ request('search') }}" placeholder="Search permissions"
                       class="w-full sm:w-72 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <x-primary-button>Search</x-primary-button>
                @if (request('search'))
                    <a href="{{ route('admin.permissions.index') }}" class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Reset</a>
                @endif
            </form>
            @can('create', \Spatie\Permission\Models\Permission::class)
                <a href="{{ route('admin.permissions.create') }}" class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">+ New permission</a>
            @endcan
        </div>

        @forelse ($groups as $module => $permissions)
            <div class="rounded-lg bg-white shadow-sm">
                <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">{{ \App\Support\Rbac::moduleLabel($module) }}</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($permissions as $permission)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-5 py-3 font-mono text-xs text-gray-800 whitespace-nowrap">
                                        {{ $permission->name }}
                                        @if (\App\Support\Rbac::isSystemPermission($permission->name))
                                            <span class="ms-2 font-sans text-gray-500">system</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex flex-wrap gap-1">
                                            @foreach ($permission->roles as $role)
                                                <x-role-badge :name="$role->name" />
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center justify-end gap-3">
                                            @can('update', $permission)
                                                <a href="{{ route('admin.permissions.edit', $permission) }}" class="text-indigo-600 hover:underline">Edit</a>
                                            @endcan
                                            @can('delete', $permission)
                                                <form method="POST" action="{{ route('admin.permissions.destroy', $permission) }}" onsubmit="return confirm('Delete permission {{ $permission->name }}? It will be removed from every role.')">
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
        @empty
            <div class="rounded-lg bg-white p-10 text-center text-sm text-gray-500 shadow-sm">No permissions found.</div>
        @endforelse
    </div>
</x-app-layout>
