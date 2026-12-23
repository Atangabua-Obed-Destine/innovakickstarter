{{-- The word bank: search and filter, open a word for how it is used, or cover the meanings and test yourself (component "bank" in resources/js/portal/speak.js). --}}
@extends('layouts.app')

@section('title', 'Word bank')

@php
    $clean = fn ($v) => is_string($v) ? str_replace('`', '', $v) : $v;
    $data = $terms->map(fn ($t) => [
        'k' => $t['key'], 't' => $t['term'], 'c' => $t['unit'], 'd' => $clean($t['definition']), 'e' => $clean($t['example']), 'u' => $clean($t['use_when']), 'p' => $clean($t['pro_says']),
        'm' => $clean($t['mistake']), 'n' => collect($t['not_to_confuse'])->map(fn ($c) => array_map($clean, (array) $c))->values(), 'kind' => $t['kind'], 'a' => $t['adverts'], 's' => $t['state'],
    ])->values();
    $counts = $terms->countBy('state');
    $kinds = $terms->pluck('kind')->unique();
    $cfg = ['words' => $data, 'key' => 'iks-cover-' . auth()->id(), 'at' => $chapters->pluck('unit')->contains((int) request('chapter')) ? (int) request('chapter') : 0, 'names' => $chapters->pluck('label', 'unit')];
@endphp

@section('content')
<div class="page" x-data="bank({{ Js::from($cfg) }})">
    <header class="ph"><div><h1>Word bank</h1><p>Every word of {{ $track->name }}: what it means, when to use it, how a professional says it, and the mistake most beginners make.</p></div>
        @if($enabled)<div class="ph__go"><a class="b" href="{{ route('language.practice') }}">@include('portal.i', ['i' => 'cards'])Practise today's words</a></div>@endif</header>

    <div class="roadp__tools bankin__t">
        <label class="seekin">@include('portal.i', ['i' => 'search'])<input type="search" x-model="q" placeholder="Find a word" aria-label="Find a word"></label>
        @if($enabled)<div class="tabs-in" role="group" aria-label="Which words">@foreach(['all' => ['All', $terms->count()], 'new' => ['New', $counts['new'] ?? 0], 'learning' => ['Learning', $counts['learning'] ?? 0], 'owned' => ['Yours', $counts['owned'] ?? 0]] as $k => [$t, $n])<button type="button" :class="state === '{{ $k }}' && 'is-on'" :aria-pressed="state === '{{ $k }}'" @click="state = '{{ $k }}'">{{ $t }} <span class="faint">{{ $n }}</span></button>@endforeach</div>@endif
        <select class="field bankin__c" x-model.number="chapter" aria-label="Chapter"><option value="0">All chapters</option>@foreach($chapters as $c)<option value="{{ $c['unit'] }}">{{ $c['label'] }}. {{ $c['title'] }}{{ $c['reached'] ? '' : ' (later)' }}</option>@endforeach</select>
        @if($kinds->count() > 1)<select class="field bankin__c" x-model="kind" aria-label="Kind of word"><option value="all">All kinds</option>@foreach(['technical' => 'Technical', 'workplace' => 'At work', 'industry' => 'Of the industry'] as $k => $t)@if($kinds->contains($k))<option value="{{ $k }}">{{ $t }}</option>@endif @endforeach</select>@endif
    </div>
    <div class="bankin__h"><p class="faint" x-text="`${shown.length} ${shown.length === 1 ? 'word' : 'words'}`"></p>
        <label class="swap-in"><input type="checkbox" role="switch" :checked="cover" @change="hide()"><i></i><span>Cover the meanings and test me</span></label></div>

    <ul class="box bankin">
        <template x-for="w in shown" :key="w.k">
            <li :class="open === w.k && 'is-open'">
                <button type="button" class="bankin__r" @click="press(w)" :aria-expanded="open === w.k">
                    <b x-text="w.t"></b>
                    <span class="bankin__d" :class="cover && !seen.includes(w.k) && 'is-covered'"><span x-text="w.d"></span><em x-show="cover && !seen.includes(w.k)">Say it in your own words, then press</em></span>
                    <span class="bankin__e"><small x-show="w.a > 0" x-text="`${w.a} ${w.a === 1 ? 'advert' : 'adverts'}`" title="Real job adverts that use it"></small><span class="state s-done" x-show="w.s === 'owned'">yours</span><span class="state s-open" x-show="w.s === 'learning'">learning</span></span>
                    @include('portal.i', ['i' => 'down', 'ic' => 'turn'])
                </button>
                <template x-if="open === w.k">
                    <div class="bankin__in">
                        <template x-if="w.u"><div><small>When to use it</small><p x-text="w.u"></p></div></template>
                        <template x-if="w.e"><div><small>Example</small><p x-text="w.e"></p></div></template>
                        <template x-if="w.p"><p class="saying is-strong"><small>How a professional says it</small><span x-text="w.p"></span></p></template>
                        <template x-if="w.m"><p class="saying is-weak"><small>The usual mistake</small><span x-text="w.m"></span></p></template>
                        <template x-if="w.n && w.n.length"><div><small>Not the same as</small><template x-for="c in w.n" :key="c.term"><p><b x-text="`${c.term}:`"></b> <span x-text="c.difference"></span></p></template></div></template>
                        <p class="faint" x-text="`Chapter ${({{ Js::from($cfg['names']) }})[w.c] ?? w.c}`"></p>
                    </div>
                </template>
            </li>
        </template>
    </ul>
    <p class="muted" x-show="!shown.length" x-cloak>No word fits that. Try one word less, or all chapters.</p>
</div>
@endsection
