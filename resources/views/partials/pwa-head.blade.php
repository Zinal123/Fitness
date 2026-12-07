{{-- Icons and what a phone needs to install the site. Included in the <head> of both layouts. --}}
<meta name="theme-color" content="{{ \App\Http\Controllers\WebManifestController::THEME_COLOUR }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/favicon-32.png') }}">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<link rel="manifest" href="{{ route('manifest') }}">
<script>
    // Browsers only allow this on https (or on this computer).
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register(@js(asset('sw.js'))).catch(() => {}));
    }
</script>
