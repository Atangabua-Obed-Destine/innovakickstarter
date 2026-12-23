{{-- Once a day, on the first page of the day: what today asks for. @param array $opened plan, yesterday --}}
@php $plan = $opened['plan']; $week = $plan['week']; $open = array_filter($plan['tasks'], fn ($t) => !$t['done']); @endphp
<dialog class="win guide" id="today-window" data-auto aria-labelledby="today-window-title">
    <div class="guide__top"><span class="face-kick" aria-hidden="true">@include('landing.kick', ['id' => 'day'])</span><div><h2 id="today-window-title">{{ \App\Support\Portal::greeting() }}, {{ explode(' ', trim(auth()->user()->name))[0] }}</h2>
        <p class="muted">{{ $plan['left'] }} {{ Str::plural('thing', $plan['left']) }} for today, about {{ $plan['minutes'] }} minutes.</p></div></div>
    @if(!empty($opened['yesterday']))@include('partials.yesterday-note', ['yesterday' => $opened['yesterday']])@endif
    <ul class="guide__do">@foreach($open as $t)<li><i class="lsn s-open">@include('portal.i', ['i' => 'circle'])</i><div><b>{{ $t['title'] }}</b></div><span class="faint">{{ $t['minutes'] }} min</span></li>@endforeach</ul>
    @if($plan['hold'] === 'penalty')
        <div class="note note--bad">@include('portal.i', ['i' => 'lock'])<div><p>Your progress is on hold because of an unpaid weekly-bar fee. <a class="text-link" href="{{ route('standing.show') }}">See what to do</a></p></div></div>
    @elseif($week && $week['state'] === 'tight')
        <div class="note note--warn">@include('portal.i', ['i' => 'ruler'])<div><p>Weekly bar: you still need {{ $week['text'] }} this week. Missing it means {{ $week['stake'] }}.</p></div></div>
    @elseif($week && $week['state'] === 'missed')
        <div class="note note--warn">@include('portal.i', ['i' => 'ruler'])<div><p>This week's bar can't be met any more. If you had a serious reason, <a class="text-link" href="{{ route('help.index') }}">tell the team now</a>.</p></div></div>
    @endif
    <footer><button type="button" class="b" data-close>Later</button><a class="b b--main" href="{{ $plan['next']['url'] }}">Start with the first one @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a></footer>
</dialog>
