{{-- One interview: when it is, or how it went, and what to do next. --}}
@extends('layouts.app')

@section('title', $interview->title ?? 'Mock interview')
@section('crumb', $interview->title ?? 'Interview')
@section('deep', '1')

@php
    $status = $interview->status?->value ?? 'pending';
    $ai = $interview->mode === \App\Enums\InterviewMode::AI;
    [$cls, $label] = match (true) {
        $status === 'completed' && $interview->scoring_status === 'queued' => ['s-wait', 'Being scored'],
        $status === 'completed' && $interview->waitsForScore() => ['s-wait', 'The scorecard comes later'],
        $status === 'completed' && $interview->score === null => ['s-lock', 'Not scored'],
        $status === 'completed' => ['s-done', 'Finished'],
        $status === 'cancelled' => ['s-lock', $interview->cancellation_reason === 'abandoned' ? 'Not finished, does not count' : 'Cancelled'],
        $status === 'no_show' => ['s-back', 'You were not there'],
        $status === 'in_progress' => ['s-go', 'In progress'],
        $status === 'scheduled' => ['s-open', 'Planned'],
        default => ['s-wait', 'Waiting for the team'],
    };
    // Older sessions (before the interview engine): one answer per question.
    $legacy = collect($interview->responses ?? [])->filter(fn ($r) => isset($r['question_index']))->keyBy(fn ($r) => (int) $r['question_index'])->sortKeys();
    $lesson = $interview->curriculumActivity;
    $name = $interview->title ?? 'Mock interview';
@endphp

