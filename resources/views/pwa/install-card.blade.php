{{-- "Put IKS on your phone": on the login page and the dashboard. Only shown where installing is possible
     (Chrome, Edge and similar browsers; iPhone and iPad with Apple's own steps) and not yet done.
     "Not now" hides it for 30 days; the menu keeps "Install the app". --}}
@if(config('pwa.enabled'))
<section id="install-card" hidden class="{{ $class ?? '' }} card p-4 sm:p-5" aria-labelledby="install-title">
    <div class="flex items-start gap-4">
        <img src="{{ \App\Http\Controllers\PwaController::icon('icon-192.png') }}" alt="" class="w-12 h-12 rounded-xl shrink-0">
        <div class="flex-1 min-w-0">
            <h2 id="install-title" class="text-white font-semibold">Put IKS on your phone or computer</h2>
            <p class="text-dark-300 text-sm mt-0.5">It opens like an app, from its own icon, and can remind you before your streak ends. It is free and takes almost no space.</p>
            <ol data-ios-steps hidden class="mt-2 list-decimal pl-5 text-dark-200 text-sm space-y-1">
                <li>Tap the Share button of your browser (the square with an arrow).</li>
                <li>Choose "Add to Home Screen".</li>
                <li>Tap "Add".</li>
            </ol>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" data-install hidden class="btn btn-primary btn-sm">Install</button>
                <button type="button" data-later class="btn btn-secondary btn-sm">Not now</button>
            </div>
        </div>
    </div>
</section>
<script>
(function () {
    var card = document.getElementById('install-card'), app = window.iksApp, KEY = 'iks-install-later';
    var button = card.querySelector('[data-install]'), steps = card.querySelector('[data-ios-steps]');
    function later() { try { return Date.now() < parseInt(localStorage.getItem(KEY) || '0', 10); } catch (e) { return false; } }
    function draw() {
        button.hidden = !app.prompt;
        steps.hidden = !app.ios || !!app.prompt;
        card.hidden = app.installed || later() || !(app.prompt || app.ios);
    }
    function hide() { try { localStorage.setItem(KEY, String(Date.now() + 30 * 86400000)); } catch (e) {} card.hidden = true; }
    card.querySelector('[data-later]').addEventListener('click', hide);
    button.addEventListener('click', function () {
        if (!app.prompt) { return; }
        var asked = app.prompt;
        app.prompt = null; // the browser lets each event be used once
        asked.prompt();
        asked.userChoice.then(function (c) { if (c.outcome === 'accepted') { app.installed = true; } else { hide(); } app.changed(); });
    });
    window.addEventListener('iks-app', draw);
    draw();
})();
</script>
@endif
