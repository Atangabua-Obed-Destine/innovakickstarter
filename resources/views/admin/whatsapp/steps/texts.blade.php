{{-- Only the texts of the groups that are switched on have to be approved. --}}
@php $need = collect($texts)->where('on', true); $ok = $need->where('ok', true)->count(); $sent = collect($texts)->whereNotNull('status')->count(); @endphp
<p>WhatsApp only lets us write first with texts that Meta has read and approved. We have {{ count($texts) }}. This button sends all of them; you do not have to copy anything. <a class="text-primary-400 hover:underline" href="{{ route('admin.whatsapp.index', ['tab' => 'texts']) }}">Read them first</a></p>
<div class="flex flex-wrap items-center gap-3">
    @if($sent < count($texts))<form method="POST" action="{{ route('admin.whatsapp.texts') }}">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="texts"><button class="btn btn-primary text-sm">Send the texts to Meta</button></form>@endif
    @if($sent)<form method="POST" action="{{ route('admin.whatsapp.check') }}">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="texts"><button class="btn btn-secondary text-sm">Ask Meta again</button></form>
        <span class="{{ $ok === $need->count() ? 'text-green-400' : 'text-dark-300' }}">{{ $ok }} of {{ $need->count() }} approved</span>@endif
</div>
@php $wrong = $need->filter(fn ($t) => $t['status'] && !$t['ok'] && !in_array($t['status'], ['PENDING', 'IN_APPEAL'], true)); @endphp
@foreach($wrong as $t)
    <p class="text-amber-300">"{{ \Illuminate\Support\Str::limit($t['example'], 90) }}": {{ $t['label'] }}{{ $t['reason'] ? ' (' . $t['reason'] . ')' : '' }}</p>
@endforeach
@if($wrong->isNotEmpty())
    <p>What to do: open the text in <a class="text-primary-400 hover:underline" href="https://business.facebook.com/wa/manage/message-templates/" target="_blank" rel="noopener noreferrer">WhatsApp Manager → Message templates</a>, change it there (keep every @{{1}} and @{{2}}) or ask Meta to look again, then press "Ask Meta again" here. You can also go on without it: switch its group off on the <a class="text-primary-400 hover:underline" href="{{ route('admin.whatsapp.index', ['tab' => 'texts']) }}">Messages</a> tab.</p>
@endif
<details class="text-dark-300"><summary class="cursor-pointer text-dark-400 hover:text-white">The exact texts, with the places for names and dates</summary>
    <ul class="mt-2 space-y-2">@foreach($texts as $t)<li class="break-words"><code class="text-dark-400 text-xs">{{ $t['name'] }}</code><br>{{ $t['text'] }}</li>@endforeach</ul>
</details>
<p class="text-dark-400">Most answers come within minutes, some take a day. This step turns green by itself.</p>
