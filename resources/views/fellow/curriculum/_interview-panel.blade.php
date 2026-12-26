{{--
    Interview lesson, in progress: start, continue, wait for the mentor, or take it again later.
    Needs: $activity, $activeSession, $interviewStanding, $minScore, $requiredCount, $bestScore, $completedSessions
--}}
@php
    $standing = $interviewStanding ?? [];
    $retakeAt = $standing['retake_at'] ?? null;
    $isHuman = in_array($activity->interview_config['mode'] ?? 'ai', ['human', 'peer'], true);
    $tried = $completedSessions->isNotEmpty();
    $warm = !empty($standing['warm_up']);
    $wait = $activeSession ? null : ($standing['waiting'] ?? null);
    $back = ($progress?->status ?? null) === \App\Enums\CurriculumStatus::REJECTED; // a reviewer asked for a new one: only tries since then count
@endphp
@if($back && empty($standing['passed']) && !$wait)
    <p><b>Your reviewer asks you to take it again.</b></p>
    @if($progress->review_notes)<div class="says-it">{!! nl2br(e($progress->review_notes)) !!}</div>@endif
@endif
<h2 class="box__t">{{ !empty($standing['passed']) ? ($warm ? 'Your warm-up is done' : 'You passed') : ($wait ? ($wait === 'queued' ? 'Your interview is being scored' : 'Your scorecard comes later') : ($activeSession ? 'Your interview is open' : ($retakeAt ? 'Not passed this time' : ($isHuman ? 'An interview with a mentor' : ($tried ? 'Ready for another try' : ($warm ? 'Your first interview is a warm-up' : 'Ready when you are')))))) }}</h2>
<p class="muted">
    @if(!empty($standing['passed'])) Your interview is with a reviewer now.
    @elseif($wait === 'queued') That takes a minute or two. A message tells you when your scorecard is here.
    @elseif($wait === 'later') Your answers are saved. The scoring did not work just now, and it is tried again by itself. You do not have to do anything.
    @elseif($wait === 'person') Your answers are saved. A person on the team gives the score, and you get a message. You do not have to do anything.
    @elseif($retakeAt) You can take it again 24 hours after your last try, with new questions. Work on the next steps in your scorecard first.
    @elseif($activeSession && $activeSession->mode !== \App\Enums\InterviewMode::AI)
        @if($activeSession->status === \App\Enums\InterviewStatus::SCHEDULED && $activeSession->scheduled_at){{ $activeSession->scheduled_at->format('l j F, H:i') }} with {{ $activeSession->interviewer?->name ?? 'a mentor' }}.@if($activeSession->meeting_link) <a class="text-link" href="{{ $activeSession->meeting_link }}" target="_blank" rel="noopener">Meeting link</a>@endif
        @else Waiting for the team to choose a mentor, a time and a meeting link. You get a message.
        @endif
    @elseif($isHuman) Ask for it, and the team finds a mentor and a time for you.
    @else @if($warm)There is no pass mark. Answer at least half of the questions as well as you can, and it counts, whatever the score. @endif The interviewer writes and you answer out loud (code and SQL in an editor). Full screen, no camera. You need a quiet place.
    @endif
</p>
@if(($standing['counted'] ?? 0) > 0 && !($warm && !empty($standing['passed'])))
    <ul class="marks"><li><span class="marks__n">Your best score</span><span class="meter" style="--v: {{ min(100, round($bestScore)) }}%"><i class="{{ !$warm && $bestScore < $minScore ? 'is-low' : '' }}"></i></span><b>{{ round($bestScore) }}</b><small>{{ $warm ? 'You answered too few questions for it to count.' : $minScore . ' is enough to pass' . ($requiredCount > 1 ? ", in {$requiredCount} interviews" : '') . '. Tries that count: ' . ($standing['counted'] ?? 0) . '.' }}</small></li></ul>
@endif
<div class="acts">
    @if($activeSession && $activeSession->mode === \App\Enums\InterviewMode::AI)
        <a class="b b--main" href="{{ route('interviews.room', $activeSession) }}">{{ empty($activeSession->plan['begun_at']) ? 'Open the briefing' : 'Continue interview' }}</a>
        @if(empty($activeSession->plan['begun_at']))
            <form action="{{ route('interviews.cancel', $activeSession) }}" method="POST" onsubmit="return confirm('Cancel this interview before it starts?');">@csrf<button type="submit" class="b">Cancel</button></form>
        @endif
    @elseif($activeSession)
        <a class="b b--main" href="{{ route('interviews.show', $activeSession) }}">See the interview</a>
    @elseif($wait)
        <a class="b b--main" href="{{ route('interviews.show', $standing['waiting_id']) }}">See the interview</a>
        @if($wait !== 'queued' && !$retakeAt)<form action="{{ route('curriculum.activity.interview', $activity) }}" method="POST">@csrf<button type="submit" class="b">Take a new one instead</button></form>@endif
    @elseif($retakeAt)
        <span class="b" aria-disabled="true" style="cursor: default">Retake from {{ $retakeAt->format('D j M, H:i') }}</span>
    @elseif(empty($standing['passed']))
        <form action="{{ route('curriculum.activity.interview', $activity) }}" method="POST">@csrf<button type="submit" class="b b--main">{{ $isHuman ? 'Ask for the interview' : ($tried ? 'Take it again' : 'Start the interview') }}</button></form>
    @endif
</div>
@if(!empty($standing['needs_mentor']) && empty($standing['passed']))
    <p class="weak">@include('portal.i', ['i' => 'users'])<span>You have tried this interview {{ $standing['failed_count'] }} times. <a class="text-link" href="{{ route('help.index') }}">Book a session with a mentor</a>: they go through your scorecards with you before the next try.</span></p>
@endif
