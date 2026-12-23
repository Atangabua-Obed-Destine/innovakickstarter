{{-- Clock in and out with the QR code the team shows, while a session is open. --}}
@php $out = $attendanceRecord && !$attendanceRecord->clock_out_time; @endphp
<div class="note note--info">@include('portal.i', ['i' => 'camera'])
    <div><b>{{ !$attendanceRecord ? 'Clock in for today' : ($out ? 'You are clocked in since ' . $attendanceRecord->clock_in_time->format('H:i') : 'You clocked out at ' . $attendanceRecord->clock_out_time->format('H:i')) }}</b>
        <p class="muted">{{ !$attendanceRecord ? 'Scan the QR code the team shows.' : ($out ? 'Scan the code again when you leave.' : 'See you next time.') }}</p></div>
    @if(!$attendanceRecord || $out)
        <button type="button" class="b {{ $out ? '' : 'b--main' }}" data-scan="{{ route($out ? 'attendance.clock-out' : 'attendance.clock-in') }}">{{ $out ? 'Scan to clock out' : 'Scan to clock in' }}</button>
    @else<a class="b" href="{{ route('attendance.index') }}">My attendance</a>@endif
</div>
@if(!$attendanceRecord || $out)
<dialog class="win" id="scan" aria-labelledby="scan-t" style="width:420px">
    <div class="box__head"><h2 id="scan-t">Scan the QR code</h2><button type="button" class="end" data-close aria-label="Close">@include('portal.i', ['i' => 'x'])</button></div>
    <div class="box__in"><div id="reader" style="border-radius:var(--R);overflow:hidden;background:#000;aspect-ratio:1"></div><p class="muted" style="margin-top:12px" data-scan-says>Point your camera at the code on the team's screen.</p>
        <form method="POST" id="scan-form" hidden>@csrf<input type="hidden" name="token"></form></div>
</dialog>
@push('scripts')
<script src="{{ asset('vendor/html5-qrcode-2.3.8.min.js') }}"></script>
<script>
(function () {
    var win = document.getElementById('scan'), form = document.getElementById('scan-form'), says = win.querySelector('[data-scan-says]'), cam = null;
    function stop() { if (!cam) { return Promise.resolve(); } var c = cam; cam = null; return c.stop().then(function () { c.clear(); }).catch(function () {}); }
    win.addEventListener('close', stop);
    document.querySelector('[data-scan]').addEventListener('click', function () {
        form.action = this.dataset.scan; win.showModal();
        // iPhones need the window to stand still before the camera opens
        setTimeout(function () {
            cam = new Html5Qrcode('reader');
            cam.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 250, height: 250 }, aspectRatio: 1 }, function (text) {
                form.elements.token.value = text; says.textContent = 'Got it. One moment…'; stop().then(function () { form.submit(); });
            }).then(function () {
                var v = document.querySelector('#reader video');
                if (v) { v.setAttribute('playsinline', 'true'); v.play().catch(function () {}); }
            }).catch(function () { cam = null; says.textContent = 'The camera did not open. Allow the camera for this site in your browser, close other apps that use it, then try again.'; });
        }, 350);
    });
})();
</script>
@endpush
@endif
