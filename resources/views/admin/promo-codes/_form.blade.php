{{-- Shared by create and edit. Expects: $action, $plans, optional $promoCode --}}
@php
    $editing = isset($promoCode);
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->toDateString() : '';
@endphp

<form method="POST" action="{{ $action }}" class="max-w-2xl space-y-6"
      x-data="{ type: @js(old('type', $promoCode->type ?? 'percent')) }">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <div>
            <x-input-label for="code" value="Code" />
            <input id="code" name="code" type="text" required maxlength="32" autocomplete="off" placeholder="e.g. SUMMER10"
                   value="{{ old('code', $promoCode->code ?? '') }}" class="{{ $input }} font-mono uppercase">
            <p class="mt-1 text-xs text-gray-500">Customers can type it in any case. Letters, numbers, dashes and underscores only.</p>
            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="description" value="Note for staff (optional)" />
            <input id="description" name="description" type="text" maxlength="255" value="{{ old('description', $promoCode->description ?? '') }}" placeholder="e.g. Diwali campaign" class="{{ $input }}">
            <x-input-error :messages="$errors->get('description')" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <x-input-label for="type" value="Type" />
                <select id="type" name="type" x-model="type" class="{{ $input }}">
                    @foreach (\App\Models\PromoCode::TYPES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('type')" class="mt-2" />
            </div>
            <div>
                <label for="value" class="block text-sm font-medium text-gray-700">
                    <span x-show="type === 'percent'">Percent off</span>
                    <span x-show="type !== 'percent'" x-cloak>Amount off ({{ config('gym.currency') }})</span>
                </label>
                <input id="value" name="value" type="number" step="0.01" min="0.01" required value="{{ old('value', isset($promoCode) ? (float) $promoCode->value : '') }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('value')" class="mt-2" />
            </div>
            <div x-show="type === 'percent'">
                <x-input-label for="max_discount" :value="'At most ('.config('gym.currency').')'" />
                <input id="max_discount" name="max_discount" type="number" step="0.01" min="0.01" placeholder="No cap" value="{{ old('max_discount', isset($promoCode) && $promoCode->max_discount !== null ? (float) $promoCode->max_discount : '') }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('max_discount')" class="mt-2" />
            </div>
        </div>

        <div>
            <x-input-label for="plan_id" value="Applies to" />
            <select id="plan_id" name="plan_id" class="{{ $input }}">
                <option value="">Any plan</option>
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}" @selected((int) old('plan_id', $promoCode->plan_id ?? 0) === $plan->id)>{{ $plan->name }} only</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('plan_id')" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="starts_on" value="First day (optional)" />
                <input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', $date($promoCode->starts_on ?? null)) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('starts_on')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="expires_on" value="Last day (optional)" />
                <input id="expires_on" name="expires_on" type="date" value="{{ old('expires_on', $date($promoCode->expires_on ?? null)) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('expires_on')" class="mt-2" />
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="max_uses" value="Total uses allowed (optional)" />
                <input id="max_uses" name="max_uses" type="number" min="1" placeholder="Unlimited" value="{{ old('max_uses', $promoCode->max_uses ?? '') }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('max_uses')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="max_uses_per_customer" value="Uses per customer" />
                <input id="max_uses_per_customer" name="max_uses_per_customer" type="number" min="1" required value="{{ old('max_uses_per_customer', $promoCode->max_uses_per_customer ?? 1) }}" class="{{ $input }}">
                <x-input-error :messages="$errors->get('max_uses_per_customer')" class="mt-2" />
            </div>
        </div>

        <div>
            <input type="hidden" name="is_active" value="0">
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $promoCode->is_active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                Active (customers can use it)
            </label>
            <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $editing ? 'Save changes' : 'Create code' }}</x-primary-button>
        <a href="{{ route('admin.promo-codes.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
    </div>
</form>
