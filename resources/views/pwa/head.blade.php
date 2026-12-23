{{-- In <head> of the login page ($light) and the fellow portal. --}}
@if(config('pwa.enabled'))
    <link rel="manifest" href="{{ route('pwa.manifest') }}">
    @unless($light ?? false)<meta name="theme-color" content="{{ config('pwa.theme_color') }}">@endunless
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="{{ ($light ?? false) ? 'default' : 'black' }}">
    <meta name="apple-mobile-web-app-title" content="{{ config('pwa.short_name') }}">
    <link rel="apple-touch-icon" href="{{ \App\Http\Controllers\PwaController::icon('apple-touch-icon.png') }}">
@endif
<script>
    // One small object for everything about installing. The browser's install event can come before the
    // page is ready, and is lost if nobody keeps it, so this listens from the very start.
    window.iksApp = {
        prompt: null,
        installed: window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true,
        ios: /iPad|iPhone|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1),
        changed: function () { window.dispatchEvent(new Event('iks-app')); }
    };
    window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); window.iksApp.prompt = e; window.iksApp.changed(); });
    window.addEventListener('appinstalled', function () { window.iksApp.prompt = null; window.iksApp.installed = true; window.iksApp.changed(); });
    if ('serviceWorker' in navigator && window.top === window) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(@json(route('pwa.sw')), { scope: @json(rtrim(url('/'), '/') . '/') }).catch(function () { /* never block a page over this */ });
        });
    }
</script>
