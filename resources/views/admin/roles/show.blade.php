<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Role: {{ ucwords(str_replace('-', ' ', $role->name)) }}</h1>
    </x-slot>

    <div class="space-y-6">
        <div class="flex items-center justify-between rounded-lg bg-white p-6 shadow-sm">
            <p class="text-sm text-gray-600">Assigned to <strong>{{ $role->users_count }}</strong> {{ Str::plural('user', $role->users_count) }}.</p>
            <div class="flex gap-3">
                @can('update', $role)
                    <a href="{{ route('admin.roles.edit', $role) }}" class="rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500">Edit</a>
                @endcan
                <a href="{{ route('admin.roles.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Back</a>
            </div>
        </div>

        @if ($role->name === 'super-admin')
            <div class="rounded-lg border border-purple-200 bg-purple-50 p-4 text-sm text-purple-800">
                Super admins bypass every permission check, so this role is unrestricted and cannot be edited.
            </div>
        @endif

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($groups as $module => $permissions)
                <div class="rounded-lg bg-white p-5 shadow-sm">
                    <h3 class="border-b border-gray-100 pb-3 font-medium text-gray-800">{{ \App\Support\Rbac::moduleLabel($module) }}</h3>
                    <ul class="mt-3 space-y-2">
                        @foreach ($permissions as $permission)
                            @php($has = $role->name === 'super-admin' || in_array($permission->id, $granted))
                            <li class="flex items-center gap-2 text-sm {{ $has ? 'text-gray-800' : 'text-gray-500' }}">
                                @if ($has)
                                    <svg class="h-4 w-4 text-green-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0L3.3 9.7a1 1 0 111.4-1.4l3.8 3.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>
                                @else
                                    <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.3 4.3a1 1 0 011.4 0L10 8.6l4.3-4.3a1 1 0 111.4 1.4L11.4 10l4.3 4.3a1 1 0 01-1.4 1.4L10 11.4l-4.3 4.3a1 1 0 01-1.4-1.4L8.6 10 4.3 5.7a1 1 0 010-1.4z" clip-rule="evenodd"/></svg>
                                @endif
                                <span class="font-mono text-xs">{{ $permission->name }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
