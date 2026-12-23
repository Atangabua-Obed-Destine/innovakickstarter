{{-- The words of the day, one at a time (component "dailywords" in resources/js/portal/speak.js). --}}
@extends('layouts.app')

@section('title', "Today's words")
@section('crumb', "Today's words")

@php
    $steps = ['A day', '3 days', 'A week', '2 weeks', 'A month'];
    $labels = ['meaning' => 'What it means', 'context' => 'Use it right', 'pick' => 'Pick the right word', 'confuse' => "Don't mix them up", 'polish' => 'Say it like a pro'];
@endphp

@section('content')
<div class="page read-page" x-data="dailywords({{ Js::from(['cards' => $items, 'steps' => $steps, 'labels' => $labels]) }})" @keydown.window="keys($event)">
    <header class="ph"><div><h1>Today's words</h1><p>Each time a word comes back, the question goes one step deeper: what it means, how to use it, when to choose it, and how a professional says it.</p></div></header>

    <template x-if="card">
        <section class="quizz quizz--wide" aria-live="polite">
            <div class="quizz__dots" aria-hidden="true"><template x-for="(c, n) in cards" :key="c.id"><i :class="{ 'is-now': n === i && !result, 'is-ok': log[n] === true, 'is-no': log[n] === false }"></i></template></div>
            <p class="quizz__n wordof"><b x-text="card.term"></b><span class="faint" x-text="labels[card.type]"></span><span class="state" :class="card.state === 'new' ? 's-go' : 's-open'" x-text="card.state === 'new' ? 'new word' : 'it is back'"></span></p>
            <div class="quizz__q lesson-md" :key="card.id" x-html="card.question_html"></div>
            <div class="quizz__o quizz__o--one"><template x-for="(o, k) in card.options_html" :key="card.id + k">
                <button type="button" class="opt" :disabled="!!result || busy" :aria-pressed="picked === k" @click="pick(k)" @dblclick="check()" :class="result ? (k === result.answer_index ? 'is-right' : (k === picked ? 'is-wrong' : 'is-dim')) : (k === picked && 'is-on')"><i x-text="'ABCDEF'[k]"></i><span class="lesson-md" x-html="o"></span></button>
            </template></div>
            <template x-if="result">
                <div class="quizz__a" :class="!result.correct && 'is-no'" x-ref="said">
                    <b x-text="result.correct ? (result.became_owned ? `Right, and &quot;${card.term}&quot; is yours now` : 'Right') : 'Not this time'"></b>
                    <div class="lesson-md" x-show="result.explanation_html" x-html="result.explanation_html"></div>
                    <div class="sayings">
                        <p class="saying is-strong" x-show="card.card.pro_says"><small>How a professional says it</small><span x-text="card.card.pro_says"></span></p>
                        <p class="saying is-weak" x-show="card.card.mistake"><small>The usual mistake</small><span x-text="card.card.mistake"></span></p>
                    </div>
                    <div class="comes"><p x-text="`It comes back ${back(result.next_due)}.`"></p><ol><template x-for="(s, n) in steps" :key="s"><li :class="{ 'is-here': n + 1 === result.box, 'is-past': n + 1 < result.box }"><i></i><span x-text="s"></span></li></template></ol></div>
                    <button type="button" class="b b--main" @click="next()" x-text="i + 1 < cards.length ? 'Next word' : 'Finish'"></button>
                </div>
            </template>
            <div class="quizz__low" x-show="!result"><span class="faint only-wide">A to D choose, Enter checks.</span><button type="button" class="b b--main" :disabled="picked === null || busy" @click="check()" x-text="busy ? 'Checking' : 'Check my answer'"></button></div>
            <p class="tells is-no" x-show="error" x-cloak>@include('portal.i', ['i' => 'alert'])<span x-text="error"></span></p>
        </section>
    </template>
    <div class="page" x-show="over" @if($items->isNotEmpty()) x-cloak @endif>
        <section class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'words'])</div><h2>Today's words are done</h2>
            <p><span x-show="log.length" x-text="`${right} of ${log.length} right${won ? `, and ${won === 1 ? 'one word' : `${won} words`} became yours` : ''}.`"></span> You own <span x-text="{{ (int) $growth['owned'] }} + won">{{ $growth['owned'] }}</span> of {{ $growth['total'] }}. Come back tomorrow: a little every day is how they stay.</p>
            <p style="margin-top:10px"><a class="text-link" href="{{ route('language.words') }}">Open the word bank</a></p></section>
        @include('portal.parts.onward', ['not' => 'words'])
    </div>
</div>
@endsection
