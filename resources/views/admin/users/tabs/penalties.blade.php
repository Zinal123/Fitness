{{-- The Penalties tab of a customer's page. Needs $user, $penalties, $rules. --}}
@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $badge = fn (string $status) => match ($status) {
        'acknowledged' => 'bg-green-100 text-green-700',
        'waived' => 'bg-gray-100 text-gray-600',
        default => 'bg-amber-100 text-amber-800',
    };
@endphp

<div class="space-y-6">
    @can('penalties.create')
        <form method="POST" action="{{ route('admin.users.penalties.store', $user) }}" enctype="multipart/form-data" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            @csrf
            <h2 class="font-semibold text-gray-800">Issue a penalty</h2>
            <p class="text-xs text-gray-500">{{ $user->name }} is emailed and must acknowledge it. The text is stored encrypted.</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="rule_id" value="Rule broken (optional)" />
                    <select id="rule_id" name="rule_id" class="{{ $input }}">
                        <option value="">—</option>
                        @foreach ($rules as $rule)
                            <option value="{{ $rule->id }}" @selected((int) old('rule_id') === $rule->id)>{{ $rule->title }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('rule_id')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="amount" value="Fine in {{ config('gym.currency') }} (optional, paid at the desk)" />
                    <input id="amount" name="amount" type="number" step="0.01" min="0" max="100000" value="{{ old('amount') }}" class="{{ $input }}">
                    <x-input-error :messages="$errors->get('amount')" class="mt-1" />
                </div>
            </div>

            <div>
                <x-input-label for="reason" value="What happened" />
                <textarea id="reason" name="reason" rows="3" maxlength="1000" required class="{{ $input }}">{{ old('reason') }}</textarea>
                <x-input-error :messages="$errors->get('reason')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="proof" value="Proof (photo or PDF, optional)" />
                <input id="proof" name="proof" type="file" accept="image/png,image/jpeg,image/webp,application/pdf" class="mt-1 block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-indigo-700 hover:file:bg-indigo-100">
                <x-input-error :messages="$errors->get('proof')" class="mt-1" />
            </div>

            <x-primary-button>Issue penalty</x-primary-button>
        </form>
    @endcan

    <div class="rounded-lg bg-white shadow-sm">
        <h2 class="border-b border-gray-100 px-6 py-3 font-semibold text-gray-800">History</h2>

        @if ($errors->has('penalty'))
            <p class="m-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first('penalty') }}</p>
        @endif

        <ul class="divide-y divide-gray-100 text-sm">
            @forelse ($penalties as $penalty)
                <li class="px-6 py-4">
                    <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                        <span class="rounded-full px-2 py-0.5 font-medium {{ $badge($penalty->status) }}">{{ $penalty->status_label }}</span>
                        {{ $penalty->created_at->format('d M Y H:i') }} &middot; by {{ $penalty->issuer?->name ?? 'a former staff member' }}
                        @if ($penalty->amount !== null)&middot; {{ \App\Support\Money::format($penalty->amount) }}@endif
                    </div>
                    @if ($penalty->rule_title)
                        <p class="mt-1 font-medium text-gray-800">{{ $penalty->rule_title }}</p>
                    @endif
                    <p class="mt-1 whitespace-pre-line text-gray-700">{{ $penalty->reason }}</p>

                    @if ($penalty->proof_path)
                        <p class="mt-2"><a href="{{ route('admin.penalties.proof', $penalty) }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">Open proof</a></p>
                    @endif
                    @if ($penalty->acknowledged_at)
                        <p class="mt-2 text-xs text-green-700">Acknowledged {{ $penalty->acknowledged_at->format('d M Y H:i') }}@if ($penalty->member_response): "{{ $penalty->member_response }}"@endif</p>
                    @endif
                    @if ($penalty->status === 'waived')
                        <p class="mt-2 text-xs text-gray-600">Waived {{ $penalty->waived_at?->format('d M Y') }} by {{ $penalty->waiver?->name ?? 'a former staff member' }}: {{ $penalty->waive_reason }}</p>
                    @endif

                    @can('penalties.waive')
                        @if ($penalty->status !== 'waived')
                            <details class="mt-2">
                                <summary class="cursor-pointer text-xs text-red-600 hover:underline">Waive this penalty…</summary>
                                <form method="POST" action="{{ route('admin.penalties.waive', $penalty) }}" class="mt-2 flex max-w-md flex-col gap-2">
                                    @csrf
                                    <textarea name="reason" rows="2" required minlength="5" maxlength="500" placeholder="Why is it waived?" class="{{ $input }}"></textarea>
                                    <div><button class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-500">Waive</button></div>
                                </form>
                            </details>
                        @endif
                    @endcan
                </li>
            @empty
                <li class="px-6 py-4 text-gray-500">No penalties on {{ $user->name }}'s account.</li>
            @endforelse
        </ul>
    </div>
</div>