@section('content')
<div class="page read-page">
    <header>
        <a class="les__up" href="{{ $lesson ? route('curriculum.activity.show', $lesson) : route('interviews.index') }}">@include('portal.i', ['i' => 'left']){{ $lesson ? 'Back to the lesson' : 'Mock interviews' }}</a>
        <div class="ph"><div><h1>{{ $name }}</h1>
            <p class="bench__facts"><span class="state {{ $cls }}">{{ $label }}</span><span>{{ $ai ? 'AI interviewer' : 'With a mentor' }}</span>@if($interview->is_practice)<span>Practice, does not count</span>@elseif($interview->isWarmUp())<span>Your warm-up</span>@endif @if($interview->completed_at)<span>{{ $interview->completed_at->format('j F Y, H:i') }}</span>@endif @if($interview->duration_minutes)<span>{{ $interview->duration_minutes }} {{ Str::plural('minute', $interview->duration_minutes) }}</span>@endif</p></div>
            @if($canCancel)<form class="ph__go" method="POST" action="{{ route('interviews.cancel', $interview) }}" onsubmit="return confirm('Cancel this interview? You can start a new one later.')">@csrf<button type="submit" class="b">Cancel it</button></form>@endif
        </div>
    </header>

    @if($ai && $status === 'in_progress')
        <section class="box asker"><span class="asker__k">@include('landing.kick', ['id' => 'iv'])</span>
            @if($isEngine)<div><h2>{{ empty($interview->plan['begun_at']) ? 'Your interview is ready' : 'You are in the middle of it' }}</h2><p class="muted">{{ empty($interview->plan['begun_at']) ? 'Read the short briefing first. The clock only starts when you say so.' : 'The clock keeps running.' }}</p></div><a class="b b--main b--l" href="{{ route('interviews.room', $interview) }}">{{ empty($interview->plan['begun_at']) ? 'Open the briefing' : 'Go on' }}</a>
            @else<div><h2>This one belongs to the old interview room</h2><p class="muted">It cannot be continued. Cancel it and start a new one: it does not count.</p></div>@endif
        </section>
    @elseif($ai && in_array($status, ['pending', 'scheduled'], true))
        <section class="box asker"><span class="asker__k">@include('landing.kick', ['id' => 'iv'])</span><div><h2>Your interview is ready</h2><p class="muted">Read the short briefing first. The clock only starts when you say so.</p></div>
            <form method="POST" action="{{ route('interviews.start', $interview) }}">@csrf<button class="b b--main b--l">Open the briefing</button></form></section>
    @elseif(!$ai && in_array($status, ['pending', 'scheduled'], true))
        <section class="box asker"><span class="rows__i">@include('portal.i', ['i' => $status === 'scheduled' ? 'calendar' : 'clock'])</span>
            @if($status === 'scheduled' && $interview->scheduled_at)
                <div><h2>{{ $interview->scheduled_at->format('l j F, H:i') }}</h2><p class="muted">With <b>{{ $interview->interviewer?->name ?? 'a mentor' }}</b>. Have your best project open, and be ready to say why you built it that way.</p>
                    @if($interview->meeting_link)<p class="small-t faint" style="overflow-wrap:anywhere">{{ $interview->meeting_link }}</p>@else<p class="small-t faint">The meeting link comes before the interview.</p>@endif</div>
                @if($interview->meeting_link)<a class="b b--main b--l" href="{{ $interview->meeting_link }}" target="_blank" rel="noopener">Join</a>@endif
            @else
                <div><h2>The team is planning it</h2><p class="muted">They choose a mentor, a time and a meeting link. You get a notification as soon as it is fixed.</p></div>
            @endif
        </section>
    @elseif(!$ai && $status === 'cancelled' && $interview->cancellation_reason && $interview->cancellation_reason !== 'abandoned')
        <p class="note">@include('portal.i', ['i' => 'info'])<span>This interview will not take place. Reason: {{ $interview->cancellation_reason }}</span></p>
    @elseif($status === 'no_show')
        <p class="note note--warn">@include('portal.i', ['i' => 'info'])<span>You were marked absent. It does not count. You can ask for a new one from the lesson.</span></p>
    @endif

    @if(!empty($standing) && $status === 'completed' && $interview->score !== null && !$standing['passed'])
        @if($standing['needs_mentor'])
            <p class="note note--warn">@include('portal.i', ['i' => 'users'])<span>You tried this interview {{ $standing['failed_count'] }} times. One talk with a person helps more than another try alone. <a class="text-link" href="{{ route('help.index') }}">Book a session with a mentor</a></span></p>
        @elseif($standing['retake_at'])
            <p class="note">@include('portal.i', ['i' => 'clock'])<span>You can take it again from <b>{{ $standing['retake_at']->format('l j F, H:i') }}</b>, with new questions. Until then, work on the first point below.</span></p>
        @endif
    @endif

    @if($status === 'completed' && $interview->scoring_status === 'queued')
        <section class="box empty" x-data="{ tries: 0 }" x-init="const t = setInterval(async () => { tries++; try { const r = await fetch('{{ route('interviews.score-status', $interview) }}', { headers: { Accept: 'application/json' } }); const d = await r.json(); if (d.ready || tries > 120) { clearInterval(t); location.reload(); } } catch (e) {} }, 4000)">
            <div class="empty__kick">@include('landing.kick', ['id' => 'wait'])</div><h2>Your scorecard is being written</h2><p>That takes a minute or two. You can leave: a notification tells you when it is here.</p><span class="dots" style="margin-top:12px"><i></i><i></i><i></i></span></section>
    @elseif($status === 'completed' && ($isEngine || !empty($interview->scorecard)))
        @include('fellow.interviews._report')
    @elseif($status === 'completed')
        {{-- Sessions from the earlier interview system --}}
        <section class="box asker"><div><h2>{{ $interview->score !== null ? rtrim(rtrim(number_format((float) $interview->score, 1), '0'), '.') . '/100' : 'Not scored' }}</h2><p class="muted" style="white-space: pre-line">{{ $interview->feedback ?: ($interview->score === null ? 'This interview could not be scored, so it does not count.' : '') }}</p></div></section>
        @if($legacy->isNotEmpty())
            <section class="box"><div class="box__head"><h2>Your answers</h2></div><ol class="qa">
                @foreach($legacy as $i => $a)
                    @php $ev = $a['evaluation'] ?? []; @endphp
                    <li><details @if($loop->first) open @endif><summary><i>{{ $i + 1 }}</i><span>{{ $a['question'] ?? '' }}</span><small>{{ is_numeric($ev['score'] ?? null) ? $ev['score'] . ' of 100' : '' }}</small>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                        <div class="qa__in"><p class="qa__me">{{ $a['response'] ?? '' }}</p>@if(!empty($ev['feedback']))<p class="muted">{{ $ev['feedback'] }}</p>@endif</div></details></li>
                @endforeach
            </ol></section>
        @endif
    @endif

    @if($status === 'completed')
        @include('portal.parts.onward', $interview->is_practice || !$lesson
            ? ['go' => ['icon' => 'mic', 'small' => 'When you are ready', 'title' => 'Practise once more', 'note' => 'New questions, the same scorecard. It never counts.', 'url' => route('interviews.index'), 'cta' => 'Interviews']]
            : ['go' => ['icon' => 'book', 'small' => 'Back to your chapter', 'title' => $lesson->title, 'note' => 'See what this interview means for your lesson.', 'url' => route('curriculum.activity.show', $lesson), 'cta' => 'Open the lesson']])
    @endif
</div>
@endsection
