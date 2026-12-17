{{-- "Install the app" in the fellow's menu: always there until it is installed, with the steps for this device. --}}
@if(config('pwa.enabled'))
<div x-data="{ app: window.iksApp, installed: window.iksApp.installed, open: false, ios: window.iksApp.ios,
               go() { const asked = this.app.prompt; if (!asked) { this.open = true; return; } this.app.prompt = null; asked.prompt(); asked.userChoice.then(c => { if (c.outcome === 'accepted') { this.app.installed = true; } this.app.changed(); }); } }"
     @iks-app.window="installed = app.installed" x-show="!installed" x-cloak>
    <button type="button" class="nav-link w-full text-left" @click="go()">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 11l5 5m0 0l5-5m-5 5V4"/>
        </svg>
        <span>Install the app</span>
    </button>
    <template x-teleport="body">
        <div x-show="open" x-cloak @keydown.escape.window="open = false" class="fixed inset-0 z-[55] flex items-end sm:items-center justify-center p-3 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="install-steps-title">
            <div class="absolute inset-0 bg-black/70" @click="open = false"></div>
            <div class="relative w-full max-w-md rounded-2xl border border-dark-600 bg-dark-900 p-5 sm:p-6 shadow-2xl">
                <h2 id="install-steps-title" class="text-xl font-bold text-white">How to install the app</h2>
                <ol x-show="ios" class="mt-4 list-decimal pl-5 text-dark-200 space-y-2">
                    <li>Tap the Share button of your browser (the square with an arrow).</li>
                    <li>Choose "Add to Home Screen".</li>
                    <li>Tap "Add". The IKS icon appears with your other apps.</li>
                </ol>
                <ol x-show="!ios" class="mt-4 list-decimal pl-5 text-dark-200 space-y-2">
                    <li>Open this site in Chrome or Edge.</li>
                    <li>Open the browser's menu (the three dots at the top).</li>
                    <li>Choose "Install app" or "Add to Home screen". On a computer with Chrome it is under "Cast, save and share".</li>
                </ol>
                <p x-show="!ios" class="mt-3 text-dark-400 text-sm">Already installed? Look for the IKS icon with your other apps.</p>
                <div class="mt-6 flex justify-end"><button type="button" class="btn btn-primary" @click="open = false">Got it</button></div>
            </div>
        </div>
    </template>
</div>
@endif
