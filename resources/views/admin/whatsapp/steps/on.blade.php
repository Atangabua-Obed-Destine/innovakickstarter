@if($mode === 'on')
    <p>WhatsApp is on. Fellows are asked on their next visit, and only those who say yes get messages.</p>
@else
    <p>Fellows are then asked once, on their next visit: "Do you want your news on WhatsApp?" Only those who say yes get messages. You can switch it off again at any time.</p>
    <form method="POST" action="{{ route('admin.whatsapp.mode') }}">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="on"><button class="btn btn-primary text-sm" name="mode" value="on" @disabled($next !== 'on')>Switch it on</button></form>
    @if($next !== 'on')<p class="text-dark-400">Possible when the steps above are done.</p>@endif
@endif
