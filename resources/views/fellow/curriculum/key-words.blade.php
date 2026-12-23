{{-- The words of a track without a speaking course: search, filter by chapter. Tracks with one use language/words. --}}
@extends('layouts.app')

@section('title', 'Key words')
@section('crumb', 'Key words')

@php $data = collect($terms)->map(fn ($t) => ['k' => $t['key'], 't' => $t['term'], 'a' => $t['aliases'], 'd' => $t['definition'], 'e' => $t['example'], 'c' => $t['chapter']])->sortBy(fn ($t) => [$t['c'], mb_strtolower($t['t'])])->values(); @endphp

@section('content')
<div class="page" x-data="{ q: '', chapter: 0, words: {{ Js::from($data) }},
        match(w) { const q = this.q.trim().toLowerCase(); return (!this.chapter || w.c === this.chapter) && (!q || w.t.toLowerCase().includes(q) || w.a.some((a) => a.toLowerCase().includes(q)) || w.d.toLowerCase().includes(q)); } }">
    <header class="ph"><div><h1>Key words</h1><p>Every technical word of {{ $track?->name ?? 'your track' }} in plain English. Employers listen for them: say each one out loud in your own words.</p></div></header>
    @if(!$terms)
        <section class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'kw'])</div><h2>The words are on their way</h2><p>The team is still writing the key words of your track.</p></section>
    @else
        <div class="roadp__tools"><label class="seekin">@include('portal.i', ['i' => 'search'])<input type="search" x-model="q" placeholder="Find a word" aria-label="Find a word"></label>
            <select class="field" style="width:auto;max-width:100%" x-model.number="chapter" aria-label="Chapter"><option value="0">All chapters</option>@foreach($chapters as $i => $title)<option value="{{ $i + 1 }}">{{ $title }}</option>@endforeach</select></div>
        <ul class="wordlist"><template x-for="w in words" :key="w.k"><li class="box box__in" x-show="match(w)"><p><b x-text="w.t"></b><small class="faint" x-text="'Chapter ' + w.c"></small></p><p class="muted" x-text="w.d"></p><p class="faint" x-show="w.e" x-text="w.e"></p></li></template></ul>
        <p class="muted" x-show="!words.some((w) => match(w))" x-cloak>No word fits that.</p>
    @endif
</div>
@endsection
