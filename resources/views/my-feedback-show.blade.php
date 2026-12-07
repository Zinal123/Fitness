<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">{{ $ticket->subject }}</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <p><a href="{{ route('my-feedback.index') }}" class="text-sm text-indigo-600 hover:underline">&larr; All my feedback</a></p>

        <div class="rounded-lg bg-white p-6 shadow-sm">
            @include('partials.feedback-thread', ['ticket' => $ticket, 'viewer' => 'member'])
        </div>

        @if ($canReply)
            <form method="POST" action="{{ route('my-feedback.reply', $ticket) }}" class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
                @csrf
                <x-input-label for="body" value="{{ $ticket->status === 'resolved' ? 'Not solved? Write back and it opens again' : 'Write back' }}" />
                <textarea id="body" name="body" rows="3" maxlength="2000" required class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('body') }}</textarea>
                <x-input-error :messages="$errors->get('body')" class="mt-1" />
                <x-primary-button>Send</x-primary-button>
            </form>
        @elseif ($ticket->isClosed())
            <p class="rounded-lg bg-white p-4 text-sm text-gray-600 shadow-sm">This item is closed. If you need anything else, send a new one.</p>
        @endif
    </div>
</x-app-layout>
