@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $planData = $plans->mapWithKeys(fn ($p) => [$p->id => ['price' => (float) $p->price, 'days' => $p->duration_days, 'name' => $p->name, 'trial' => $p->trial_days]]);
    $oldPlan = old('plan_id');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Sell a membership</h1>
    </x-slot>

    <form method="POST" action="{{ route('admin.memberships.store') }}" class="max-w-2xl space-y-6"
          x-data="{
              plans: @js($planData),
              plan: '{{ $oldPlan }}',
              start: '{{ old('starts_on', $suggestedStart->toDateString()) }}',
              amount: '{{ old('amount_paid') }}',
              touchedAmount: {{ old('amount_paid') !== null ? 'true' : 'false' }},
              pick() { this.promoOk = null; this.promoMsg = ''; if (!this.touchedAmount && this.plans[this.plan]) this.amount = this.plans[this.plan].price },
              promo: @js((string) old('promo_code', '')),
              promoOk: null,
              promoMsg: '',
              async applyPromo() {
                  const customer = document.getElementById('customer_id').value;
                  if (!this.promo.trim()) { this.promoOk = null; this.promoMsg = ''; return; }
                  const params = new URLSearchParams({ code: this.promo, plan_id: this.plan, customer_id: customer });
                  try {
                      const res = await fetch('{{ route('admin.memberships.promo-preview') }}?' + params, { headers: { 'Accept': 'application/json' } });
                      const body = await res.json();
                      this.promoOk = res.ok && body.ok;
                      this.promoMsg = body.message || (res.ok ? '' : 'Could not check the code. Choose a customer and a plan first.');
                      if (this.promoOk) { this.amount = body.total; this.touchedAmount = true; }
                  } catch (e) { this.promoOk = false; this.promoMsg = 'Could not check the code.'; }
              },
              get end() {
                  const p = this.plans[this.plan];
                  if (!p || !this.start) return '';
                  const [y, m, d] = this.start.split('-').map(Number);
                  const e = new Date(Date.UTC(y, m - 1, d + p.days - 1));
                  return e.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' });
              }
          }">
        @csrf

        <div class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            <div>
                <x-input-label for="customer_id" value="Customer" />
                <select id="customer_id" name="customer_id" required class="{{ $input }}">
                    <option value="">Choose a customer…</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((int) old('customer_id', $selectedCustomer?->id) === $customer->id)>{{ $customer->name }} — {{ $customer->email }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('customer_id')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="plan_id" value="Plan" />
                <select id="plan_id" name="plan_id" required x-model="plan" @change="pick()" class="{{ $input }}">
                    <option value="">Choose a plan…</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}">{{ $plan->name }} — {{ $plan->formatted_price }} / {{ $plan->duration_label }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('plan_id')" class="mt-2" />
                @if ($plans->isEmpty())
                    <p class="mt-2 text-sm text-amber-700">There are no active plans. @can('plans.create')<a href="{{ route('admin.plans.create') }}" class="underline">Create one</a>.@endcan</p>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="starts_on" value="Start date" />
                    <input id="starts_on" name="starts_on" type="date" required x-model="start" class="{{ $input }}">
                    @if ($selectedCustomer && $suggestedStart->gt(now()->startOfDay()))
                        <p class="mt-1 text-xs text-gray-500">Set to follow {{ $selectedCustomer->name }}'s current membership.</p>
                    @endif
                    <x-input-error :messages="$errors->get('starts_on')" class="mt-2" />
                </div>
                <div>
                    <p class="text-sm font-medium text-gray-700">Ends on</p>
                    <p class="mt-2 text-sm text-gray-900" x-text="end || 'Choose a plan'"></p>
                </div>
            </div>

            <div>
                <x-input-label for="promo_code" value="Promo code (optional)" />
                <div class="mt-1 flex gap-2">
                    <input id="promo_code" name="promo_code" type="text" maxlength="32" autocomplete="off" x-model="promo" @input="promoOk = null; promoMsg = ''"
                           class="block w-full rounded-md border-gray-300 text-sm uppercase shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <button type="button" @click="applyPromo()" class="rounded-md border border-gray-300 px-4 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Apply</button>
                </div>
                <p x-show="promoMsg" x-text="promoMsg" x-cloak class="mt-1 text-xs" :class="promoOk ? 'text-green-700' : 'text-red-600'"></p>
                <p class="mt-1 text-xs text-gray-500">With a code, the amount received is the discounted price.</p>
                <x-input-error :messages="$errors->get('promo_code')" class="mt-2" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="amount_paid" :value="'Amount received ('.config('gym.currency').')'" />
                    <input id="amount_paid" name="amount_paid" type="number" step="0.01" min="0" required x-model="amount" @input="touchedAmount = true" class="{{ $input }}">
                    <p class="mt-1 text-xs text-gray-500">Filled from the plan price; change it for discounts.</p>
                    <x-input-error :messages="$errors->get('amount_paid')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="payment_method" value="Payment method" />
                    <select id="payment_method" name="payment_method" required class="{{ $input }}">
                        @foreach (\App\Models\Membership::PAYMENT_METHODS as $value => $label)
                            <option value="{{ $value }}" @selected(old('payment_method', 'cash') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('payment_method')" class="mt-2" />
                </div>
            </div>

            <div>
                <x-input-label for="notes" value="Notes (optional)" />
                <input id="notes" name="notes" type="text" maxlength="500" value="{{ old('notes') }}" placeholder="e.g. 10% referral discount" class="{{ $input }}">
                <x-input-error :messages="$errors->get('notes')" class="mt-2" />
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <x-primary-button>Sell membership</x-primary-button>
            {{-- Same customer, plan and start date, but free for the plan's trial days (new members only). --}}
            <button type="submit" formaction="{{ route('admin.memberships.trial') }}" formnovalidate
                    x-show="plans[plan] && plans[plan].trial > 0" x-cloak
                    class="rounded-md border border-sky-300 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-sky-700 hover:bg-sky-50">
                Start <span x-text="plans[plan] ? plans[plan].trial : ''"></span>-day free trial instead
            </button>
            <a href="{{ route('admin.memberships.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        </div>
    </form>
</x-app-layout>
