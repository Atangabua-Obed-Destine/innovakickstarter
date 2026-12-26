{{-- Mock interviews: who interviews you, practise now, how your scores move, and every interview so far. --}}
@extends('layouts.app')

@section('title', 'Mock interviews')

@php
    $perDay = \App\Services\Interview\InterviewEngine::PRACTICE_PER_DAY;
    $S = \App\Enums\InterviewStatus::class;
    $says = function ($s) use ($S, $sentBack) {
        if ($s->isBehind($sentBack)) return 'Your reviewer asks for a new one';
        if ($s->status === $S::CANCELLED) return $s->cancellation_reason === 'abandoned' ? 'Not finished, does not count' : 'Cancelled';
        if ($s->status === $S::NO_SHOW) return 'You were not there';
        if ($s->score === null) return ['queued' => 'Being scored now', 'later' => 'The scorecard comes later', 'person' => 'The team is scoring it'][$s->waitsForScore()] ?? 'Not scored';
        if ($s->isWarmUp()) return $s->reached() ? 'Your warm-up, it counts' : 'Your warm-up, too few answers to count';
        return $s->hire_signal ? \App\Services\Interview\BlueprintService::signalLabel($s->hire_signal) : 'Scored';
    };
    $who = $persona['name'] ?? null;
    $first = $who ? collect(explode(' ', preg_replace('/^(Mr|Mrs|Ms|Dr)\.?\s+/', '', $who)))->last() : null;
    $initials = $who ? collect(explode(' ', preg_replace('/^(Mr|Mrs|Ms|Dr)\.?\s+/', '', $who)))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->join('') : '';
    $weak = $parts[0] ?? null;
@endphp

