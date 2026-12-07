@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $badge = fn (string $status) => match ($status) {
        'resolved' => 'bg-green-100 text-green-700',
        'closed' => 'bg-gray-100 text-gray-600',
        'in_progress' => 'bg-blue-100 text-blue-700',
        default => 'bg-amber-100 text-amber-800',
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Feedback</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        @if ($canCreate)
            <form method="POST" action="{{ route('my-feedback.store') }}" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
                @csrf
                <h2 class="font-semibold text-gray-800">Tell the gym</h2>
                <p class="text-xs text-gray-500">Your message goes to the gym's team, not to other members. The gym answers you on this page.</p>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <x-input-label for="kind" value="This is a" />
                        <select id="kind" name="kind" class="{{ $input }}">
                            @foreach ($kinds as $value => $label)
                                <option value="{{ $value }}" @selected(old('kind', 'feedback') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('kind')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="subject" value="Subject" />
                        <input id="subject" name="subject" type="text" maxlength="120" required value="{{ old('subject') }}" class="{{ $input }}">
                        <x-input-error :messages="$errors->get('subject')" class="mt-1" />
                    </div>
                </div>

                <div>
                    <x-input-label for="body" value="Your message" />
                    <textarea id="body" name="body" rows="4" maxlength="2000" required class="{{ $input }}">{{ old('body') }}</textarea>
                    <x-input-error :messages="$errors->get('body')" class="mt-1" />
                </div>

                <x-primary-button>Send</x-primary-button>
            </form>
        @endif

        <div class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-6 py-3 font-semibold text-gray-800">What I sent</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($tickets as $ticket)
                    <li>
                        <a href="{{ route('my-feedback.show', $ticket) }}" class="block px-6 py-4 hover:bg-gray-50">
                            <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                                <span class="rounded-full px-2 py-0.5 font-medium {{ $badge($ticket->status) }}">{{ $ticket->status_label }}</span>
                                {{ $ticket->kind_label }} &middot; {{ $ticket->created_at->format('d M Y') }}
                                @if ($ticket->last_reply_from === 'staff' && $ticket->status !== 'closed')
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 font-medium text-green-700">The gym replied</span>
                                @endif
                            </div>
                            <p class="mt-1 font-medium text-gray-900">{{ $ticket->subject }}</p>
                        </a>
                    </li>
                @empty
                    <li class="px-6 py-6 text-center text-gray-500">You have not sent anything yet.</li>
                @endforelse
            </ul>
        </div>

        @if ($tickets->hasPages())
            <div>{{ $tickets->links() }}</div>
        @endif
    </div>
</x-app-layout>
