{{-- Something went wrong. Uses neither the session nor the database, because either can be what is missing.
     @param string $head  @param string $say  @param bool $again a button that loads the page again --}}
<!DOCTYPE html>
<html lang="en" data-look="light" data-pick="auto">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $head }} | I-NNOVA Kickstarter</title>
    <link rel="icon" type="image/png" href="{{ asset('pwa/icon-192.png') }}">
    <script>if (matchMedia('(prefers-color-scheme: dark)').matches) { document.documentElement.dataset.look = 'dark'; }</script>
    @vite(['resources/css/app.css', 'resources/css/portal.css'])
</head>
<body class="portal portal--open antialiased">
<main class="oops" id="main">
    <span class="oops__k" aria-hidden="true">@include('landing.kick', ['id' => 'oops', 'full' => true])</span>
    <h1>{{ $head }}</h1>
    <p>{{ $say }}</p>
    <div class="acts">
        @if($again ?? false)<button type="button" class="b b--main b--l" onclick="location.reload()">Try again</button>@endif
        <a class="b b--l {{ ($again ?? false) ? '' : 'b--main' }}" href="{{ \App\Support\Portals::on() ? \App\Support\Portals::link(\App\Support\Portals::isAdmin() ? \App\Support\Portals::ADMIN : \App\Support\Portals::APP) : url('/dashboard') }}">Open my portal</a>
        <button type="button" class="b b--l" onclick="history.length > 1 ? history.back() : location.assign('{{ url('/') }}')">Go back</button>
    </div>
</main>
</body>
</html>
