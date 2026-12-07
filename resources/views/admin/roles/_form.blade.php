{{-- Shared by create and edit. Expects: $groups, $action, optional $role and $granted --}}
@php
    $editing = isset($role) && $role->exists;
    $nameLocked = $editing && \App\Support\Rbac::isSystemRole($role->name);
    $checked = collect(old('permissions', $granted ?? []))->map(fn ($id) => (int) $id)->all();
@endphp

<form method="POST" action="{{ $action }}" class="space-y-6">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="rounded-lg bg-white p-6 shadow-sm">
        <x-input-label for="name" value="Role name" />
        @if ($nameLocked)
            <input id="name" type="text" value="{{ $role->name }}" disabled class="mt-1 block w-full max-w-sm rounded-md border-gray-300 bg-gray-100 text-sm shadow-sm">
            <p class="mt-1 text-xs text-gray-500">System roles cannot be renamed.</p>
        @else
            <input id="name" name="name" type="text" value="{{ old('name', $role->name ?? '') }}" required placeholder="e.g. front-desk"
                   class="mt-1 block w-full max-w-sm rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            <p class="mt-1 text-xs text-gray-500">Lowercase letters, numbers and hyphens.</p>
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        @endif
    </div>

    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-gray-800">Permissions</h2>
            <x-input-error :messages="$errors->get('permissions')" />
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($groups as $module => $permissions)
                <fieldset x-data="{ all: false, toggle(e) { this.$refs.box.querySelectorAll('input[type=checkbox]').forEach(c => c.checked = e.target.checked) } }"
                          class="rounded-lg bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                        <legend class="font-medium text-gray-800">{{ \App\Support\Rbac::moduleLabel($module) }}</legend>
                        <label class="flex items-center gap-1.5 text-xs text-gray-500">
                            <input type="checkbox" @change="toggle($event)" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            All
                        </label>
                    </div>
                    <div x-ref="box" class="mt-3 space-y-2">
                        @foreach ($permissions as $permission)
                            <label class="flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked(in_array($permission->id, $checked))
                                       class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="font-mono text-xs">{{ $permission->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save changes' : 'Create role' }}</x-primary-button>
        <a href="{{ route('admin.roles.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
    </div>
</form>
