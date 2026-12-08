@extends('layouts.app')
@section('title', 'Word bank')
@section('content')
@include('fellow.language._styles')
@php
    $data = $terms->map(fn ($t) => [
        'k' => $t['key'], 't' => $t['term'], 'c' => $t['unit'], 'd' => $t['definition'], 'e' => $t['example'],
        'u' => $t['use_when'], 'p' => $t['pro_says'], 'm' => $t['mistake'], 'n' => $t['not_to_confuse'], 'kind' => $t['kind'],
        'a' => $t['adverts'], 's' => $t['state'],
    ])->values();
    $counts = $terms->countBy('state');
@endphp
<div class="max-w-5xl mx-auto space-y-5" x-data="{ q: '', ch: 0, st: 'all', kind: 'all', open: null, words: @js($data),
        shown() { const q = this.q.trim().toLowerCase(); return this.words.filter(w => (!this.ch || w.c === this.ch) && (this.st === 'all' || w.s === this.st) && (this.kind === 'all' || w.kind === this.kind) && (!q || w.t.toLowerCase().includes(q) || w.d.toLowerCase().includes(q))); } }">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            @if($enabled)<a href="{{ route('language.index') }}" class="text-primary-400 text-sm">← Speak like a pro</a>@endif
            <h1 class="text-2xl font-bold text-white mt-1">📚 Word bank: {{ $track->name }}</h1>
            <p class="text-dark-400 mt-1" style="max-width: 46rem;">Every word you need, with what it means, when to use it, how a professional says it, and the mistake beginners make. @if($advertsTotal)The number on a word is how many of {{ $advertsTotal }} real entry-level job adverts use it.@endif</p>
        </div>
        @if($enabled)
            <div class="flex flex-wrap gap-2">
                <span class="sp-pill sp-pill-ok">✓ {{ $counts['owned'] ?? 0 }} owned</span>
                <span class="sp-pill sp-pill-todo">{{ $counts['learning'] ?? 0 }} learning</span>
                <span class="sp-pill">{{ $counts['new'] ?? 0 }} new</span>
            </div>
        @endif
    </div>

    <div class="sp-card space-y-3">
        <input type="search" x-model="q" class="sp-text" placeholder="Search a word or its meaning...">
        <div class="sp-tabs">
            <button type="button" class="sp-tab" :class="ch === 0 && 'is-on'" @click="ch = 0">All chapters</button>
            @foreach($chapters as $c)
                <button type="button" class="sp-tab" :class="ch === {{ $c['unit'] }} && 'is-on'" @click="ch = {{ $c['unit'] }}" title="{{ $c['title'] }}">Ch {{ $c['label'] }}{{ $c['reached'] ? '' : ' 🔒' }}</button>
            @endforeach
        </div>
        <div class="sp-tabs">
            @if($enabled)
                @foreach(['all' => 'Any progress', 'new' => 'New', 'learning' => 'Learning', 'owned' => 'Owned'] as $k => $l)
                    <button type="button" class="sp-tab" :class="st === '{{ $k }}' && 'is-on'" @click="st = '{{ $k }}'">{{ $l }}</button>
                @endforeach
                <span style="width: 12px;"></span>
            @endif
            @foreach(['all' => 'All kinds', 'technical' => 'Technical', 'workplace' => 'At work', 'industry' => 'Industry'] as $k => $l)
                <button type="button" class="sp-tab" :class="kind === '{{ $k }}' && 'is-on'" @click="kind = '{{ $k }}'">{{ $l }}</button>
            @endforeach
        </div>
        <p class="sp-muted" x-text="shown().length + ' words'"></p>
    </div>

    <div class="grid gap-3" style="grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));">
        <template x-for="w in shown()" :key="w.k">
            <div class="sp-word">
                <button type="button" class="w-full text-left" @click="open = open === w.k ? null : w.k">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-white font-semibold" x-text="w.t"></span>
                        <span class="flex items-center gap-1">
                            <span x-show="w.a > 0" class="sp-pill" :title="'Used in ' + w.a + ' real job adverts'" x-text="'💼 ' + w.a"></span>
                            <span x-show="w.s === 'owned'" class="sp-pill sp-pill-ok">✓ owned</span>
                            <span x-show="w.s === 'learning'" class="sp-pill sp-pill-todo">learning</span>
                        </span>
                    </div>
                    <p class="sp-muted mt-1" x-text="w.d"></p>
                    <p class="text-primary-300 text-xs mt-2" x-text="open === w.k ? 'Show less' : 'How and when to use it →'"></p>
                </button>
                <dl x-show="open === w.k" x-cloak>
                    <template x-if="w.u"><div><dt>When to use it</dt><dd x-text="w.u"></dd></div></template>
                    <template x-if="w.p"><div><dt>How a professional says it</dt><dd class="sp-quote sp-quote-strong" x-text="'“' + w.p + '”'"></dd></div></template>
                    <template x-if="w.e"><div><dt>Example</dt><dd x-text="w.e"></dd></div></template>
                    <template x-if="w.m"><div><dt>Common mistake</dt><dd class="sp-quote sp-quote-weak" x-text="w.m"></dd></div></template>
                    <template x-if="w.n && w.n.length"><div><dt>Don't confuse with</dt>
                        <template x-for="c in w.n"><dd><b class="text-white" x-text="c.term + ':'"></b> <span x-text="c.difference"></span></dd></template></div></template>
                    <dt>Chapter</dt><dd x-text="'Chapter ' + w.c + (w.kind === 'workplace' ? ' · at work' : (w.kind === 'industry' ? ' · industry word' : ''))"></dd>
                </dl>
            </div>
        </template>
    </div>
</div>
@endsection
