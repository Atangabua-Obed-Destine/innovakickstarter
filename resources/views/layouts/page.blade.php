{{-- A page for visitors in the portal's look (dark or light like their device): portfolios. No menu, nothing to sign in to. --}}
<!DOCTYPE html>
<html lang="en" data-look="light" data-pick="auto">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') | I-NNOVA Kickstarter</title>
    @yield('meta')
    <link rel="icon" type="image/png" href="{{ asset('pwa/icon-192.png') }}">
    <script>
        (function (d) {
            d.classList.add('js');
            var dark = matchMedia('(prefers-color-scheme: dark)'), set = function () { d.dataset.look = dark.matches ? 'dark' : 'light'; };
            window.iksLook = set; set(); dark.addEventListener('change', set);
        })(document.documentElement);
    </script>
    @vite(['resources/css/app.css', 'resources/css/portal.css', 'resources/js/portal.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="portal portal--open antialiased @yield('tone')" x-data>
@include('partials.going', ['kick' => true])
@include('portal.icons')
<header class="open-top"><a href="{{ auth()->check() && \App\Support\Portals::on() ? \App\Support\Portals::fromSite(\App\Support\PortalHome::url(auth()->user())) : route('home') }}">@include('portal.i', ['i' => 'logo'])<b>I-NNOVA Kickstarter</b></a>@yield('top')</header>
<main class="main__in" id="main">@yield('content')</main>
<footer class="open-end">@yield('end')</footer>
<script defer src="{{ asset('vendor/alpine-3.17.6.min.js') }}"></script>
</body>
</html>
