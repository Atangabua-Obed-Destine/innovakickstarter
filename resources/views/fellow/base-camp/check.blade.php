{{-- The skills check: one minute of typing, then a few questions for every area (component "skills" in resources/js/portal/ask.js). --}}
@extends('layouts.app')

@section('title', 'Skills check')
@section('crumb', 'Skills check')
@section('deep', '1')

@section('content')
@include('partials.typing.styles')
<div class="page read-page" x-data="skills({{ Js::from(['areas' => $areas, 'text' => $typingText, 'saveTyping' => route('typing.save'), 'base' => url('/base-camp'), 'done' => route('base-camp.index')]) }})" @keydown.window="keys($event)">
    <a class="les__up" href="{{ route('base-camp.index') }}">@include('portal.i', ['i' => 'left'])Base Camp</a>
    <ol class="stages" aria-label="Parts of the check">
        <li :class="{ 'is-now': step === 'typing', 'is-done': typed }"><i>@include('portal.i', ['i' => 'keys'])</i><span>Typing</span></li>
        @foreach($areas as $i => $a)<li :class="{ 'is-now': step === {{ $i }}, 'is-done': done.includes('{{ $a['key'] }}') }"><i>@include('portal.i', ['i' => \App\Support\Portal::areaIcon($a['key'])])</i><span>{{ $a['title'] }}</span></li>@endforeach
    </ol>

    <section class="quizz quizz--wide" x-show="step === 'intro'">
        <h1 class="quizz__t">Skills check</h1>
        <p class="lead">About 15 minutes. It is not an exam and it does not touch your score: it shows where Base Camp can help you, so no chapter feels too steep later.</p>
        <ul class="dots-in" style="margin-top:16px"><li>One minute of typing, on the keyboard of a computer</li>@foreach($areas as $a)<li>{{ $a['title'] }}: {{ count($a['questions']) }} short questions</li>@endforeach</ul>
        <p class="muted" style="margin-top:16px">Answer without searching. "I don't know" tells us something useful too.</p>
        <button type="button" class="b b--main b--l" style="margin-top:20px" @click="begin()">Begin with typing @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</button>
    </section>

    <section class="quizz quizz--wide" x-show="step === 'typing'" x-cloak>
        <div class="te-top"><div><h2 class="h2">Type for one minute</h2><p class="muted">The clock starts with your first key.</p></div>
            <div class="te-stats"><p><b x-text="Math.round(wpm)">0</b>words a minute</p><p><b x-text="Math.round(acc) + '%'">100%</b>right</p><p><b x-text="Math.max(0, Math.ceil(60 - secs))">60</b>seconds left</p></div></div>
        <div class="te-box" tabindex="0" x-ref="box" aria-label="Type this text" @keydown="press($event)" @paste.prevent x-html="html" x-show="!typed"></div>
        <div class="quizz__a" x-show="typed" x-cloak><b x-text="`${Math.round(wpm)} words a minute, ${Math.round(acc)}% right`"></b><p>Saved. The typing trainer takes you further, whatever your speed is today.</p><button type="button" class="b b--main" @click="go(0)">Next: {{ $areas[0]['title'] ?? 'the end' }}</button></div>
        <p class="quizz__low"><button type="button" class="faint" x-show="!typed && !timer" @click="go(0)">No keyboard here? Leave this part out</button></p>
    </section>

    @foreach($areas as $i => $a)
        <template x-if="step === {{ $i }}"><div class="page">
            @if($a['passage'])<article class="box box__in passage">{{ $a['passage'] }}</article>@endif
            <section class="quizz quizz--wide"><h2 class="h2 quizz__h">{{ $a['title'] }}</h2>@include('portal.parts.asks', ['button' => $loop->last ? "'See my results'" : "'Next part'"])</section>
        </div></template>
    @endforeach
</div>
@endsection
