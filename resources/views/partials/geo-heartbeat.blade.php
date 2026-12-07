{{-- While a member is checked in at a gym that ends the visit outside the boundary: report the position every two minutes. --}}
<script>
    (function () {
        if (!navigator.geolocation) return;
        var url = @json(route('my-location'), JSON_UNESCAPED_SLASHES);
        var token = document.querySelector('meta[name="csrf-token"]').content;

        function report() {
            navigator.geolocation.getCurrentPosition(function (p) {
                fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                    body: JSON.stringify({lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy})
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d && d.ended) { window.location = d.redirect; }
                }).catch(function () {});
            }, function () {}, {enableHighAccuracy: false, timeout: 15000, maximumAge: 60000});
        }

        report();
        setInterval(report, 120000);
    })();
</script>
