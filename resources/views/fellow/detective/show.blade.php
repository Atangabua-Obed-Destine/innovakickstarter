{{-- The case of the week: the story, the evidence to look into, and the questions that close it. --}}
@extends('layouts.app')

@section('title', $case->title . ' · ' . ($experience?->detective()['name'] ?? 'Data Detective'))
@section('crumb', $case->title)
@section('deep', '1')

@php
    $mentor = app(\App\Services\MentorService::class)->persona($case->track);
    $keys = collect($case->questions)->pluck('key');
    $found = $correctKeys->intersect($keys)->values();
    $cfg = ['desk' => $desk['cfg'], 'found' => $found, 'closed' => $solved, 'solution' => $solutionHtml, 'answer' => route('detective.answer', $case), 'reveal' => route('detective.reveal', $case)];
@endphp

@section('content')
<div class="page bench" x-data="detective({{ Js::from($cfg) }})">
    <header class="bench__top">
        <a class="les__up" href="{{ route('practice.index') }}">@include('portal.i', ['i' => 'left'])Practice Lab</a>
        <div class="ph"><div>
            <h1>{{ $case->title }}</h1>
            <p class="bench__facts"><span class="kind">@include('portal.i', ['i' => 'search']){{ $experience?->detective()['name'] ?? 'Data Detective' }}</span><span>{{ $isWeekly ? "This week's case" : 'From an earlier week' }}</span><span>{{ ['', 'Easy', 'Medium', 'Hard', 'Very hard'][max(1, min(4, $case->difficulty))] }}</span><span>{{ $xpNow }} XP{{ $isWeekly ? '' : ', half after its week' }}</span></p>
        </div></div>
    </header>

    <details class="box file" @if($found->isEmpty() || $solved) open @endif>
        <summary class="box__head"><h2>The story</h2>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
        <div class="file__in"><div class="lesson-md">{{ \App\Support\LessonMarkdown::render($case->story) }}</div>
            @if($case->data_note)<div class="file__e"><h3>What you have</h3><div class="lesson-md">{{ \App\Support\LessonMarkdown::render($case->data_note) }}</div></div>@endif</div>
    </details>

    <section class="box closed" x-ref="closed" x-show="closed" @unless($solved) x-cloak @endunless>
        <span class="verdict__k">@include('landing.kick', ['id' => 'closed', 'full' => true])</span>
        <div><h2>Case closed</h2><p class="muted" x-text="xp ? `${xp} XP. You found every answer yourself.` : 'You found every answer. Below is how it all fits together.'"></p></div>
    </section>

    <div class="bench__in bench__in--case">
        <div class="bench__desk">
            @include('portal.parts.desk', ['desk' => $desk, 'mentor' => $mentor])
            @if(!empty($case->hints))
                <section class="box clues" x-show="!closed">
                    <template x-for="(h, i) in {{ Js::from(array_map(fn ($h) => preg_replace("/`([^`]+)`/", "<code>$1</code>", e($h)), array_values($case->hints))) }}" :key="i"><p class="tells" x-show="i < clue">@include('portal.i', ['i' => 'spark'])<span x-html="h"></span></p></template>
                    <div class="clues__b"><button type="button" class="text-link" x-show="clue < {{ count($case->hints) }}" @click="clue++" x-text="clue ? 'One more clue' : 'I need a clue'">I need a clue</button><button type="button" class="text-link" @click="$dispatch('mentor-ask', { message: {{ Js::from('I am working on the case "' . $case->title . '" in the Practice Lab. Help me plan: what should I look at first, and why? Give me questions to think about, not the answers.') }} })">Think it through with {{ $mentor['short'] }}</button></div>
                </section>
            @endif
        </div>
        <section class="box bench__task">
            <div class="box__head"><h2>What happened?</h2><span class="end" x-text="`${found.length} of {{ $keys->count() }} found`">{{ $found->count() }} of {{ $keys->count() }} found</span></div>
            <span class="meter file__m" :style="`--v: ${100 * found.length / {{ max(1, $keys->count()) }}}%`" style="--v: {{ round(100 * $found->count() / max(1, $keys->count())) }}%"><i></i></span>
            <p class="tells is-no file__no" x-show="lost" x-cloak role="alert">@include('portal.i', ['i' => 'alert'])<span x-text="lost"></span></p>
            <ol class="asks">
                @foreach($case->questions as $q)
                    @php $k = Js::from($q['key']); @endphp
                    <li :class="has({{ $k }}) && 'is-done'">
                        <i aria-hidden="true"><template x-if="has({{ $k }})">@include('portal.i', ['i' => 'check'])</template><span x-show="!has({{ $k }})">{{ $loop->iteration }}</span></i>
                        <div>
                            <div class="lesson-md">{{ \App\Support\LessonMarkdown::render($q['prompt']) }}</div>
                            <p class="asks__ok" x-show="has({{ $k }})" @unless($found->contains($q['key'])) x-cloak @endunless>Found</p>
                            <form x-show="!has({{ $k }})" @if($found->contains($q['key'])) x-cloak @endif @submit.prevent="check({{ $k }})">
                                @if(in_array($q['kind'], ['text', 'number'], true))
                                    <div class="ask"><input class="field field--code" type="text" @if($q['kind'] === 'number') inputmode="decimal" @endif x-model="val[{{ $k }}]" maxlength="{{ \App\Services\LabCheckService::MAX_ANSWER }}" autocomplete="off" autocapitalize="off" spellcheck="false" aria-label="Your answer to question {{ $loop->iteration }}"
                                        placeholder="{{ $q['kind'] === 'number' ? 'A number' . (!empty($q['unit']) ? ', in ' . $q['unit'] : '') : (['ip' => 'An IP address', 'hash_lower' => 'A hash'][$q['normalize'] ?? ''] ?? 'Your answer') }}"><button type="submit" class="b" :disabled="busy || !String(val[{{ $k }}] ?? '').trim()">Check</button></div>
                                @else
                                    <div class="asks__o">@foreach($q['options'] as $i => $option)<button type="button" class="opt" :class="val[{{ $k }}] === '{{ $i }}' && (no[{{ $k }}] ? 'is-wrong' : 'is-on')" :aria-pressed="val[{{ $k }}] === '{{ $i }}'" @click="val[{{ $k }}] = '{{ $i }}'; no[{{ $k }}] = false"><i>{{ chr(65 + $i) }}</i><span>{!! preg_replace('/`([^`]+)`/', '<code>$1</code>', e($option)) !!}</span></button>@endforeach</div>
                                    <button type="submit" class="b asks__b" :disabled="busy || val[{{ $k }}] === undefined || no[{{ $k }}]">Check</button>
                                @endif
                                <p class="asks__no" x-show="no[{{ $k }}]" x-cloak role="status">Not yet. Look at the evidence again.</p>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>

    <template x-if="solution"><section class="box" x-ref="solution"><div class="box__head"><h2>How it all fits together</h2></div><div class="box__in lesson-md" x-html="solution"></div></section></template>
    @if(!$isWeekly && !$solutionHtml)<p x-show="!solution"><button type="button" class="text-link" @click="reveal()">Show me the solution, without points</button></p>@endif

    <div x-show="closed" @unless($solved) x-cloak @endunless>@include('portal.parts.onward', ['not' => 'practice'])</div>

    <div class="two two--even">
        <section class="box side"><div class="box__head"><h2>Who closed it this week</h2></div><div class="box__in">
            @if($solvers->isNotEmpty())<ol class="board" style="margin-top:0">@foreach($solvers as $i => $s)<li><i>{{ $i + 1 }}</i><span>{{ $s['name'] }}</span><small class="faint">{{ $s['at']->diffForHumans() }}</small></li>@endforeach</ol>@else<p class="muted">Nobody yet. You can be the first.</p>@endif
        </div></section>
        @if($others->isNotEmpty())
            <section class="box side"><div class="box__head"><h2>Other cases</h2></div>
                <ul class="file__l">@foreach($others as $o)<li><a href="{{ route('detective.show', $o['case']) }}"><i class="lsn {{ $o['solved'] ? 's-done' : 's-open' }}">@include('portal.i', ['i' => $o['solved'] ? 'check' : 'folder'])</i><span>{{ $o['case']->title }}</span><small>{{ $o['weekly'] ? 'this week' : ($o['solved'] ? 'closed' : 'open') }}</small></a></li>@endforeach</ul>
            </section>
        @endif
    </div>
</div>
@include('partials.mentor.chat', ['track' => $case->track, 'contextType' => 'general', 'contextId' => null, 'button' => false])
@endsection
