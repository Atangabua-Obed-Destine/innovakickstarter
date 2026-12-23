{{-- One task from an employer: the problem, what to send, the fellow's own answer (component "answer" in resources/js/portal/me.js). --}}
@extends('layouts.app')

@section('title', $brief->title)
@section('crumb', $brief->title)
@section('deep', '1')

@php
    $open = $brief->acceptsSubmissions();
    $read = $submission && $submission->status !== 'submitted';
    $good = in_array($submission?->status, ['winner', 'shortlisted'], true);
    $left = (int) now()->startOfDay()->diffInDays($brief->deadline_on, false);
    $track = $brief->track ?? auth()->user()->primaryTrack?->track;
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><p class="faint">{{ $brief->company_name }}</p><h1>{{ $brief->title }}</h1></div>
        <div class="ph__go"><span class="state {{ $open ? ($left <= 3 ? 's-go' : 's-open') : '' }}">{{ $open ? ($left === 0 ? 'Last day today' : $left . ' ' . Str::plural('day', $left) . ' left') : 'Closed' }}</span></div></header>

    <div class="two">
        <div>
            @if($read)
                <section class="box endcard {{ $good ? '' : 'is-plain' }}" @if($good) data-cheer="brief-{{ $submission->id }}" @endif>
                    <div><h2>{{ $submission->status === 'winner' ? 'Your answer won' : ($good ? 'You are on the short list' : 'Another answer was chosen this time') }}</h2>
                        <p class="muted">{{ $good ? $brief->company_name . ' gets your work, and it stands on your profile.' : 'You practised on a real problem. Keep the work: it can still go on your GitHub.' }}</p>
                        @if($submission->feedback)<p class="saying" style="margin-top:12px"><small>The team wrote</small>{{ $submission->feedback }}</p>@endif
                        <div class="acts" style="margin-top:14px"><a class="b" href="{{ $submission->url }}" target="_blank" rel="noopener noreferrer">Open what I sent</a>@if($good)<a class="b" href="{{ route('profile.show') }}">See my profile</a>@endif</div></div>
                    @if($good)<span class="endcard__k" aria-hidden="true">@include('landing.kick', ['id' => 'br', 'full' => true])</span>@endif
                </section>
            @endif

            <section class="box box__in lesson-md"><h2>The problem</h2>{{ \App\Support\LessonMarkdown::render($brief->summary) }}
                <h2>What to send</h2>{{ \App\Support\LessonMarkdown::render($brief->deliverable) }}</section>

            @if($open && !$read && \App\Support\Portal::hold(auth()->user()))
                @include('portal.parts.hold')
            @elseif($open && !$read)
                @if($errors->any())<div class="note note--bad" role="alert">@include('portal.i', ['i' => 'alert'])<div>@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div></div>@endif
                <form method="POST" action="{{ route('briefs.submit', $brief) }}" class="box ask-for" id="answer" x-data="answer({{ Js::from(['id' => $brief->id, 'url' => old('url', $submission?->url) ?? '', 'notes' => old('notes', $submission?->notes) ?? '', 'sent' => (bool) $submission]) }})" @submit="sending = true">
                    @csrf
                    <h2>{{ $submission ? 'Change your answer' : 'Your answer' }}</h2>
                    <label class="lab-l" for="br-url">Link to your work</label>
                    <input id="br-url" class="field" type="text" inputmode="url" autocapitalize="off" name="url" required maxlength="500" x-model="url" @blur="whole()" placeholder="{{ ['software-engineering' => 'https://github.com/you/your-answer', 'data-science' => 'https://colab.research.google.com/drive/...'][$track?->slug] ?? 'https://docs.google.com/document/d/...' }}">
                    <p class="tells" :class="says?.ok ? 'is-ok' : 'is-no'" x-show="says" x-cloak x-text="says?.text"></p>
                    <label class="lab-l" for="br-notes">What you did and what they should do now</label>
                    <div class="chips">@foreach(['I looked at', 'I found that', 'So the company should'] as $start)<button type="button" class="chip" @click="begin('{{ $start }}')">{{ $start }} ...</button>@endforeach</div>
                    <textarea id="br-notes" class="field" name="notes" rows="6" required minlength="80" maxlength="3000" x-ref="notes" x-model="notes"></textarea>
                    <div class="send-row"><p class="muted" x-text="missing || 'Ready to send.'">Add the link and a few sentences.</p><button class="b b--main" :disabled="!!missing || sending">{{ $submission ? 'Save the change' : 'Send my answer' }}</button></div>
                </form>
            @elseif($submission && !$read)
                <div class="note note--info">@include('portal.i', ['i' => 'clock'])<div><p><b>Your answer is in</b></p><p>The team reads all of them now. You get a notification when they are done. <a class="text-link" href="{{ $submission->url }}" target="_blank" rel="noopener noreferrer">Open what I sent</a></p></div></div>
            @elseif(!$submission)
                <div class="note">@include('portal.i', ['i' => 'lock'])<div><p>This task closed on {{ $brief->deadline_on->format('j F') }}. It is still good practice.</p></div></div>
            @endif
        </div>

        <aside>
            <section class="box box__in"><dl class="facts">
                <div><dt>{{ $open ? 'Send it before the end of' : 'Closed on' }}</dt><dd>{{ $brief->deadline_on->format('l j F') }}</dd></div>
                @if($brief->reward)<div><dt>For the best answer</dt><dd>{{ $brief->reward }}</dd></div>@endif
                <div><dt>Answers so far</dt><dd>{{ $count ?: ($open ? 'None. Yours can be the first.' : 'None') }}</dd></div>
            </dl></section>
            @if($brief->resources_url)<section class="box"><ul class="rows"><li><a class="rows__r" href="{{ $brief->resources_url }}" target="_blank" rel="noopener noreferrer"><span class="rows__i">@include('portal.i', ['i' => 'data'])</span><span class="rows__t"><b>Data and material</b><small class="cut">{{ parse_url($brief->resources_url, PHP_URL_HOST) }}</small></span>@include('portal.i', ['i' => 'out'])</a></li></ul></section>@endif
            @if(!$read)<section class="box box__in"><h2 class="h2">What happens next</h2><ol class="numbered"><li>You can change your answer until the last day.</li><li>The team reads every answer and writes back to you.</li><li>The best ones go to {{ $brief->company_name }} and on your profile.</li></ol></section>@endif
        </aside>
    </div>
</div>
@if($track)
    @include('partials.mentor.chat', ['track' => $track, 'contextType' => 'general', 'contextId' => null])
@endif
@endsection
