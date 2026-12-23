{{-- The typing engine (public/js/typing-engine.js), and what to say on a device without a keyboard. The look is in resources/css/portal.css. --}}
@once
<script src="{{ asset('js/typing-engine.js') }}"></script>
<div class="note note--warn only-touch">@include('portal.i', ['i' => 'keys'])<div><p><b>This needs a real keyboard.</b> Open it on a laptop or a desktop computer, or connect a keyboard to your phone.</p></div></div>
@endonce
