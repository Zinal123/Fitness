<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('my-videos') }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Videos</a>
            <h1 class="truncate text-xl font-semibold text-gray-800">{{ $video->title }}</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-xl rounded-lg bg-white p-6 text-center shadow-sm" x-data="{ msg: '', busy: false }">
        <h2 class="font-semibold text-gray-900">This video plays at the gym</h2>
        <p class="mt-2 text-sm text-gray-600">
            Training videos can only be watched when you are at the gym (within {{ $radius }} m). Share your position and, if you are here, the video opens.
            Your position is checked and forgotten, it is not saved.
        </p>

        @can('my_location.report')
            <button type="button" :disabled="busy" class="mt-4 rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-500 disabled:opacity-50"
                @click="
                    if (!navigator.geolocation) { msg = 'This browser cannot share its position.'; return; }
                    busy = true; msg = 'Finding you...';
                    navigator.geolocation.getCurrentPosition(p => {
                        fetch(@js(route('my-location')), {
                            method: 'POST', credentials: 'same-origin',
                            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                            body: JSON.stringify({lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy})
                        }).then(r => r.json()).then(d => {
                            busy = false;
                            if (d.state === 'inside') { window.location.reload(); }
                            else if (d.state === 'outside') { msg = 'You are about ' + d.distance + ' m from the gym. Come to the gym to watch.'; }
                            else { msg = 'We could not tell exactly where you are. Move near a window or turn on precise location, then try again.'; }
                        }).catch(() => { busy = false; msg = 'Something went wrong. Please try again.'; });
                    }, () => { busy = false; msg = 'Location is blocked. Allow it for this site in your browser settings, then try again.'; }, { enableHighAccuracy: true, timeout: 15000 });
                ">
                Check my position
            </button>
            <p class="mt-3 text-sm text-gray-700" x-text="msg" role="status"></p>
        @endcan
    </div>
</x-app-layout>
