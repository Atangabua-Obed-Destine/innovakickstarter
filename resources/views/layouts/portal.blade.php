{{-- The fellow portal: header, six places as tabs, the pages of the place you are in, and a bar at the bottom on phones.
     The list of places is App\Support\Portal; the look (dark or light) is the fellow's own choice. --}}
@php
    $me = auth()->user();
    $first = explode(' ', trim($me->name))[0];
    $portal = app(\App\Support\Portal::class);
    $places = $portal->places($me);
    ['place' => $place, 'page' => $here] = $portal->here($me);
    $look = \App\Support\Portal::look($me);
    $fellowTrack = ($activeTrack ?? null) ?? $me->activeTrack();
    $myTrack = $fellowTrack?->track;
    $route = request()->route()?->getName();
    $guide = \App\Support\PageGuides::for($route);
    $unread = $me->unreadNotifications()->count();
    $streak = $myTrack ? app(\App\Services\PracticeService::class)->stats($me, $myTrack)['streak'] : 0;
    $viewing = session()->has('impersonate_original_id');
@endphp
<!DOCTYPE html>
<html lang="en" data-look="{{ $look === 'auto' ? 'dark' : $look }}" data-pick="{{ $look }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $here['name'] ?? 'Your portal') | I-NNOVA Kickstarter</title>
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
</head>
<body class="portal antialiased {{ \App\Support\Portal::tone($myTrack?->name) }}" x-data>
@include('partials.going', ['kick' => true])
<a class="skip" href="#main">Skip to the content</a>
@include('portal.icons')

@if($viewing)
    <div class="note note--info" style="border-radius:0">@include('portal.i', ['i' => 'eye'])<div>You are looking at the portal as <b>{{ $me->name }}</b>.</div>
        <form action="{{ route('leave-impersonation') }}" method="POST" style="margin-left:auto">@csrf<button type="submit" class="b">Back to my account</button></form></div>
@endif

<header class="top">
    <div class="top__in">
        <a class="top__logo" href="{{ route('dashboard') }}" aria-label="Home"><svg><use href="#i-logo"/></svg></a>
        <nav class="crumbs" aria-label="Where you are">
            @if($myTrack && isset($fellowTracks) && $fellowTracks->count() > 1)
                <div class="menu only-wide" data-menu>
                    <button type="button" class="crumb" aria-expanded="false" aria-haspopup="true"><span class="dot"></span>{{ $myTrack->name }}@include('portal.i', ['i' => 'down'])</button>
                    <div class="menu__box menu__box--left" hidden>@include('portal.tracks')</div>
                </div><i class="only-wide">/</i>
            @elseif($myTrack)
                <a class="crumb only-wide" href="{{ route('curriculum.index') }}"><span class="dot"></span>{{ $myTrack->name }}</a><i class="only-wide">/</i>
            @endif
            @hasSection('crumb')
                @if($here)<a class="crumb only-wide" href="{{ $here['url'] }}">{{ $here['name'] }}</a><i class="only-wide">/</i>@endif
                <span class="crumb"><b>@yield('crumb')</b></span>
            @elseif($here && !$here['exact'])
                <a class="crumb" href="{{ $here['url'] }}"><b>{{ $here['name'] }}</b></a>
            @else
                <span class="crumb"><b>{{ $here['name'] ?? trim($__env->yieldContent('title', 'Your portal')) }}</b></span>
            @endif
        </nav>
        <div class="top__side">
            <button type="button" class="seek" data-find><span aria-hidden="true">@include('portal.i', ['i' => 'search'])</span>Search or jump to… <kbd>Ctrl K</kbd></button>
            <a class="flame {{ $streak ? 'is-lit' : '' }}" href="{{ route('growth.index') }}" data-tip="{{ $streak ? "You practised {$streak} " . Str::plural('day', $streak) . ' in a row' : 'Practise today to start a streak' }}" aria-label="{{ $streak }} {{ Str::plural('day', $streak) }} in a row">@include('portal.i', ['i' => 'flame']){{ $streak }}</a>
            <button type="button" class="icon only-phone" data-find aria-label="Search">@include('portal.i', ['i' => 'search', 'ic' => 'i--l'])</button>
            @if($guide)<button type="button" class="icon only-wide" data-open="guide" data-tip="How this page works" aria-label="How this page works">@include('portal.i', ['i' => 'help'])</button>@endif
            <div class="menu menu--wide" data-menu>
                <button type="button" class="icon" aria-expanded="false" aria-haspopup="true" aria-label="Notifications{{ $unread ? ", {$unread} new" : '' }}">@include('portal.i', ['i' => 'bell'])@if($unread)<span class="ping"></span>@endif</button>
                <div class="menu__box" hidden style="width:360px">@include('portal.bell')</div>
            </div>
            <div class="menu only-wide" data-menu>
                <button type="button" class="face" aria-expanded="false" aria-haspopup="true" aria-label="Your account">@include('portal.face')</button>
                <div class="menu__box" hidden>@include('portal.account')</div>
            </div>
        </div>
    </div>
    <nav class="tabs" aria-label="Portal">
        @foreach($places as $p)
            <a class="tab" href="{{ $p['url'] }}" @if($p['active']) aria-current="page" @endif><span>@include('portal.i', ['i' => $p['icon']]){{ $p['name'] }}@if($p['count'])<span class="num" aria-label="{{ $p['count'] }} left today">{{ $p['count'] }}</span>@endif</span></a>
        @endforeach
        @unless(request()->routeIs('dashboard'))<a class="b b--main" style="margin:7px 4px 7px auto;min-height:0" href="{{ route('today.next') }}">Next task @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>@endunless
    </nav>
</header>

<main class="main" id="main">
    <div class="wrap">
        @if($place && count($place['pages']) > 1 && !View::hasSection('deep') && ($here['exact'] ?? false))
            <nav class="pages" aria-label="{{ $place['name'] }}">
                @foreach($place['pages'] as $p)
                    <a href="{{ $p['url'] }}" @if($p['active']) aria-current="page" @endif>@include('portal.i', ['i' => $p['icon']]){{ $p['name'] }}@if($p['note'])<span class="on-air ping" title="{{ $p['note'] }}"></span>@endif</a>
                @endforeach
            </nav>
        @endif
        @if($way = app(\App\Services\LessonToolService::class)->back(request()))@include('portal.parts.way-back')@endif
        <div class="main__in">@yield('content')</div>
    </div>
</main>

<nav class="bar" aria-label="Main">
    @foreach(['home', 'learn'] as $k)
        <a href="{{ $places[$k]['url'] }}" @if($places[$k]['active']) aria-current="page" @endif>@include('portal.i', ['i' => $places[$k]['icon']]){{ $places[$k]['name'] }}@if($places[$k]['count'])<span class="num" aria-label="{{ $places[$k]['count'] }} left today">{{ $places[$k]['count'] }}</span>@endif</a>
    @endforeach
    <a class="bar__go" href="{{ route('today.next') }}"><span>@include('portal.i', ['i' => 'arrow'])</span>Next</a>
    <a href="{{ $places['practice']['url'] }}" @if($places['practice']['active']) aria-current="page" @endif>@include('portal.i', ['i' => 'code'])Practice</a>
    <button type="button" data-open="more" @if($place && in_array($place['key'], ['career', 'people', 'me'], true)) aria-current="true" @endif>@include('portal.i', ['i' => 'grid'])More</button>
</nav>

@include('portal.more')
@include('portal.find')
@include('portal.says')

<script defer src="{{ asset('vendor/alpine-3.17.6.min.js') }}"></script>
@include('portal.windows.message')
@include('partials.fellow-prompts')
@stack('scripts')
</body>
</html>
