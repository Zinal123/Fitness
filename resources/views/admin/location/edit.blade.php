@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $s = fn (string $key) => $settings[$key];
    $lat = old('latitude', $s('geo.latitude'));
    $lng = old('longitude', $s('geo.longitude'));
    $canEdit = auth()->user()->can('location.edit');
    $enabled = old('_token') ? (bool) old('geo_enabled') : $s('geo.enabled');
    $flag = fn (string $old, string $key) => old('_token') ? (bool) old($old) : $s($key);

    // A small map around the gym (OpenStreetMap), wide enough to show the whole radius.
    $mapHtml = null;
    if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
        $pad = max(300, $s('geo.radius_m') * 3);
        $dLat = $pad / 111320;
        $dLng = $pad / (111320 * max(0.2, cos(deg2rad((float) $lat))));
        $mapHtml = 'https://www.openstreetmap.org/export/embed.html?bbox='.round((float) $lng - $dLng, 6).','.round((float) $lat - $dLat, 6).','.round((float) $lng + $dLng, 6).','.round((float) $lat + $dLat, 6).'&layer=mapnik&marker='.round((float) $lat, 6).','.round((float) $lng, 6);
    }
@endphp

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Location and access</h1>
    </x-slot>

    <form method="POST" action="{{ route('admin.location.update') }}" class="mx-auto max-w-3xl space-y-6">
        @csrf @method('PUT')

        <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-800">Geo-fence</h2>
            <p class="text-sm text-gray-600">
                The gym's position and how far from it still counts as "at the gym". A member's browser reports where they are and the server judges it; positions are never stored.
                Browsers only share a position on a secure (https) page, and a person can fake a location, so use this as a courtesy check, not as security.
            </p>

            <label class="flex items-center gap-2 text-sm font-medium text-gray-800">
                <input type="checkbox" name="geo_enabled" value="1" @checked($enabled) @disabled(! $canEdit) class="rounded border-gray-300">
                Switch the geo-fence on
            </label>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <x-input-label for="latitude" value="Latitude" />
                    <input id="latitude" name="latitude" type="number" step="any" min="-90" max="90" value="{{ $lat }}" @disabled(! $canEdit) class="{{ $input }}">
                    <x-input-error :messages="$errors->get('latitude')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="longitude" value="Longitude" />
                    <input id="longitude" name="longitude" type="number" step="any" min="-180" max="180" value="{{ $lng }}" @disabled(! $canEdit) class="{{ $input }}">
                    <x-input-error :messages="$errors->get('longitude')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="radius_m" value="Radius (metres)" />
                    <input id="radius_m" name="radius_m" type="number" min="20" max="5000" value="{{ old('radius_m', $s('geo.radius_m')) }}" required @disabled(! $canEdit) class="{{ $input }}">
                    <x-input-error :messages="$errors->get('radius_m')" class="mt-1" />
                </div>
            </div>

            @if ($canEdit)
                <div x-data="{ msg: '' }" class="flex flex-wrap items-center gap-3">
                    <button type="button" class="rounded-md border border-gray-300 px-3 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50"
                        @click="msg = 'Finding you...'; navigator.geolocation ? navigator.geolocation.getCurrentPosition(p => { document.getElementById('latitude').value = p.coords.latitude.toFixed(6); document.getElementById('longitude').value = p.coords.longitude.toFixed(6); msg = 'Position filled in (accuracy about ' + Math.round(p.coords.accuracy) + ' m). Save to keep it.' }, () => msg = 'Could not read your position. Allow location access, or type the numbers in.', { enableHighAccuracy: true, timeout: 15000 }) : msg = 'This browser cannot share its position.'">
                        Use my current position
                    </button>
                    <span class="text-xs text-gray-600" x-text="msg"></span>
                </div>
            @endif

            @if ($mapHtml)
                <div>
                    <iframe src="{{ $mapHtml }}" title="Map of the gym" loading="lazy" class="h-64 w-full rounded-md border border-gray-200"></iframe>
                    <p class="mt-1 text-xs text-gray-500">The pin is the saved position. Members count as at the gym within {{ $s('geo.radius_m') }} m of it.
                        <a class="text-indigo-600 hover:underline" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat={{ $lat }}&mlon={{ $lng }}#map=17/{{ $lat }}/{{ $lng }}">Open a bigger map</a></p>
                </div>
            @endif

            <div class="space-y-2 border-t border-gray-100 pt-4 text-sm text-gray-700">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="videos_inside_only" value="1" @checked($flag('videos_inside_only', 'geo.videos_inside_only')) @disabled(! $canEdit) class="mt-0.5 rounded border-gray-300">
                    <span><span class="font-medium">Training videos play only at the gym.</span> A member is asked to share their position and the video opens only if they are inside the radius.</span>
                </label>
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="end_visit_outside" value="1" @checked($flag('end_visit_outside', 'geo.end_visit_outside')) @disabled(! $canEdit) class="mt-0.5 rounded border-gray-300">
                    <span><span class="font-medium">Leaving the gym ends the visit.</span> While a member is checked in and has the app open, their position is checked every couple of minutes. Once they are clearly outside the radius the visit is closed and they are logged out.</span>
                </label>
            </div>
        </section>

        <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-800">Session limit</h2>
            <p class="text-sm text-gray-600">How long one visit may last. The member is emailed shortly before the limit. Needs the scheduler running (see the deployment notes).</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="limit_minutes" value="Limit in minutes (0 = no limit)" />
                    <input id="limit_minutes" name="limit_minutes" type="number" min="0" max="720" value="{{ old('limit_minutes', $s('session.limit_minutes')) }}" required @disabled(! $canEdit) class="{{ $input }}">
                    <x-input-error :messages="$errors->get('limit_minutes')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="alert_minutes" value="Warn the member this many minutes before" />
                    <input id="alert_minutes" name="alert_minutes" type="number" min="0" max="120" value="{{ old('alert_minutes', $s('session.alert_minutes')) }}" required @disabled(! $canEdit) class="{{ $input }}">
                    <x-input-error :messages="$errors->get('alert_minutes')" class="mt-1" />
                </div>
            </div>

            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="auto_checkout" value="1" @checked($flag('auto_checkout', 'session.auto_checkout')) @disabled(! $canEdit) class="mt-0.5 rounded border-gray-300">
                <span><span class="font-medium">Close the visit at the limit.</span> The member is checked out automatically. If this is off, the desk sees an <em>over the limit</em> tag on the visit instead.</span>
            </label>
        </section>

        @if ($canEdit)
            <x-primary-button>Save</x-primary-button>
        @endif
    </form>
</x-app-layout>
