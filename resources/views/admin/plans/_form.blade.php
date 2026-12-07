{{-- Shared by create and edit. Expects: $action, optional $plan --}}
@php
    $editing = isset($plan);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<form method="POST" action="{{ $action }}" class="max-w-2xl space-y-6"
      x-data="{ days: {{ (int) old('duration_days', $plan->duration_days ?? 30) }} }">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div>
            <x-input-label for="name" value="Plan name" />
            <input id="name" name="name" type="text" value="{{ old('name', $plan->name ?? '') }}" required placeholder="e.g. Quarterly" class="{{ $input }}">
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="price" :value="'Price ('.config('gym.currency').')'" />
                <input id="price" name="price" type="number" step="0.01" min="0" required value="{{ old('price', isset($plan) ? (float) $plan->price : '') }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('price')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="duration_days" value="Duration (days)" />
                <input id="duration_days" name="duration_days" type="number" min="1" max="1825" required x-model.number="days" class="{{ $input }}">
                <div class="mt-2 flex flex-wrap gap-2 text-xs">
                    @foreach ([30 => '1 month', 90 => '3 months', 180 => '6 months', 365 => '1 year'] as $d => $label)
                        <button type="button" @click="days = {{ $d }}" :class="days === {{ $d }} ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'" class="rounded-md px-2 py-1">{{ $label }}</button>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('duration_days')" class="mt-2" />
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="trial_days" value="Free trial (days)" />
                <input id="trial_days" name="trial_days" type="number" min="0" max="90" value="{{ old('trial_days', $plan->trial_days ?? 0) }}" class="{{ $input }}">
                <p class="mt-1 text-xs text-gray-500">A new member may try this plan free for this many days, once. 0 = no trial.</p>
                <x-input-error :messages="$errors->get('trial_days')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="grace_days" value="Grace period after it ends (days)" />
                <input id="grace_days" name="grace_days" type="number" min="0" max="30" value="{{ old('grace_days', $plan->grace_days ?? 0) }}" class="{{ $input }}">
                <p class="mt-1 text-xs text-gray-500">The front desk keeps admitting the member for this many days after the end date. 0 = none.</p>
                <x-input-error :messages="$errors->get('grace_days')" class="mt-2" />
            </div>
        </div>

        <div>
            <x-input-label for="description" value="Short description" />
            <input id="description" name="description" type="text" maxlength="1000" value="{{ old('description', $plan->description ?? '') }}" class="{{ $input }}">
            <x-input-error :messages="$errors->get('description')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="features" value="Benefits (one per line)" />
            <textarea id="features" name="features" rows="5" placeholder="Full gym floor access&#10;Locker room & showers" class="{{ $input }}">{{ old('features', $plan->features ?? '') }}</textarea>
            <x-input-error :messages="$errors->get('features')" class="mt-2" />
        </div>

        <div class="flex flex-wrap gap-6">
            <div>
                <input type="hidden" name="is_active" value="0">
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan->is_active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Active (can be sold and shown on the website)
                </label>
                <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
            </div>
            <div>
                <input type="hidden" name="is_featured" value="0">
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $plan->is_featured ?? false)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    Highlight as "Popular"
                </label>
                <x-input-error :messages="$errors->get('is_featured')" class="mt-2" />
            </div>
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save changes' : 'Create plan' }}</x-primary-button>
        <a href="{{ route('admin.plans.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
    </div>
</form>
