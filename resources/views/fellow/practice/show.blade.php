{{-- One challenge: the task on the left, the place to work on the right, the answer checked at once, and what comes next. --}}
@extends('layouts.app')

@section('title', $challenge->title . ' · Practice Lab')
@section('crumb', $challenge->title)
@section('deep', '1')

@php
    $is = \App\Support\Portal::challenge($challenge);
    $mentor = app(\App\Services\MentorService::class)->persona($challenge->track);
    $enough = \App\Services\PracticeService::ATTEMPTS_BEFORE_REVEAL;
    $skill = collect($experience?->skills() ?? [])->pluck('label', 'key')[$challenge->skill] ?? Str::headline((string) $challenge->skill);
    $flag = $challenge->kind === 'flag';
    $quiz = $challenge->kind === 'quiz';
    $one = !$desk; // nothing to work in: one calm column
    $cfg = ['kind' => $challenge->kind, 'title' => $challenge->title, 'won' => $solved, 'tries' => $tries, 'enough' => $enough, 'options' => count($challenge->options ?? []),
        'check' => route('practice.check', $challenge), 'reveal' => route('practice.reveal', $challenge), 'desk' => $desk['cfg'] ?? null];
    $as = ['ip' => 'An IP address, like 192.0.2.10', 'number' => 'A number', 'hash_lower' => 'A hash', 'case_insensitive' => 'Capitals do not matter'][$challenge->normalize] ?? (str_contains($challenge->prompt, 'IKS{') || str_contains(Str::lower($challenge->prompt), 'flag') ? 'IKS{...}' : 'Exactly as you found it');
@endphp

@section('content')
<div class="page bench {{ $one ? 'bench--one' : '' }}" x-data="challenge({{ Js::from($cfg) }})" @keydown.window="keys($event)">
    <header class="bench__top">
        <a class="les__up" href="{{ route('practice.index') }}#skill-{{ $challenge->skill ?: 'general' }}">@include('portal.i', ['i' => 'left'])Practice Lab</a>
        <div class="ph"><div>
            <h1>{{ $challenge->title }}</h1>
            <p class="bench__facts"><span class="kind">@include('portal.i', ['i' => $is['icon']]){{ $is['name'] }}</span>@if($skill !== $is['name'])<span>{{ $skill }}</span>@endif<span>{{ ['', 'Easy', 'Medium', 'Hard'][max(1, min(3, $challenge->difficulty))] }}</span><span>about {{ $is['minutes'] }} minutes</span>
                <span class="state s-done" x-show="won" @unless($solved) x-cloak @endunless>@include('portal.i', ['i' => 'check'])Solved</span>
                @unless($solved)<span x-show="!won">{{ (int) round($challenge->xp * ($isDaily ? 1 + \App\Services\PracticeService::DAILY_BONUS : 1)) }} XP{{ $isDaily ? ', half more than usual today' : '' }}</span>@endunless</p>
        </div></div>
    </header>

    <div class="bench__in">
        <aside class="bench__side"><div class="box bench__task">
            @unless($one)<div class="box__head"><h2>The task</h2></div>@endunless
            <div class="bench__p"><div class="lesson-md">{{ \App\Support\LessonMarkdown::render($challenge->prompt) }}</div>
                @if($lesson && !$one)<p class="tells">@include('portal.i', ['i' => 'book'])<span>The same skill as in your lesson "{{ $lesson }}".</span></p>@endif
                <p class="bench__ask"><button type="button" class="text-link" @click="$dispatch('mentor-open')">Talk it through with {{ $mentor['short'] }}</button></p></div>

            @if($quiz)
                <div class="quizz__o quizz__o--one bench__o">
                    @foreach($challenge->options ?? [] as $i => $option)
                        <button type="button" class="opt" :class="{ 'is-on': option === {{ $i }} && says !== 'right', 'is-right': option === {{ $i }} && says === 'right', 'is-wrong': off.includes({{ $i }}), 'is-dim': says === 'right' && option !== {{ $i }} }" :disabled="says === 'right' || off.includes({{ $i }})" :aria-pressed="option === {{ $i }}" @click="pick({{ $i }})"><i>{{ chr(65 + $i) }}</i><span class="lesson-md">{{ \App\Support\LessonMarkdown::render($option) }}</span></button>
                    @endforeach
                </div>
                <div class="quizz__low bench__o" x-show="says !== 'right'"><span class="faint only-wide">Press A, B, C or D, then Enter.</span><button type="button" class="b b--main" :disabled="option === null || busy" @click="check()">Check my answer</button></div>
            @elseif($flag)
                @if($desk)</div><div class="box bench__ans">@endif
                <form class="bench__a" @submit.prevent="check()">
                    <label for="answer">Your answer</label>
                    <div class="ask"><input id="answer" class="field field--code" type="text" x-model="answer" maxlength="{{ \App\Services\LabCheckService::MAX_ANSWER }}" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="{{ $as }}" :readonly="says === 'right'"><button type="submit" class="b b--main" :disabled="busy || !answer.trim() || says === 'right'" x-text="busy ? 'One moment' : 'Check'">Check</button></div>
                </form>
            @endif
            @if($flag || $quiz)<div class="bench__v">@include('fellow.practice._says')</div>@endif
        </div></aside>

        @if($desk)
            <div class="bench__desk">
                @include('portal.parts.desk', ['desk' => $desk, 'checks' => !$flag, 'mentor' => $mentor])
                @unless($flag)@include('fellow.practice._says')@endunless
            </div>
        @endif
    </div>

    <template x-if="why"><section class="box bench__why" x-ref="why"><div class="box__head"><h2>Why this is the answer</h2></div><div class="box__in lesson-md" x-html="why"></div></section></template>
    @if($explanation)<section class="box bench__why" x-show="!why"><div class="box__head"><h2>Why this is the answer</h2></div><div class="box__in lesson-md">{{ \App\Support\LessonMarkdown::render($explanation) }}</div></section>@endif

    @if($next)
        @php $then = \App\Support\Portal::challenge($next); @endphp
        <div x-show="won || why" @unless($solved) x-cloak @endunless>
            @include('portal.parts.onward', ['go' => ['icon' => $then['icon'], 'small' => ($next->skill === $challenge->skill ? 'One more of the same skill' : 'Next challenge') . ", about {$then['minutes']} minutes", 'title' => $next->title, 'note' => $then['name'] . ', ' . ['', 'easy', 'medium', 'hard'][max(1, min(3, $next->difficulty))], 'url' => route('practice.show', $next), 'cta' => 'Open it']])
        </div>
    @else
        <div x-show="won || why" @unless($solved) x-cloak @endunless>@include('portal.parts.onward', ['not' => 'practice'])</div>
    @endif
</div>
@include('partials.mentor.chat', ['track' => $challenge->track, 'contextType' => 'challenge', 'contextId' => $challenge->id, 'button' => false])
@endsection
