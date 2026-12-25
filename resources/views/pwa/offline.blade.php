{{-- The only page the app keeps on the phone, so it holds nothing personal. --}}
@php $pwa = \App\Http\Controllers\PwaController::app(); $team = \App\Support\Portals::isAdmin(); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ config('pwa.theme_color') }}">
    <title>No connection - {{ $pwa['name'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; background: #080b12; color: #adb7cb;
            font: 16px/1.55 Inter, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        main { width: 100%; max-width: 440px; background: #0e131d; border: 1px solid #1f283a; border-radius: 16px; padding: 30px 24px; text-align: center; }
        img { width: 64px; height: 64px; border-radius: 16px; }
        h1 { color: #edf2fb; font-weight: 600; font-size: 1.35rem; margin: 16px 0 8px; }
        p { margin: 0 0 14px; }
        button { width: 100%; min-height: 48px; border: 0; border-radius: 8px; background: #1b5fb4; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:focus-visible { outline: 3px solid #a9c6f5; outline-offset: 2px; }
        .status { color: #7f8ba2; font-size: .9rem; margin: 14px 0 0; }
    </style>
</head>
<body>
<main>
    <img src="{{ \App\Http\Controllers\PwaController::icon($pwa['icons'] . '-192.png') }}" alt="">
    <h1>You have no connection</h1>
    @if($team)<p>The admin pages need the internet. What you already saved is safe.</p>@else<p>Lessons and practice need the internet. Work you already sent in is safe.</p>
    <p>While you wait, write down what you want to do next on paper.</p>@endif

    <button type="button" onclick="location.reload()">Try again</button>
    <p class="status" id="status" role="status">This page opens again by itself when you are back online.</p>
</main>
<script>
    // A phone often says "online" before the internet really works, so ask the site itself, every few seconds.
    function check() {
        fetch(location.href, { method: 'HEAD', cache: 'no-store', redirect: 'manual' }).then(function () {
            document.getElementById('status').textContent = 'Back online. Opening...';
            location.reload();
        }).catch(function () { /* still no connection */ });
    }
    if (!/\/offline$/.test(location.pathname)) {
        window.addEventListener('online', check);
        setInterval(function () { if (!document.hidden) { check(); } }, 5000);
    }
</script>
</body>
</html>