@section('content')
@php $hold = \App\Support\Portal::hold(auth()->user()); @endphp
<div class="page">
    <header class="ph"><div><h1>Mock interviews</h1><p>The kind of interview employers really hold, at your level. You read the question, answer out loud, and get a scorecard that says what a strong answer has.</p></div></header>

    <div class="two">
        <div>
            <section class="box pick">
                <div class="pick__in">
                    @if($who)<div class="meet"><span class="face face--xl" aria-hidden="true">{{ $initials }}</span><div><b>{{ $who }}</b><small>{{ $persona['title'] ?? 'Your interviewer' }}</small></div></div>@endif
                    <h2>{{ $practiceMilestone ? 'Practise on what you know so far' : 'Practise an interview' }}</h2>
                    <p class="muted">@if($track){{ $practiceMilestone ? 'Questions up to "' . $practiceMilestone->title . '". ' : '' }}The same room and the same scorecard as the real one, but it never counts. Nobody else sees a bad day.@else Choose your track first: the questions follow your chapter.@endif</p>
                    <p class="bench__facts"><span class="kind">@include('portal.i', ['i' => 'mic'])A microphone</span><span>a quiet place</span><span>full screen</span><span>{{ $practiceLeft }} of {{ $perDay }} practice interviews left today</span></p>
                    @if($track && $hold)@include('portal.parts.hold')@elseif($track && $practiceLeft > 0)<form class="acts" method="POST" action="{{ route('interviews.practice') }}">@csrf<button type="submit" class="b b--main b--l">Start a practice interview</button></form>@elseif($track)<p class="tells">@include('portal.i', ['i' => 'moon'])<span>That was enough for one day. Read your scorecards again, and come back tomorrow.</span></p>@endif
                </div>
                <span class="pick__k">@include('landing.kick', ['id' => 'talk', 'full' => true])</span>
            </section>

            @if($active->isNotEmpty())
                <section>
                    <h2 class="h2">Waiting for you</h2>
                    <ul class="box rows">
                        @foreach($active as $s)
                            @php $ai = $s->mode === \App\Enums\InterviewMode::AI; $began = !empty($s->plan['begun_at']); $planned = $s->status === $S::SCHEDULED && $s->scheduled_at; @endphp
                            <li><div class="rows__r"><span class="rows__i">@include('portal.i', ['i' => $ai ? 'mic' : 'users'])</span>
                                <span class="rows__t"><b>{{ $s->title ?? 'Mock interview' }}</b><small>@if($ai){{ $s->is_practice ? 'Practice. ' : '' }}{{ $began ? 'You are in the middle of it' : 'Ready when you are' }}@elseif($planned)With {{ $s->interviewer?->name ?? 'a mentor' }}, {{ $s->scheduled_at->format('l j F, H:i') }}@else With a mentor, waiting for the team to schedule it @endif</small></span>
                                @if($ai && $s->status === $S::IN_PROGRESS && $s->engine_version)<a class="b b--main" href="{{ route('interviews.room', $s) }}">{{ $began ? 'Go on' : 'Open the room' }}</a>
                                @elseif($planned && $s->meeting_link)<a class="b b--main" href="{{ $s->meeting_link }}" target="_blank" rel="noopener">Join</a><a class="b" href="{{ route('interviews.show', $s) }}">Details</a>
                                @else<a class="b" href="{{ route('interviews.show', $s) }}">Details</a>@endif</div></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section>
                <h2 class="h2">Your interviews</h2>
                @if($past->isNotEmpty())
                    <ul class="box rows">
                        @foreach($past as $s)
                            @php $ok = $s->reached() && !$s->isBehind($sentBack); @endphp
                            <li><a class="rows__r" href="{{ route('interviews.show', $s) }}"><span class="rows__i {{ $ok ? 'is-done' : '' }}">@include('portal.i', ['i' => $ok ? 'check' : ($s->mode === \App\Enums\InterviewMode::AI ? 'mic' : 'users')])</span>
                                <span class="rows__t"><b>{{ $s->title ?? 'Mock interview' }}</b><small>{{ ($s->completed_at ?? $s->created_at)?->format('j F Y') }}{{ $s->is_practice ? ', practice' : '' }}. {{ $says($s) }}</small></span>
                                @if($s->score !== null)<span class="rows__e"><b>{{ round((float) $s->score) }}</b>of 100</span>@endif</a></li>
                        @endforeach
                    </ul>
                @else
                    <div class="box empty"><h3>No interview yet</h3><p>The first one is always the hardest. In practice it costs you nothing.</p></div>
                @endif
            </section>
        </div>

        <aside>
            @if($chapter)
                <section class="box side"><div class="box__head"><h2>In your chapter</h2></div><div class="box__in">
                    <p><b class="ink">{{ $chapter['activity']->title }}</b></p>
                    <p class="muted small-t">{{ ['done' => $chapter['warm_up'] ? 'You did it. Well done.' : 'You passed it. Well done.', 'sent' => 'You did it. A person looks at it now.', 'open' => 'It is open. This one counts for Chapter ' . $chapter['chapter'] . '.', 'later' => 'It comes at the end of Chapter ' . $chapter['chapter'] . '. This one counts.'][$chapter['state']] }}@if($chapter['warm_up'] && in_array($chapter['state'], ['open', 'later'], true)) It is your warm-up: no pass mark, every honest try counts.@endif</p>
                    @if($chapter['state'] !== 'done')<p class="small-t"><a class="text-link" href="{{ route('curriculum.activity.show', $chapter['activity']) }}">Open the lesson</a></p>@endif
                </div></section>
            @endif
            @if(count($trend) > 1)
                @php $line = collect($trend)->where('warm_up', false)->last()['pass'] ?? null; $up = $trend[count($trend) - 1]['score'] - $trend[0]['score']; @endphp
                <section class="box side"><div class="box__head"><h2>How your scores move</h2></div><div class="box__in">
                    <div class="speed speed--s">@if($line)<span class="speed__t" style="bottom: {{ $line }}%"><i>{{ $line }}</i></span>@endif @foreach($trend as $t)<a href="{{ $t['url'] }}" class="{{ $t['passed'] ? 'is-over' : '' }}" style="height: {{ max(4, $t['score']) }}%" data-tip="{{ $t['score'] }} of 100, {{ $t['date'] }}{{ $t['practice'] ? ', practice' : ($t['warm_up'] ? ', your warm-up' : '') }}" aria-label="{{ $t['title'] }}: {{ $t['score'] }} of 100"></a>@endforeach</div>
                    <p class="muted small-t">{{ $up >= 5 ? "{$up} points more than your first one here." : ($up <= -5 ? 'The last one was harder. That happens: the questions grow with your chapters.' : 'Steady. The next step up usually comes from one part, see below.') }}{{ $line ? ' The line is the pass mark.' : '' }}</p>
                </div></section>
            @endif
            @if($weak)
                <section class="box side"><div class="box__head"><h2>Where to win points</h2></div><div class="box__in">
                    <ul class="bars">@foreach($parts as $p)<li class="{{ $loop->first ? 'is-low' : '' }}"><span>{{ $p['label'] }}</span><b>{{ $p['score'] }}</b><i><u style="width: {{ max(3, $p['score']) }}%"></u></i></li>@endforeach</ul>
                    <p class="muted small-t">Across your last interviews, <b class="ink">{{ Str::lower($weak['label']) }}</b> has the most room.{{ $weak['says'] ? ' Now: ' . rtrim(Str::lcfirst($weak['says']), '.') . '.' : '' }}</p>
                </div></section>
            @endif
            <section class="box side"><div class="box__head"><h2>What it is like</h2></div><div class="box__in"><ul class="dots-in">
                <li>One question at a time, each with its own clock.</li>
                <li>{{ $first ? "{$first} may ask back" : 'The interviewer may ask back' }}, also about your own project.</li>
                <li>You speak, your words appear, and you can fix what was heard wrong.</li>
                <li>Code and SQL have an editor, and you can run them.</li>
                <li>No camera. Leaving full screen and pasting are noted for your reviewer.</li>
                <li>Your first one is a warm-up: no pass mark and no waiting. Later: not passed? You can try again after 24 hours, with new questions.</li>
            </ul></div></section>
        </aside>
    </div>
</div>
@endsection
