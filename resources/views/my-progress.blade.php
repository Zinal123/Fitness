@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $fmt = fn ($f, $v) => \App\Services\ProgressReport::format($f, $v);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">My progress</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        {{-- one filter row above everything it scopes --}}
        <nav class="flex flex-wrap gap-2" aria-label="Choose a measurement">
            @foreach ($fields as $field => $meta)
                <a href="{{ route('my-progress', ['metric' => $field]) }}"
                   class="rounded-full px-3 py-1 text-sm {{ $field === $metric ? 'bg-indigo-600 font-medium text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">{{ $meta['label'] }}</a>
            @endforeach
        </nav>

        @include('partials.progress-summary')

        @can('my_progress.edit')
            <section class="rounded-lg bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-800">Log measurements</h2>
                <p class="mt-1 text-sm text-gray-500">Fill in only what you measured. Logging again on the same day replaces that day's entry.</p>

                <form method="POST" action="{{ route('my-progress.store') }}" class="mt-4 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-4">
                        <div>
                            <x-input-label for="measured_on" value="Date" />
                            <input id="measured_on" name="measured_on" type="date" required max="{{ now()->toDateString() }}" value="{{ old('measured_on', now()->toDateString()) }}" class="{{ $input }}">
                            <x-input-error :messages="$errors->get('measured_on')" class="mt-2" />
                        </div>
                        @foreach ($fields as $field => $meta)
                            <div>
                                <x-input-label :for="$field" :value="$meta['label'].' ('.$meta['unit'].')'" />
                                <input id="{{ $field }}" name="{{ $field }}" type="number" step="0.1" min="{{ $meta['min'] }}" max="{{ $meta['max'] }}" inputmode="decimal" value="{{ old($field) }}" class="{{ $input }}">
                                <x-input-error :messages="$errors->get($field)" class="mt-2" />
                            </div>
                        @endforeach
                    </div>
                    <div>
                        <x-input-label for="notes" value="Note (optional)" />
                        <input id="notes" name="notes" type="text" maxlength="255" value="{{ old('notes') }}" placeholder="Morning, before breakfast…" class="{{ $input }}">
                        <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                    </div>
                    <x-primary-button>Save entry</x-primary-button>
                </form>
            </section>
        @endcan

        <section class="rounded-lg bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">History</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-2">Date</th>
                            @foreach ($fields as $meta)
                                <th class="px-4 py-2 whitespace-nowrap">{{ $meta['label'] }}</th>
                            @endforeach
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($history as $entry)
                            <tr>
                                <td class="px-4 py-2 whitespace-nowrap font-medium text-gray-900">{{ $entry->measured_on->format('d M Y') }}</td>
                                @foreach ($fields as $field => $meta)
                                    <td class="px-4 py-2 whitespace-nowrap tabular-nums text-gray-700">{{ $fmt($field, $entry->{$field}) }}</td>
                                @endforeach
                                <td class="px-4 py-2 text-right">
                                    @can('my_progress.edit')
                                        <form method="POST" action="{{ route('my-progress.destroy', $entry) }}" onsubmit="return confirm('Delete the entry for {{ $entry->measured_on->format('d M Y') }}?')">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 hover:underline">Delete</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($fields) + 2 }}" class="px-4 py-8 text-center text-gray-500">Nothing logged yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
