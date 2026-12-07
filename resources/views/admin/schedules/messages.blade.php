@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Schedule</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">Messages to {{ $customer->name }}</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <p class="text-xs text-gray-500">{{ $customer->name }} reads these in <em>My messages</em> and also gets them by email. Everyone who works with {{ $customer->name }} can see what was sent. The text is stored encrypted.</p>

        @can('client_messages.create')
            <form method="POST" action="{{ route('admin.schedules.messages.store', $customer) }}" class="space-y-4 rounded-lg bg-white p-5 shadow-sm" x-data>
                @csrf
                <h2 class="font-semibold text-gray-800">Send a message</h2>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="text-gray-500">Start from:</span>
                    @foreach ($starters as $key => $starter)
                        <button type="button" x-on:click="$refs.body.value = @js($starter['text']); $refs.body.focus()"
                                class="rounded-full border border-gray-300 px-3 py-1 text-gray-700 hover:bg-gray-50">{{ $starter['label'] }}</button>
                    @endforeach
                </div>

                <div>
                    <x-input-label for="body" value="Message" />
                    <textarea id="body" name="body" x-ref="body" rows="5" maxlength="{{ \App\Models\ClientMessage::MAX_LENGTH }}" required class="{{ $input }}">{{ old('body') }}</textarea>
                    <x-input-error :messages="$errors->get('body')" class="mt-1" />
                </div>
                <x-primary-button>Send message</x-primary-button>
            </form>
        @endcan

        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Sent</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($messages as $message)
                    <li class="px-5 py-3">
                        <p class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                            {{ $message->created_at->format('d M Y H:i') }} &middot; {{ $message->sender?->name ?? 'a former staff member' }}
                            @if ($message->read_at)
                                <span class="rounded-full bg-green-100 px-2 py-0.5 font-medium text-green-700">Read {{ $message->read_at->diffForHumans() }}</span>
                            @else
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 font-medium text-gray-600">Not read yet</span>
                            @endif
                            @unless ($message->emailed_at)
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 font-medium text-amber-800">Email not sent</span>
                            @endunless
                        </p>
                        <p class="mt-1 whitespace-pre-line text-gray-700">{{ $message->body }}</p>
                    </li>
                @empty
                    <li class="px-5 py-4 text-gray-500">Nothing sent to {{ $customer->name }} yet.</li>
                @endforelse
            </ul>
        </section>

        @if ($messages->hasPages())
            <div>{{ $messages->links() }}</div>
        @endif
    </div>
</x-app-layout>
