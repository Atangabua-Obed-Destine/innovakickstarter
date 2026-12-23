{{-- Three questions a day, each checked at once, and what that does to when it comes back (component "cards" in resources/js/portal/ask.js). --}}
@extends('layouts.app')

@section('title', 'Daily review')

@php $steps = [1 => 'A day', 2 => '3 days', 3 => 'A week', 4 => '2 weeks', 5 => 'A month']; @endphp

@section('content')
<div class="page" x-data="cards({{ Js::from(['cards' => $cards, 'steps' => array_values($steps)]) }})" @keydown.window="keys($event)">
    <header class="ph"><div><h1>Daily review</h1><p>Three quick questions from chapters you have reached. What you know comes back later and later, what you miss comes back tomorrow: that is what makes it last.</p></div></header>

    <div class="two">
        <div>
            <template x-if="card">
                <section class="quizz quizz--wide" aria-live="polite">
                    <div class="quizz__dots" aria-hidden="true"><template x-for="(c, n) in cards" :key="c.id"><i :class="{ 'is-now': n === i && !result, 'is-ok': log[n] === true, 'is-no': log[n] === false }"></i></template></div>
                    <p class="faint quizz__n"><span x-text="`Question ${i + 1} of ${cards.length}`"></span><span x-text="({{ Js::from($chapters) }})[card.chapter] ? ` from \u201c${({{ Js::from($chapters) }})[card.chapter]}\u201d` : ''"></span></p>
                    <div class="quizz__q lesson-md" :key="card.id" x-html="card.question_html"></div>
                    <div class="quizz__o quizz__o--one"><template x-for="(o, k) in card.options_html" :key="card.id + k">
                        <button type="button" class="opt" :disabled="!!result || busy" :aria-pressed="picked === k" @click="pick(k)" @dblclick="check()"
                                :class="result ? (k === result.answer_index ? 'is-right' : (k === picked ? 'is-wrong' : 'is-dim')) : (k === picked && 'is-on')"><i x-text="'ABCDEF'[k]"></i><span class="lesson-md" x-html="o"></span></button>
                    </template></div>
                    <template x-if="result">
                        <div class="quizz__a" :class="!result.correct && 'is-no'">
                            <b x-text="result.correct ? 'Right' : 'Not this time'"></b><span class="faint" x-show="result.xp" x-text="` +${result.xp} points`"></span>
                            <div class="lesson-md" x-show="result.explanation_html" x-html="result.explanation_html"></div>
                            <div class="comes"><p x-text="`It comes back ${back(result.next_due)}.`"></p>
                                <ol><template x-for="(s, n) in steps" :key="s"><li :class="{ 'is-here': n + 1 === result.box, 'is-past': n + 1 < result.box }"><i></i><span x-text="s"></span></li></template></ol></div>
                            <button type="button" class="b b--main" @click="next()" x-text="i + 1 < cards.length ? 'Next question' : 'Finish'"></button>
                        </div>
                    </template>
                    <div class="quizz__low" x-show="!result"><span class="faint only-wide">A to D choose, Enter checks.</span><button type="button" class="b b--main" :disabled="picked === null || busy" @click="check()" x-text="busy ? 'Checking' : 'Check my answer'"></button></div>
                    <p class="tells is-no" x-show="error" x-cloak>@include('portal.i', ['i' => 'alert'])<span x-text="error"></span></p>
                </section>
            </template>
            <div class="page" x-show="over" @if($cards->isNotEmpty()) x-cloak @endif>
                <section class="box empty">
                    <div class="empty__kick">@include('landing.kick', ['id' => 'rev'])</div>
                    @if($cards->isEmpty() && !$memory['total'])
                        <h2>Nothing to review yet</h2><p>Questions join your review as you reach new chapters and answer the quick checks inside your lessons.</p>
                    @else
                        <h2>Review done for today</h2>
                        <p><span x-show="log.length" x-text="`${right} of ${log.length} right.`"></span> {{ $memory['tomorrow'] ? 'Tomorrow the next ones are ready.' : 'New ones join as you reach new chapters.' }}</p>
                    @endif
                </section>
                @include('portal.parts.onward', ['not' => 'review'])
            </div>
        </div>

        <aside>
            <section class="box box__in">
                <h2 class="h2">Your memory</h2>
                @if($memory['total'])
                    <p class="muted small-t">{{ $memory['total'] }} {{ Str::plural('question', $memory['total']) }} in your review, {{ $memory['sure'] }} of them for two weeks or longer.</p>
                    <div class="boxes" role="img" aria-label="{{ collect($steps)->map(fn ($s, $b) => $memory['boxes'][$b] . ' come back after ' . lcfirst($s))->implode(', ') }}">
                        @foreach($steps as $b => $s)<div><b>{{ $memory['boxes'][$b] }}</b><i style="height: {{ max(4, round(86 * $memory['boxes'][$b] / max(1, max($memory['boxes'])))) }}px"></i><span>{{ $s }}</span></div>@endforeach
                    </div>
                    <p class="faint small-t">How long each one waits before it comes back.</p>
                @else
                    <p class="muted small-t">Every question you answer gets its own place here: from a day, to a week, to a month.</p>
                @endif
            </section>
            <p class="tells">@include('portal.i', ['i' => 'flame'])<span>Practice streak: {{ $stats['streak'] }} {{ Str::plural('day', $stats['streak']) }}</span></p>
        </aside>
    </div>
</div>
@endsection
