{{-- At the website's address, for a page that now lives at another one (App\Http\Middleware\PortalHosts). In a browser it goes on
     at once. Inside the app that was installed from here it stays and says how to get the new one: that app would open the portal
     in a small browser window for ever. It goes on by script and not by a redirect, because only then does the browser tell the
     next address that the visit comes from us (App\Support\PortalPass).
     @param string $to where to go on, with a pass if they are signed in here; @param string $again this address, for a fresh pass --}}
@php
    $base = fn ($which) => \App\Support\Portals::base($which);
    $seat = str_starts_with($to, $base('admin') . '/') ? 'admin' : 'app'; // the pass of an admin leads to their own address
    $name = \App\Support\Portals::name($seat);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ config('pwa.theme_color') }}">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <title>IKS has a new address</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; background: #0c0a12; color: #b9b3c9;
            font: 16px/1.55 Inter, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        [hidden] { display: none !important; }
        main { width: 100%; max-width: 460px; background: #14111c; border: 1px solid #2a2438; border-radius: 16px; padding: 28px 24px; }
        img { width: 56px; height: 56px; border-radius: 14px; }
        h1 { color: #f3f0fa; font-weight: 600; font-size: 1.4rem; line-height: 1.3; margin: 16px 0 8px; }
        p { margin: 0 0 14px; }
        b { color: #f3f0fa; font-weight: 600; overflow-wrap: anywhere; }
        ol { margin: 0 0 20px; padding-left: 22px; } li { margin: 0 0 10px; }
        .btn { display: block; width: 100%; min-height: 48px; padding: 12px 16px; border: 0; border-radius: 8px; background: #7c3aed; color: #fff; font: inherit; font-weight: 600; text-align: center; text-decoration: none; cursor: pointer; }
        .btn--soft { margin-top: 10px; background: #231d31; color: #ded8ec; }
        :focus-visible { outline: 3px solid #c4b5fd; outline-offset: 2px; }
        .go { text-align: center; }
        textarea { width: 100%; margin-bottom: 14px; padding: 10px; border: 1px solid #2a2438; border-radius: 8px; background: #0c0a12; color: #f3f0fa; font: inherit; }
    </style>
</head>
<body>
<main class="go" id="go">
    <p>Opening <b>{{ $name }}</b></p>
    <a class="btn" href="{{ $to }}">Go on</a>
</main>
<main id="app" hidden>
    <img src="{{ \App\Http\Controllers\PwaController::icon($seat === 'admin' ? 'admin-192.png' : 'icon-192.png') }}" alt="">
    <h1>IKS has a new address</h1>
    <p>{{ $seat === 'admin' ? 'The admin pages are' : 'The portal is' }} now at <b>{{ $name }}</b>. Your account, your password and your work are the same. Install the app once more from there:</p>
    <ol id="ios" hidden>
        <li>Open Safari and go to <b>{{ $name }}</b>.</li>
        <li>Tap the Share button (the square with an arrow). If you do not see it, tap the three dots beside the address first, then "Share".</li>
        <li>Choose "Add to Home Screen" (if it is not in the list, tap "View More" first), then "Add".</li>
        <li>If you had reminders on, turn them on again there.</li>
        <li>Open the new app from its own icon. Then remove the old one: it is the app that shows you this page.</li>
    </ol>
    <ol id="rest">
        <li>Open Chrome or Edge and go to <b>{{ $name }}</b>.</li>
        <li>Press "Install" if the page offers it. If not, open the browser's menu (the three dots) and choose "Install app" or "Add to Home screen". On a computer it is under "Cast, save and share" in Chrome and under "Apps" in Edge.</li>
        <li>If you had reminders on, turn them on again there.</li>
        <li>Open the new app from its own icon. Then remove the old one: it is the app that shows you this page.</li>
    </ol>
    @if($seat === 'app' && !str_contains($to, '/enter/'))<p>Are you an admin? Your address is <b>{{ \App\Support\Portals::name('admin') }}</b>.</p>@endif
    <div id="left" hidden><p><b>This is still written in this old app.</b> If you have not sent it yet, copy it before you remove the old app:</p><textarea readonly rows="5" aria-label="Text from this old app"></textarea></div>
    <button type="button" class="btn" id="copy">Copy the new address</button>
    <button type="button" class="btn btn--soft" id="on">Not now, just go on</button>
</main>
<script>
(function () {
    var to = {{ Js::from($to) }}, again = {{ Js::from($again) }}, address = {{ Js::from($base($seat)) }}, came = Date.now();
    function el(id) { return document.getElementById(id); }
    var inApp = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (!inApp || location.hash === '#go') { location.replace(to); return; }

    var ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
    el('go').hidden = true; el('app').hidden = false; el('ios').hidden = !ios; el('rest').hidden = ios;
    // An iPhone app and Samsung's browser keep their own storage: the new app cannot fetch what was typed here (pwa/carry).
    var left = [];
    try {
        for (var i = 0; i < localStorage.length; i++) {
            try {
                var k = localStorage.key(i), s = /^iks-send-/.test(k) && JSON.parse(localStorage.getItem(k)), d = (s && s.d) || {};
                ['evidence_url', 'live_url', 'evidence_text', 'reflection', 'video_url'].forEach(function (n) { if (d[n]) { left.push(d[n]); } });
            } catch (e) { /* unreadable: the next one */ }
        }
    } catch (e) { /* storage is switched off */ }
    if (left.length && (ios || /SamsungBrowser/.test(navigator.userAgent))) { el('left').hidden = false; el('left').querySelector('textarea').value = left.join('\n\n'); }
    el('copy').addEventListener('click', function () {
        var b = this;
        function said(text) { b.textContent = text; setTimeout(function () { b.textContent = 'Copy the new address'; }, 2500); }
        if (navigator.clipboard) { navigator.clipboard.writeText(address).then(function () { said('Copied'); }, function () { said(address); }); } else { said(address); }
    });
    el('on').addEventListener('click', function () {
        if (Date.now() - came < 45000) { location.href = to; return; }
        history.replaceState(null, '', again.split('#')[0] + '#go'); // the way in works for one minute: ask for a new one
        location.reload();
    });
})();
</script>
</body>
</html>
