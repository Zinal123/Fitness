@php
    $input = 'block rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $routeName = 'admin.reports.'.$section;
    $shown = array_slice($data['rows'], 0, $limit);
    $query = request()->query() ?: ['preset' => '30'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Reports: {{ $name }}</h1>
    </x-slot>

    <div class="space-y-6">
        @include('admin.reports._tabs', ['current' => $section])

        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm">
            <div class="flex flex-wrap gap-2" role="group" aria-label="Date range presets">
                @foreach ($presets as $key => $label)
                    <a href="{{ route($routeName, ['preset' => $key]) }}"
                       class="rounded-full px-3 py-1 text-sm {{ $preset === (string) $key ? 'bg-indigo-600 font-medium text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">{{ $label }}</a>
                @endforeach
            </div>
            <div class="ms-auto flex flex-wrap items-end gap-2">
                <div>
                    <label class="text-xs text-gray-500" for="from">From</label>
                    <input id="from" name="from" type="date" value="{{ $from->toDateString() }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="text-xs text-gray-500" for="to">To</label>
                    <input id="to" name="to" type="date" value="{{ $to->toDateString() }}" class="{{ $input }}">
                </div>
                <x-primary-button>Apply</x-primary-button>
            </div>
        </form>

        <p class="text-sm text-gray-500">Showing {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}.</p>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($data['cards'] as [$label, $value, $hint])
                <div class="rounded-lg bg-white p-5 shadow-sm">
                    <p class="text-sm text-gray-500">{{ $label }}</p>
                    <p class="mt-1 text-3xl font-bold text-gray-900">{{ $value }}</p>
                    @if ($hint)<p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>@endif
                </div>
            @endforeach
        </div>

        @if (count($data['bars']))
            <section class="rounded-lg bg-white p-5 shadow-sm">
                <h2 class="mb-3 font-semibold text-gray-800">Most used</h2>
                <x-hbar-list :items="$data['bars']" />
            </section>
        @endif

        <section class="rounded-lg bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold text-gray-800">{{ $data['title'] }}</h2>
                @if (count($data['rows']))
                    <a href="{{ route($routeName.'-csv', $query) }}" class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Download CSV</a>
                @endif
            </div>

            @if (count($data['rows']))
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <thead class="text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>@foreach ($data['headers'] as $h)<th class="py-2 pe-4">{{ $h }}</th>@endforeach</tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($shown as $row)
                                <tr>@foreach ($row as $i => $cell)<td class="py-2 pe-4 {{ $i === 0 ? 'font-medium text-gray-900' : 'text-gray-700' }}">{{ $cell }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($data['rows']) > $limit)
                    <p class="mt-3 text-xs text-gray-500">Showing the first {{ $limit }} of {{ count($data['rows']) }}. The CSV has all of them.</p>
                @endif
            @else
                <p class="py-8 text-center text-sm text-gray-500">Nothing in this period.</p>
            @endif

            @if ($data['note'])<p class="mt-3 text-xs text-gray-500">{{ $data['note'] }}</p>@endif
        </section>
    </div>
</x-app-layout>
