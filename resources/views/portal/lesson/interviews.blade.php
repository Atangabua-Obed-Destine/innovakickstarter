{{-- Interview lessons: what kind of interview, and every try with its score. --}}
@php $mode = $interviewConfig['mode'] ?? 'ai'; $warm = !empty($interviewConfig['warm_up']); @endphp
<section class="box">
    <div class="box__head"><h2>About this interview</h2></div>
    <ul class="checks">
        <li><i>@include('portal.i', ['i' => 'talk'])</i><span><b>{{ \App\Enums\InterviewType::tryFrom($interviewConfig['type'] ?? 'behavioral')?->label() ?? 'Behavioral' }}</b><small>{{ ['human' => 'With a mentor from the team', 'peer' => 'With a classmate'][$mode] ?? 'The interviewer writes, you answer out loud' }}{{ !empty($interviewConfig['difficulty']) ? '. Level: ' . $interviewConfig['difficulty'] : '' }}</small></span></li>
        <li><i>@include('portal.i', ['i' => 'target'])</i><span>@if($warm)<b>A warm-up, without a pass mark</b><small>Answer at least half of the questions as well as you can: it counts, whatever the score. You still get the full scorecard, so you know what the next interview listens for.</small>@else<b>{{ $minScore }} out of 100 to pass</b><small>{{ $requiredCount > 1 ? "In {$requiredCount} interviews. " : '' }}Not passed? You can take it again after 24 hours, with new questions.</small>@endif</span></li>
    </ul>
</section>
@if($interviewSessions->isNotEmpty())
    <section class="box">
        <div class="box__head"><h2>Your tries</h2></div>
        <ul class="checks">
            @foreach($interviewSessions as $s)
                @php
                    $is = $s->status->value ?? (string) $s->status;
                    $score = $s->score !== null ? (float) $s->score : null;
                    $good = $s->reached($minScore, $warm);
                    // Sent back by the reviewer: this try is behind them, only a new one counts.
                    $behind = $progress?->status === \App\Enums\CurriculumStatus::REJECTED && $progress->reviewed_at && $s->completed_at?->lte($progress->reviewed_at);
                    $good = $good && !$behind;
                    $wait = $s->waitsForScore();
                    $is = $is === 'completed' && $score === null ? ($wait === 'queued' ? 'scoring' : ($wait ? 'later' : 'not_scored')) : ($is === 'cancelled' && $s->cancellation_reason === 'abandoned' ? 'abandoned' : $is);
                    $says = ['completed' => $behind ? 'Your reviewer asks for a new one' : ($warm ? ($good ? 'It counts' : 'Too few answers') : ($good ? 'Passed' : 'Below ' . $minScore)), 'later' => 'The scorecard comes later', 'not_scored' => 'Not scored', 'scoring' => 'Scoring…', 'abandoned' => 'Left early, does not count', 'no_show' => 'Missed', 'in_progress' => 'In progress'][$is] ?? Str::ucfirst(str_replace('_', ' ', $is));
                @endphp
                <li class="{{ $is === 'completed' ? ($good ? 'is-ok' : 'is-must') : '' }}">
                    <i aria-hidden="true">@include('portal.i', ['i' => $is === 'completed' ? ($good ? 'check' : 'x') : 'clock'])</i>
                    <span><b>{{ $is === 'completed' ? round($score) . ' out of 100' : $says }}</b><small>{{ $s->created_at?->format('j F Y, H:i') }}{{ $s->duration_minutes ? ' · ' . $s->duration_minutes . ' min' : '' }}{{ $is === 'completed' ? ' · ' . $says : '' }}</small></span>
                    @if(!in_array($is, ['abandoned', 'cancelled', 'no_show'], true))<a class="text-link" href="{{ $is === 'in_progress' && $s->mode === \App\Enums\InterviewMode::AI ? route('interviews.room', $s) : route('interviews.show', $s) }}">{{ $is === 'in_progress' ? 'Continue' : 'See it' }}</a>@endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
