@php
    $fmt = fn ($f, $v) => \App\Services\ProgressReport::format($f, $v);
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.show', $customer) }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Schedule</a>
            <h1 class="text-xl font-semibold text-gray-800 truncate">{{ $customer->name }}'s progress</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        <nav class="flex flex-wrap gap-2" aria-label="Choose a measurement">
            @foreach ($fields as $field => $meta)
                <a href="{{ route('admin.schedules.progress', [$customer, 'metric' => $field]) }}"
                   class="rounded-full px-3 py-1 text-sm {{ $field === $metric ? 'bg-indigo-600 font-medium text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">{{ $meta['label'] }}</a>
            @endforeach
        </nav>

        @include('partials.progress-summary', ['mine' => false])

        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">History <span class="text-sm font-normal text-gray-500">(read-only, logged by {{ $customer->name }})</span></h2>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-2">Date</th>
                            @foreach ($fields as $meta)
                                <th class="px-4 py-2 whitespace-nowrap">{{ $meta['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($history as $entry)
                            <tr>
                                <td class="px-4 py-2 whitespace-nowrap font-medium text-gray-900">{{ $entry->measured_on->format('d M Y') }}</td>
                                @foreach ($fields as $field => $meta)
                                    <td class="px-4 py-2 whitespace-nowrap tabular-nums text-gray-700">{{ $fmt($field, $entry->{$field}) }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($fields) + 1 }}" class="px-4 py-8 text-center text-gray-500">{{ $customer->name }} has not logged anything yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
