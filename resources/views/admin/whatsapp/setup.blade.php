@if($next)
    <p class="text-dark-300 text-sm">You need a new SIM card that was never used with WhatsApp, your Facebook account, and a Visa or Mastercard. Do the steps in this order. You can stop and go on later: this page remembers where you are.</p>
@else
    <p class="text-dark-300 text-sm">Everything is connected.@if(!empty($phone['number'])) Messages are sent from <b class="text-white">{{ $phone['number'] }}</b>.@endif The platform checks the connection every morning and tells the team when something is wrong.</p>
@endif
<div class="space-y-3">
    @foreach(['app' => 'Make the app at Meta', 'number' => 'Add our phone number', 'ids' => 'Copy the two numbers of our account', 'token' => 'Make the access key', 'register' => 'Get the number ready to send', 'card' => 'Add the bank card',
        'webhook' => 'Let Meta report to us', 'published' => 'Publish the app', 'texts' => 'Send the texts to Meta', 'try' => 'Try it on your own phone', 'on' => 'Switch it on'] as $key => $title)
        @include('admin.whatsapp._step')
    @endforeach
</div>
<script>
    // An address with #step at its end opens that step.
    (function () { var d = document.getElementById(location.hash.slice(1)); if (d && d.tagName === 'DETAILS') { d.open = true; } })();
</script>
