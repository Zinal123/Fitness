{{-- Shared by create and edit. Expects: $action, optional $rule --}}
@php
    $editing = isset($rule);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<form method="POST" action="{{ $action }}" class="max-w-2xl space-y-4 rounded-lg bg-white p-6 shadow-sm">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div>
        <x-input-label for="title" value="Rule" />
        <input id="title" name="title" type="text" maxlength="120" required value="{{ old('title', $rule->title ?? '') }}" class="{{ $input }}">
        <x-input-error :messages="$errors->get('title')" class="mt-1" />
    </div>

    <div>
        <x-input-label for="body" value="What it means" />
        <textarea id="body" name="body" rows="5" maxlength="2000" required class="{{ $input }}">{{ old('body', $rule->body ?? '') }}</textarea>
        <x-input-error :messages="$errors->get('body')" class="mt-1" />
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <x-input-label for="sort_order" value="Position (smaller shows first)" />
            <input id="sort_order" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $rule->sort_order ?? 0) }}" class="{{ $input }}">
            <x-input-error :messages="$errors->get('sort_order')" class="mt-1" />
        </div>
        <div class="flex items-end">
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $rule->is_active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                Show to members
            </label>
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save rule' : 'Add rule' }}</x-primary-button>
        <a href="{{ route('admin.rules.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
    </div>
</form>
