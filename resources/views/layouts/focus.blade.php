{{-- A page that fills the screen, for work that needs both hands: no places, no bar, one way back. The portal's look and scripts. --}}
@php $look = \App\Support\Portal::look(auth()->user()); @endphp
<!DOCTYPE html>
<html lang="en" data-look="{{ $look === 'auto' ? 'dark' : $look }}" data-pick="{{ $look }}">
<head>
    @include('portal.head')
</head>
<body class="portal focus antialiased {{ \App\Support\Portal::tone($track?->name ?? null) }}" x-data>
@include('partials.going', ['kick' => true])
<a class="skip" href="#main">Skip to the content</a>
@include('portal.icons')
<main class="focus__in" id="main">@yield('content')</main>
@include('portal.says')
@stack('before')
<script defer src="{{ asset('vendor/alpine-3.17.6.min.js') }}"></script>
@stack('scripts')
</body>
</html>
