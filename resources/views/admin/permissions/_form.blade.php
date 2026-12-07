{{-- Expects: $action, optional $permission, $module, $action_name --}}
@php
    $editing = isset($permission);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<form method="POST" action="{{ $action }}" class="max-w-xl space-y-6">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <p class="text-sm text-gray-500">Permissions are named <span class="font-mono">module.action</span>, for example <span class="font-mono">plans.view</span>. Check them in code or views with <span class="font-mono">@@can('plans.view')</span>.</p>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="module" value="Module" />
                <input id="module" name="module" type="text" value="{{ old('module', $module ?? '') }}" required placeholder="plans" class="{{ $input }}">
                <x-input-error :messages="$errors->get('module')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="action" value="Action" />
                <input id="action" name="action" type="text" value="{{ old('action', $actionName ?? '') }}" required placeholder="view" class="{{ $input }}">
                <x-input-error :messages="$errors->get('action')" class="mt-2" />
            </div>
        </div>
        <x-input-error :messages="$errors->get('name')" />
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save changes' : 'Create permission' }}</x-primary-button>
        <a href="{{ route('admin.permissions.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
    </div>
</form>
