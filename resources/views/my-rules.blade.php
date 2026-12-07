@php
    $badge = fn (string $status) => match ($status) {
        'acknowledged' => 'bg-green-100 text-green-700',
        'waived' => 'bg-gray-100 text-gray-600',
        default => 'bg-amber-100 text-amber-800',
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Gym rules</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        @if ($errors->has('penalty'))
            <div class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first('penalty') }}</div>
        @endif

        @if ($penalties->isNotEmpty())
            <section class="space-y-3">
                <h2 class="font-semibold text-gray-800">My penalties</h2>
                @foreach ($penalties as $penalty)
                    <article class="rounded-lg bg-white p-5 shadow-sm {{ $penalty->awaitsMember() ? 'ring-2 ring-amber-200' : '' }}">
                        <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                            <span class="rounded-full px-2 py-0.5 font-medium {{ $badge($penalty->status) }}">{{ $penalty->status_label }}</span>
                            {{ $penalty->created_at->format('d M Y') }}
                            @if ($penalty->amount !== null)&middot; {{ \App\Support\Money::format($penalty->amount) }} (paid at the front desk)@endif
                        </div>
                        @if ($penalty->rule_title)
                            <p class="mt-2 font-medium text-gray-900">{{ $penalty->rule_title }}</p>
                        @endif
                        <p class="mt-1 whitespace-pre-line text-sm text-gray-800">{{ $penalty->reason }}</p>

                        @if ($penalty->proof_path)
                            <p class="mt-2 text-sm"><a href="{{ route('my-rules.proof', $penalty) }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">See the proof</a></p>
                        @endif

                        @if ($penalty->status === 'waived')
                            <p class="mt-2 text-xs text-gray-600">The gym waived this penalty: {{ $penalty->waive_reason }}</p>
                        @elseif ($penalty->acknowledged_at)
                            <p class="mt-2 text-xs text-green-700">You acknowledged it on {{ $penalty->acknowledged_at->format('d M Y') }}@if ($penalty->member_response): "{{ $penalty->member_response }}"@endif</p>
                        @elseif ($canAcknowledge)
                            <form method="POST" action="{{ route('my-rules.acknowledge', $penalty) }}" class="mt-3 space-y-2">
                                @csrf
                                <label class="text-sm text-gray-700" for="response-{{ $penalty->id }}">Your side (optional)</label>
                                <textarea id="response-{{ $penalty->id }}" name="response" rows="2" maxlength="1000" class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                                <x-primary-button>I have read this</x-primary-button>
                            </form>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif

        <section class="rounded-lg bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-gray-800">The rules</h2>
            @if ($rules->isEmpty())
                <p class="mt-2 text-sm text-gray-500">The gym has not published any rules yet.</p>
            @else
                <ol class="mt-3 list-decimal space-y-4 ps-5 text-sm">
                    @foreach ($rules as $rule)
                        <li>
                            <p class="font-medium text-gray-900">{{ $rule->title }}</p>
                            <p class="mt-0.5 whitespace-pre-line text-gray-600">{{ $rule->body }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
</x-app-layout>
