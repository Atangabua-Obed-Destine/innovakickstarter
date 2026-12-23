{{--
    Interview lesson, in progress: start, continue, wait for the mentor, or take it again later.
    Needs: $activity, $activeSession, $interviewStanding, $minScore, $requiredCount, $bestScore, $completedSessions
--}}
@php
    $standing = $interviewStanding ?? [];
    $retakeAt = $standing['retake_at'] ?? null;
    $isHuman = in_array($activity->interview_config['mode'] ?? 'ai', ['human', 'peer'], true);
    $tried = $completedSessions->isNotEmpty();
@endphp
<h2 class="box__t">{{ !empty($standing['passed']) ? 'You passed' : ($activeSession ? 'Your interview is open' : ($retakeAt ? 'Not passed this time' : ($isHuman ? 'An interview with a mentor' : ($tried ? 'Ready for another try' : 'Ready when you are')))) }}</h2>
<p class="muted">
    @if(!empty($standing['passed'])) Your interview is with a reviewer now.
    @elseif($retakeAt) You can take it again 24 hours after your last try, with new questions. Work on the next steps in your scorecard first.
    @elseif($activeSession && $activeSession->mode !== \App\Enums\InterviewMode::AI)
        @if($activeSession->status === \App\Enums\InterviewStatus::SCHEDULED && $activeSession->scheduled_at){{ $activeSession->scheduled_at->format('l j F, H:i') }} with {{ $activeSession->interviewer?->name ?? 'a mentor' }}.@if($activeSession->meeting_link) <a class="text-link" href="{{ $activeSession->meeting_link }}" target="_blank" rel="noopener">Meeting link</a>@endif
        @else Waiting for the team to choose a mentor, a time and a meeting link. You get a message.
        @endif
    @elseif($isHuman) Ask for it, and the team finds a mentor and a time for you.
    @else The interviewer writes and you answer out loud (code and SQL in an editor). Full screen, no camera. You need a quiet place.
    @endif
</p>
@if($tried)
    <ul class="marks"><li><span class="marks__n">Your best score</span><span class="meter" style="--v: {{ min(100, round($bestScore)) }}%"><i class="{{ $bestScore < $minScore ? 'is-low' : '' }}"></i></span><b>{{ round($bestScore) }}</b><small>{{ $minScore }} is enough to pass{{ $requiredCount > 1 ? ", in {$requiredCount} interviews" : '' }}. Tries that count: {{ $standing['counted'] ?? 0 }}.</small></li></ul>
@endif
<div class="acts">
    @if($activeSession && $activeSession->mode === \App\Enums\InterviewMode::AI)
        <a class="b b--main" href="{{ route('interviews.room', $activeSession) }}">{{ empty($activeSession->plan['begun_at']) ? 'Open the briefing' : 'Continue interview' }}</a>
        @if(empty($activeSession->plan['begun_at']))
            <form action="{{ route('interviews.cancel', $activeSession) }}" method="POST" onsubmit="return confirm('Cancel this interview before it starts?');">@csrf<button type="submit" class="b">Cancel</button></form>
        @endif
    @elseif($activeSession)
        <a class="b b--main" href="{{ route('interviews.show', $activeSession) }}">See the interview</a>
    @elseif($retakeAt)
        <span class="b" aria-disabled="true" style="cursor: default">Retake from {{ $retakeAt->format('D j M, H:i') }}</span>
    @elseif(empty($standing['passed']))
        <form action="{{ route('curriculum.activity.interview', $activity) }}" method="POST">@csrf<button type="submit" class="b b--main">{{ $isHuman ? 'Ask for the interview' : ($tried ? 'Take it again' : 'Start the interview') }}</button></form>
    @endif
</div>
@if(!empty($standing['needs_mentor']) && empty($standing['passed']))
    <p class="weak">@include('portal.i', ['i' => 'users'])<span>You have tried this interview {{ $standing['failed_count'] }} times. <a class="text-link" href="{{ route('help.index') }}">Book a session with a mentor</a>: they go through your scorecards with you before the next try.</span></p>
@endif
