{{-- The <head> of every fellow page: the portal, and the pages that fill the screen (layouts/focus). @param ?string $name what a page without a title is called --}}
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $name ?? 'Your portal') | I-NNOVA Kickstarter</title>
    <link rel="icon" type="image/png" href="{{ asset('pwa/icon-192.png') }}">
    @include('pwa.head')
    <script>
        // Before anything is painted: the look, and a sign that scripts work.
        (function (d) {
            d.classList.add('js');
            var light = matchMedia('(prefers-color-scheme: light)');
            window.iksLook = function (pick) {
                if (pick) { d.dataset.pick = pick; }
                d.dataset.look = d.dataset.pick === 'auto' ? (light.matches ? 'light' : 'dark') : d.dataset.pick;
                var m = document.querySelector('meta[name=theme-color]');
                if (m) { m.content = d.dataset.look === 'light' ? '#ffffff' : '#08070d'; }
            };
            window.iksLook();
            light.addEventListener('change', function () { window.iksLook(); });
        })(document.documentElement);
    </script>
    <script defer src="{{ asset('vendor/confetti-1.6.0.min.js') }}"></script>
    @vite(['resources/css/app.css', 'resources/css/portal.css', 'resources/js/app.js', 'resources/js/portal.js'])
    <script src="{{ asset('js/audio-manager.js') }}"></script>
    @stack('head')
    <style>[x-cloak] { display: none !important; }</style>
