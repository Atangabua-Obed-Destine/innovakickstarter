{{-- The front door: sign-up, sign-in, new password, the application and the attestation check.
     Same look as the landing page (brand.css), with its own small stylesheet and script. No Tailwind, no Alpine. --}}
@php $pwa = \App\Http\Controllers\PwaController::app(); $orgEmail = $orgEmail ?? (string) \App\Models\AdminSetting::get('attestation_org_email', 'contact@i-nnovacmr.com'); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">
    <meta name="referrer" content="@yield('referrer', 'strict-origin-when-cross-origin')">
    <title>@yield('title') | I-NNOVA Kickstarter</title>
    @hasSection('description')<meta name="description" content="@yield('description')">@else<meta name="robots" content="noindex">@endif
    <link rel="icon" type="image/png" href="{{ \App\Http\Controllers\PwaController::icon($pwa['icons'] . '-192.png') }}">
    <link rel="apple-touch-icon" href="{{ \App\Http\Controllers\PwaController::icon($pwa['touch']) }}">
    <script>document.documentElement.classList.add('js');setTimeout(function(){if(!window.iksReady)document.documentElement.classList.remove('js')},6000)</script>
    @stack('head')
    @vite(['resources/css/door.css', 'resources/js/door.js'])
</head>
<body class="door">
@include('partials.going', ['kick' => true])
<a class="skip" href="#main">Skip to the content</a>
@include('landing.icons')
@if(session()->has('impersonate_original_id') && auth()->check())
    <div class="viewing"><span>You are viewing this as {{ auth()->user()->name }}.</span>
        <form action="{{ route('leave-impersonation') }}" method="POST">@csrf<button type="submit" class="btn btn--s btn--soft">Back to my account</button></form></div>
@endif
<header class="top">
    <a class="brand" href="{{ route('home') }}" aria-label="I-NNOVA Kickstarter, home"><svg><use href="#i-logo"/></svg><span>I-NNOVA Kickstarter</span></a>
    <div class="top__side">@yield('side')</div>
</header>
<main id="main">
    @yield('content')
</main>
<footer class="low">
    <span>© {{ date('Y') }} I-NNOVA CMR</span>
    <nav aria-label="Footer"><a href="{{ route('home') }}">Home</a><a href="{{ route('attestation.lookup') }}">Check an attestation</a><a href="{{ route('privacy') }}">Privacy</a><a href="mailto:{{ $orgEmail }}">Contact</a></nav>
</footer>
</body>
</html>
