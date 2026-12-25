{{-- Today: the fellow's short list, at the top of home. Tasks tick themselves (TodayService).
     $today from plan(), $yesterday from yesterday(), $tip one insight from CoachService, $about one about the next task itself. --}}
@php $week = $today['week']; $tip = $tip ?? null; $about = $about ?? null; @endphp
<section id="today" class="box today {{ $class ?? '' }}" aria-labelledby="today-title" data-today="{{ now()->toDateString() }}">
    <div class="stripe in" aria-hidden="true"><div class="stripe__in">@foreach(['#1b5fb4', '#8fb5f0', '#0ea5e9', '#ff9a4d', '#10b981', '#f59e0b'] as $c)<i style="--s:{{ $c }}"></i>@endforeach</div></div>
    <div class="today__head">
        @if($today['total'])
            <div class="dial" style="--v:{{ round($today['done'] / $today['total'], 3) }}" role="img" aria-label="{{ $today['done'] }} of {{ $today['total'] }} done"><svg viewBox="0 0 44 44"><circle cx="22" cy="22" r="18"/><circle class="dial__v" cx="22" cy="22" r="18"/></svg><b>{{ $today['done'] }}/{{ $today['total'] }}</b></div>
        @endif
        <div class="today__t"><h2 id="today-title">Today</h2>
            <p data-today-says>@if($today['total'] === 0)Nothing is open for you right now.@elseif($today['left'] === 0)All done. See you tomorrow!@else{{ $today['left'] }} {{ Str::plural('thing', $today['left']) }} {{ $today['done'] ? 'left' : 'to do' }}, about {{ $today['minutes'] }} minutes {{ "" }}@endif</p></div>
        @if($today['left'] > 1)
            <div class="time" role="group" aria-label="How much time do you have?"><span>I have</span>@foreach([5, 15, 30] as $m)<button type="button" data-time="{{ $m }}" aria-pressed="false">{{ $m }} min</button>@endforeach</div>
        @endif
    </div>

    @if(!empty($yesterday))@include('partials.yesterday-note', ['yesterday' => $yesterday, 'in' => true])@endif

    @if($today['hold'] === 'penalty')
        <div class="note note--bad note--in">@include('portal.i', ['i' => 'lock'])<div><b>Your progress is on hold</b><p>You missed the weekly bar and have a fee to settle. Until then you can learn and practise, but you can't start or submit work. If you had a serious reason, write to the team.</p></div><a href="{{ route('standing.show') }}" class="b">See what to do</a></div>
    @elseif($today['hold'] === 'team')
        @php $teamHold = app(\App\Services\SanctionService::class)->activeHold(auth()->user()); @endphp
        <div class="note note--warn note--in">@include('portal.i', ['i' => 'lock'])<div><b>The team has put your progress on hold{{ $teamHold?->ends_at ? ' until ' . $teamHold->ends_at->format('j M Y') : '' }}</b><p>Reason: {{ $teamHold?->reason }} You can learn and practise, but you can't start or submit work until the hold ends. Questions? <a class="text-link" href="{{ route('help.index') }}">Write to the team</a>.</p></div></div>
    @endif

    @if($tip && $tip['url'])
        <a class="hint" href="{{ $tip['url'] }}">@include('portal.i', ['i' => $tip['mood'] === 'good' ? 'spark' : 'target'])<span class="hint__t"><b>{{ $tip['title'] }}.</b> {{ $tip['why'] }}</span><span class="text-link">{{ $tip['cta'] }}</span></a>
    @endif

    @foreach($today['tasks'] as $task)
        @php
            $next = !$task['done'] && $today['next'] && $task['key'] === $today['next']['key'];
            $say = $next && $about ? $about : null;
            $url = $say ? $about['url'] : $task['url'];
        @endphp
        <div class="do {{ $task['done'] ? 'is-done' : '' }} {{ $next ? 'is-next' : '' }}" data-key="{{ $task['key'] }}" data-minutes="{{ $task['minutes'] }}">
            <span class="do__tick" aria-hidden="true"><svg viewBox="0 0 16 16"><path d="M3.500 8.500l3 3 6-7"/></svg></span>
            <div class="do__text"><p class="do__t"><a href="{{ $url }}">{{ $task['title'] }}</a>@if($task['done'])<span class="sr"> (done)</span>@endif</p><p class="do__n">{{ $task['note'] }}</p>@if($say)<p class="do__k">@include('portal.i', ['i' => 'spark'])<span><b>{{ $say['title'] }}.</b> {{ $say['why'] }}</span></p>@endif</div>
            @unless($task['done'])<span class="do__min">@include('portal.i', ['i' => 'clock']){{ $task['minutes'] }} min</span>@endunless
            @if($next)<a href="{{ $url }}" class="b b--main" aria-label="{{ $task['cta'] }}: {{ $task['title'] }}">{{ $task['cta'] }} @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
            @else<span class="do__arrow" aria-hidden="true">@include('portal.i', ['i' => 'right'])</span>@endif
        </div>
    @endforeach

    @if($week)
        @php $until = $week['days_left'] === 1 ? 'Today is the last day' : $week['days_left'] . ' days left'; @endphp
        <div class="today__low {{ ['met' => 'is-ok', 'ok' => '', 'tight' => 'is-warn', 'missed' => 'is-bad'][$week['state']] }}">@include('portal.i', ['i' => 'ruler'])<p>
            @switch($week['state'])
                @case('met') Weekly bar: done for this week. @break
                @case('ok') This week you still need {{ $week['text'] }}. {{ $until }}. @break
                @case('tight') You still need {{ $week['text'] }} this week. {{ $until }}. Missing it means {{ $week['stake'] }}. @break
                @case('missed') This week's bar can't be met any more. That means {{ $week['stake'] }}. If you had a serious reason, tell the team now. @break
            @endswitch</p>
            <a class="text-link" href="{{ route($week['state'] === 'missed' ? 'help.index' : 'standing.show') }}">{{ $week['state'] === 'missed' ? 'Write to the team' : 'My weekly bar' }}</a></div>
    @endif
</section>
