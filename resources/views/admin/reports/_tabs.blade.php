{{-- The tab bar of the Reports pages. $current: 'business' or one of the ServiceReports section keys. --}}
@php
    $tabs = ['business' => ['Business', route('admin.reports.index')]];
    foreach (\App\Services\ServiceReports::SECTIONS as $key => $name) {
        $tabs[$key] = [$name, route('admin.reports.'.$key)];
    }
    $weekly = app(\App\Services\GymSettings::class)->get('reports.weekly_email');
@endphp

<div class="flex flex-wrap items-center justify-between gap-3">
    <nav class="flex flex-wrap gap-2" aria-label="Reports">
        @foreach ($tabs as $key => [$name, $url])
            <a href="{{ $url }}" class="rounded-md px-3 py-1.5 text-sm {{ $current === $key ? 'bg-indigo-600 font-medium text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}" @if ($current === $key) aria-current="page" @endif>{{ $name }}</a>
        @endforeach
    </nav>

    @can('reports.schedule')
        <form method="POST" action="{{ route('admin.reports.weekly-email') }}" class="flex items-center gap-2 text-xs text-gray-600">
            @csrf
            <input type="hidden" name="enabled" value="{{ $weekly ? 0 : 1 }}">
            <span>Weekly email (Monday morning): <strong>{{ $weekly ? 'on' : 'off' }}</strong></span>
            <button class="rounded-md border border-gray-300 px-3 py-1.5 font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">{{ $weekly ? 'Switch off' : 'Switch on' }}</button>
        </form>
    @endcan
</div>
