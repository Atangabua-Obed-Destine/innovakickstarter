{{-- "Get reminders on this phone": on the dashboard, only where this browser can receive notifications and
     they are not on yet. On iPhone and iPad that is only inside the installed app (the install card comes
     first there). "Not now" hides it for 14 days. Never while an admin is looking at a fellow's account. --}}
@php
    $push = app(\App\Services\PushService::class);
    // They agreed when the portal was at the website's address: a phone asks once for every address.
    $before = \App\Support\Portals::on() && \App\Models\PushSubscription::where('user_id', auth()->id())->whereNull('address')->exists();
@endphp
@if($push->enabled() && !session()->has('impersonate_original_id'))
<section id="push-card" hidden class="card p-4 sm:p-5" aria-labelledby="push-title">
    <div class="flex items-start gap-4">
        <span class="w-12 h-12 rounded-xl shrink-0 bg-primary-500/15 flex items-center justify-center text-2xl" aria-hidden="true">🔔</span>
        <div class="flex-1 min-w-0">
            <h2 id="push-title" class="text-white font-semibold">{{ $before ? 'Turn your reminders on again' : 'Get reminders on this phone' }}</h2>
            <p data-text class="text-dark-300 text-sm mt-0.5">{{ $before ? 'The portal has a new address, and your phone asks once for every address. ' : '' }}One reminder in the evening if something is left on your list, before your streak ends. And messages from the team. Nothing else.</p>
            <p data-error hidden class="text-amber-300 text-sm mt-2"></p>
            <div data-buttons class="mt-3 flex flex-wrap gap-2">
                <button type="button" data-on class="btn btn-primary btn-sm">Turn on reminders</button>
                <button type="button" data-later class="btn btn-secondary btn-sm">Not now</button>
            </div>
        </div>
    </div>
</section>
<script>
(function () {
    var card = document.getElementById('push-card'), KEY = 'iks-push-later';
    var publicKey = @json($push->publicKey());
    var saveUrl = @json(route('push.store'));
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var error = card.querySelector('[data-error]');
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) { return; }

    function later() { try { return Date.now() < parseInt(localStorage.getItem(KEY) || '0', 10); } catch (e) { return false; } }
    function key(s) {
        var pad = '='.repeat((4 - s.length % 4) % 4), raw = atob((s + pad).replace(/-/g, '+').replace(/_/g, '/'));
        var out = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) { out[i] = raw.charCodeAt(i); }
        return out;
    }
    function save(sub) {
        return fetch(saveUrl, { method: 'POST', credentials: 'same-origin', body: JSON.stringify(sub),
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token } })
            .then(function (r) { if (!r.ok) { throw new Error('save'); } });
    }
    function done() {
        card.querySelector('[data-buttons]').hidden = true;
        card.querySelector('#push-title').textContent = 'Reminders are on for this phone ✓';
        card.querySelector('[data-text]').textContent = 'You can switch them off any time in your phone\'s settings for this app.';
        setTimeout(function () { card.hidden = true; }, 6000);
    }

    navigator.serviceWorker.ready.then(function (reg) {
        return reg.pushManager.getSubscription().then(function (sub) {
            if (sub && Notification.permission === 'granted') { save(sub.toJSON()).catch(function () {}); return; } // already on: keep the server in step
            if (Notification.permission === 'denied' || later()) { return; }
            card.hidden = false;

            card.querySelector('[data-later]').addEventListener('click', function () {
                try { localStorage.setItem(KEY, String(Date.now() + 14 * 86400000)); } catch (e) {}
                card.hidden = true;
            });
            card.querySelector('[data-on]').addEventListener('click', function () {
                error.hidden = true;
                Notification.requestPermission().then(function (answer) {
                    if (answer !== 'granted') {
                        error.textContent = answer === 'denied' ? 'Notifications are blocked for this site. You can allow them in your browser or phone settings.' : 'No problem. You can turn them on later.';
                        error.hidden = false;
                        return;
                    }
                    return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(publicKey) })
                        .then(function (s) { return save(s.toJSON()); })
                        .then(done);
                }).catch(function () {
                    error.textContent = 'That did not work on this phone. Please try again later.';
                    error.hidden = false;
                });
            });
        });
    }).catch(function () {});
})();
</script>
@endif
