@php $secret = $rows['whatsapp_app_secret']['is_set']; @endphp
<div class="space-y-3">
    <p><b class="text-white">1. The app secret.</b> In your Meta app open <b>App settings → Basic</b>. Beside <b>App secret</b> press <b>Show</b>, copy it and save it here. With it the platform knows that a report really comes from Meta.</p>
    <form method="POST" action="{{ route('admin.whatsapp.keys') }}" class="space-y-3">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="webhook">
        @include('admin.whatsapp._key', ['k' => 'whatsapp_app_secret', 'row' => $rows['whatsapp_app_secret'], 'hint' => '32 letters and numbers'])
        <button class="btn {{ $secret ? 'btn-secondary' : 'btn-primary' }} text-sm">Save</button>
    </form>
</div>
<div>
    <p><b class="text-white">2. Our address.</b> In the app open <b>WhatsApp → Configuration</b>. Beside <b>Webhook</b> press <b>Edit</b>, paste these two, and press <b>Verify and save</b>.</p>
    @include('admin.whatsapp._copy', ['label' => 'Callback URL', 'text' => route('whatsapp.webhook')])
    @include('admin.whatsapp._copy', ['label' => 'Verify token', 'text' => $word])
    @if($verified)<p class="text-green-400 mt-2">Meta has checked this address.</p>@endif
    <p class="mt-3">On the same page, under <b>Webhook fields</b>, switch these on:</p>
    <p class="mt-1 flex flex-wrap gap-2">@foreach(\App\Services\WhatsApp\Setup::EVENTS as $e)<code class="text-dark-100 bg-dark-800 px-1.5 py-0.5 rounded text-xs break-all">{{ $e }}</code>@endforeach</p>
</div>
<div>
    <p><b class="text-white">3. The connection.</b> Press this button, so that Meta sends us the reports of our own number.</p>
    <form method="POST" action="{{ route('admin.whatsapp.connect') }}" class="mt-2">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="webhook"><button class="btn {{ $connected ? 'btn-secondary' : 'btn-primary' }} text-sm">{{ $connected ? 'Connect again' : 'Connect' }}</button></form>
</div>
<form method="POST" action="{{ route('admin.whatsapp.word') }}" onsubmit="return confirm('Make a new verify token? You will have to paste it into Meta again.')">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="webhook"><button class="text-dark-400 hover:text-white underline text-left">Somebody saw the verify token: make a new one</button></form>
