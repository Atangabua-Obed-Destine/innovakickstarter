{{-- "Install the app" at the foot of the menu, for everybody outside the fellow portal (that one has portal.install).
     The browser's own window when it offers one, else the steps for this device. Gone inside the installed app. --}}
@php $pwa = \App\Http\Controllers\PwaController::app(); @endphp
<div class="mb-3 -mx-2" id="install-row" hidden>
    <button type="button" class="nav-link w-full text-left" data-install>
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v11m0 0l-4-4m4 4l4-4M5 19h14"/></svg>
        <span>Install {{ $pwa['short_name'] }}</span>
    </button>
</div>
@push('scripts')
<dialog id="install-steps" aria-labelledby="install-steps-t" class="m-auto w-[min(440px,calc(100vw-32px))] rounded-2xl border border-dark-700 bg-dark-900 p-6 text-dark-200 backdrop:bg-black/60">
    <div class="flex items-center gap-3">
        <img src="{{ \App\Http\Controllers\PwaController::icon($pwa['icons'] . '-192.png') }}" alt="" width="44" height="44" class="rounded-xl">
        <h2 id="install-steps-t" class="text-lg font-semibold text-white">Install {{ $pwa['short_name'] }}</h2>
    </div>
    <ol data-ios hidden class="mt-4 list-decimal pl-5 space-y-2 text-sm"><li>Tap the Share button of your browser (the square with an arrow). If you do not see it, tap the three dots beside the address first, then "Share".</li><li>Choose "Add to Home Screen". If it is not in the list, tap "View More" first.</li><li>Tap "Add".</li></ol>
    <ol data-rest class="mt-4 list-decimal pl-5 space-y-2 text-sm"><li>Open this page in Chrome or Edge.</li><li>Open the browser's menu (the three dots at the top).</li><li>Choose "Install app" or "Add to Home screen". On a computer with Chrome it is under "Cast, save and share", with Edge under "Apps". On a Mac with Safari: open "File" at the top and choose "Add to Dock".</li></ol>
    <form method="dialog" class="mt-5 flex justify-end"><button class="btn btn-primary btn-sm">Got it</button></form>
</dialog>
<script>
(function () {
    var row = document.getElementById('install-row'), win = document.getElementById('install-steps'), app = window.iksApp;
    if (!row || !win || !app) { return; }
    function draw() { row.hidden = app.installed; }
    win.querySelector('[data-ios]').hidden = !app.ios; win.querySelector('[data-rest]').hidden = !!app.ios;
    row.querySelector('[data-install]').addEventListener('click', function () {
        var asked = app.prompt;
        if (!asked) { win.showModal(); return; }
        app.prompt = null; // the browser lets each event be used once
        asked.prompt();
        asked.userChoice.then(function (c) { if (c.outcome === 'accepted') { app.installed = true; } app.changed(); });
    });
    window.addEventListener('iks-app', draw);
    draw();
})();
</script>
@endpush
