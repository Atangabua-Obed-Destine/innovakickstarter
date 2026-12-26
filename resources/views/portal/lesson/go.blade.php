{{-- The one thing to do now. Used beside the title and in the strip that follows you down the page. @param bool $big --}}
@php $size = ($big ?? false) ? 'b--l' : 'b--s'; @endphp
@if($hold && ($isInterviewActivity || in_array($state, ['open', 'back'], true)))
    <a class="b {{ $size }}" href="{{ $hold['url'] }}">@include('portal.i', ['i' => 'lock'])On hold: {{ lcfirst($hold['cta']) }}</a>
@elseif($isInterviewActivity && $working)
    @if($activeSession)
        <a class="b b--main {{ $size }}" href="{{ $activeSession->mode === \App\Enums\InterviewMode::AI ? route('interviews.room', $activeSession) : route('interviews.show', $activeSession) }}">{{ $activeSession->mode !== \App\Enums\InterviewMode::AI ? 'See the interview' : (empty($activeSession->plan['begun_at']) ? 'Open the briefing' : 'Continue interview') }}</a>
    @elseif(!empty($interviewStanding['waiting']))
        <a class="b b--main {{ $size }}" href="{{ route('interviews.show', $interviewStanding['waiting_id']) }}">See the interview</a>
    @elseif(empty($interviewStanding['retake_at']) && empty($interviewStanding['passed']))
        <form action="{{ route('curriculum.activity.interview', $activity) }}" method="POST">@csrf<button class="b b--main {{ $size }}">{{ $completedSessions->isNotEmpty() ? 'Take it again' : 'Start the interview' }}</button></form>
    @endif
@elseif($state === 'back')
    <a class="b b--main {{ $size }}" href="{{ route('curriculum.submit.form', $progress) }}">Fix and send again @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
@elseif($working)
    <a class="b b--main {{ $size }}" x-show="at" href="#steps" @click.prevent="go(at)">@if($big ?? false)<span x-text="(count ? 'Continue at ' : 'Start with ') + place">Continue</span>@else<span class="only-wide" x-text="(count ? 'Continue at ' : 'Start with ') + place">Continue</span><span class="only-phone" x-text="count ? 'Continue' : 'Start'">Continue</span>@endif @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
    <a class="b b--main {{ $size }}" x-show="!at" x-cloak href="#submit" @click="visit($event, '#submit')">Check and send @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
@elseif($state === 'open' && $orientationRequired)
    <a class="b b--main {{ $size }}" href="{{ route('curriculum.orientation') }}">Start orientation first</a>
@elseif($state === 'open')
    <form action="{{ route('curriculum.activity.start', $activity) }}" method="POST">@csrf<button class="b b--main {{ $size }}">{{ $isInterviewActivity ? 'Start the interview' : 'Start this lesson' }} @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</button></form>
@elseif($desk['next'])
    <a class="b b--main {{ $size }}" href="{{ $desk['next']['url'] }}">{{ $desk['next']['cta'] === 'Read the advice' ? 'Read the advice' : 'Next lesson' }} @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
@endif
