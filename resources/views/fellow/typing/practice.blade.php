{{-- One exercise: the text, the keyboard with the next key, and what the result means (component "typer" in resources/js/portal/keys.js). --}}
@extends('layouts.app')

@php $titles = ['test' => '1-minute speed test', 'drill' => 'Daily drill', 'lesson' => 'Lesson: ' . ($lesson['title'] ?? '')]; @endphp
@section('title', $titles[$mode])
@section('crumb', $titles[$mode])
@section('deep', '1')

@section('content')
@include('partials.typing.styles')
<div class="page typing" data-exam x-data="typer({{ Js::from([
        'mode' => $mode, 'lesson' => $lesson['key'] ?? null, 'parts' => $parts, 'limit' => $mode === 'test' ? 60 : null, 'best' => $stats['best']?->wpm,
        'saveUrl' => route('typing.save'), 'targetWpm' => $targets['wpm'], 'targetAcc' => $targets['accuracy'], 'keyboard' => $mode !== 'test',
    ]) }})">
    <header class="te-top">
        <div><a class="les__up" href="{{ route('typing.index') }}">@include('portal.i', ['i' => 'left'])Typing trainer</a>
            <h1>{{ $titles[$mode] }}</h1>
            <p class="muted">@if($mode === 'test') One minute. The clock starts with your first key.@elseif($mode === 'drill')Sentences mixed with code from your track.@else{{ $lesson['tip'] ?? '' }} @if(!empty($lesson['keys']))Keys: <code>{{ $lesson['keys'] }}</code>@endif @endif</p></div>
        <div class="te-stats"><p><b x-text="Math.round(stats.wpm)">0</b>words a minute</p><p :class="stats.acc < targetAcc && 'is-low'"><b x-text="Math.round(stats.acc) + '%'">100%</b>right</p><p><b x-text="limit ? Math.max(0, Math.ceil(limit - stats.secs)) : (part + 1) + ' of ' + parts.length">1</b><span x-text="limit ? 'seconds left' : 'parts'"></span></p></div>
    </header>

    <div x-show="!finished">
        <span class="steps__bar te-bar"><i :style="`width: ${done * 100}%`"></i></span>
        <p class="faint te-note" x-show="parts[part]?.kind === 'code'" x-text="`Real ${parts[part]?.lang || 'code'} from your track. Type it exactly, Enter for a new line.`"></p>
        <div class="te-wrap"><div class="te-box" tabindex="0" x-ref="box" aria-label="Type this text" @keydown="key($event)" @focus="focused = true" @blur="focused = false" :class="!focused && 'te-blur'" x-html="html" @paste.prevent></div>
            <button type="button" class="te-start" x-show="!focused" x-cloak @click="$refs.box.focus()">Click here and start typing</button></div>
        <template x-if="keyboard"><div class="te-keys"><p x-text="kb.hint || '\u00a0'"></p><div class="kb" x-html="kb.html" aria-hidden="true"></div>
            <p class="kb-legend" aria-hidden="true"><span class="kb-lp">Little</span><span class="kb-lr">Ring</span><span class="kb-lm">Middle</span><span class="kb-li">Index</span><span class="kb-th">Thumb</span></p></div></template>
    </div>

    <template x-if="finished"><div class="page">
        <section class="box empty">
            <div class="empty__kick">@include('landing.kick', ['id' => 'key'])</div>
            <h2><span x-text="Math.round(stats.wpm)"></span> words a minute, <span x-text="Math.round(stats.acc)"></span>% right</h2>
            <p x-text="says"></p>
            <p class="faint" x-show="saved && best" x-text="`Your best: ${Math.round(best)} words a minute.`"></p>
            <p class="tells is-no" x-show="error" x-text="error"></p>
            <div class="acts acts--mid"><button type="button" class="b" @click="restart()">Try again</button>
                @if($nextLesson)<a class="b b--main" href="{{ route('typing.practice', ['lesson', $nextLesson['key']]) }}">Next lesson: {{ $nextLesson['title'] }}</a>@else<a class="b {{ app(\App\Services\LessonToolService::class)->back(request()) ? '' : 'b--main' }}" href="{{ route('typing.arena') }}">Race a classmate</a>@endif</div>
        </section>
        @include('portal.parts.onward', ['not' => 'base_camp'])
    </div></template>
</div>
@endsection
