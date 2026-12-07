@php
    $input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">{{ $ticket->subject }}</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <p class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
            <a href="{{ route('admin.feedback.index') }}" class="text-indigo-600 hover:underline">&larr; All feedback</a>
            <span class="text-gray-600">From <span class="font-medium text-gray-800">{{ $ticket->customer?->name }}</span> ({{ $ticket->customer?->email }}@if ($ticket->customer?->phone), {{ $ticket->customer->phone }}@endif)</span>
            @if ($ticket->handler)<span class="text-gray-500">Handled by {{ $ticket->handler->name }}</span>@endif
        </p>

        @if ($errors->has('body') || $errors->has('status'))
            <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $errors->first('body') ?: $errors->first('status') }}</div>
        @endif

        <div class="rounded-lg bg-white p-6 shadow-sm">
            @include('partials.feedback-thread', ['ticket' => $ticket, 'viewer' => 'staff'])
        </div>

        @can('feedback.reply')
            @if (! $ticket->isClosed())
                <form method="POST" action="{{ route('admin.feedback.reply', $ticket) }}" class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
                    @csrf
                    <x-input-label for="body" value="Reply (the member is emailed and reads it in the app)" />
                    <textarea id="body" name="body" rows="3" maxlength="2000" required class="{{ $input }}">{{ old('body') }}</textarea>
                    <x-primary-button>Send reply</x-primary-button>
                </form>
            @else
                <p class="rounded-lg bg-white p-4 text-sm text-gray-600 shadow-sm">This item is closed. Open it again to reply.</p>
            @endif
        @endcan

        @can('feedback.status')
            <form method="POST" action="{{ route('admin.feedback.status', $ticket) }}" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-6 shadow-sm">
                @csrf
                <div>
                    <x-input-label for="status" value="Status" />
                    <select id="status" name="status" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($ticket->status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <x-primary-button>Set status</x-primary-button>
                <p class="w-full text-xs text-gray-500">Resolved or closed emails the member. A member who writes back to a resolved item opens it again. A closed item takes no more replies.</p>
            </form>
        @endcan
    </div>
</x-app-layout>
