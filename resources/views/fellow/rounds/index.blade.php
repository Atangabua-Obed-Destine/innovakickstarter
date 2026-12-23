{{-- Kickstart Rounds: the round that runs or comes next, how a round goes, and the fellow's own results. --}}
@extends('layouts.app')

@section('title', 'Kickstart Rounds')

@php
    $mine = fn ($r) => isset($entries[$r->id]) && $entries[$r->id]->division !== 'practice' ? $entries[$r->id] : null;
    $next = $live ? null : $upcoming->first();
    $people = fn ($r) => ($n = $crowd[$r->id] ?? 0) === 0 ? 'Nobody has joined yet. Be the first' : ($n === 1 ? 'One fellow is in' : "{$n} fellows are in");
    $results = $past->map(fn ($r) => $mine($r))->filter();
    $best = $results->whereNotNull('rank')->sortBy('rank')->first();
    $steps = [
        ['pencil', 'Register and pick your division', 'Rookie is for the early chapters, Open is for everyone. The problems are the same.'],
        ['code', 'Write your code on the sample first', 'Every problem shows an input and the right output. No clock runs yet.'],
        ['save', 'Download your own input', 'It is made for you, and a clock of a few minutes starts.'],
        ['upload', 'Give back the output and your code', 'The small input is judged at once. A wrong try costs 4 minutes, and you can try a new one.'],
        ['lock', 'The large input opens', 'It has the hard cases. You get one, and it is judged when the round ends.'],
        ['award', 'The ranking', 'Most points first. On a tie, the earlier finish wins. Then the solutions open for everyone.'],
    ];
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>Kickstart Rounds</h1><p>Four problems, from easy to hard, against the clock, on your own computer and with the tools you like. The best of each division win a badge, and employers see it.</p></div>
        <div class="ph__go"><a class="b" href="{{ route('rounds.guide') }}">@include('portal.i', ['i' => 'book'])Read the guide</a></div></header>

    <div class="two">
        <div>
            <section class="box pick">
                <div class="pick__in">
                    @if($live)
                        <p class="state s-back"><i class="beat"></i>Live now</p>
                        <h2>{{ $live->title }}</h2>
                        <div x-data="until({ left: {{ max(0, (int) now()->diffInSeconds($live->endsAt(), false)) }} })"><p class="muted">{{ $people($live) }}. The round ends in <b class="ink" x-text="parts.filter((p) => p.n).slice(0, 2).map((p) => `${p.n} ${p.unit}`).join(' and ') || 'a moment'"></b>.</p></div>
                        <div class="acts"><a class="b b--main b--l" href="{{ route('rounds.show', $live) }}">{{ $mine($live) ? 'Go to the problems' : 'Join now' }}</a>@if($mine($live))<span class="muted">You are in: {{ $mine($live)->divisionLabel() }}</span>@endif</div>
                    @elseif($next)
                        <p class="pick__s">Next round</p>
                        <h2>{{ $next->title }}</h2>
                        <p class="muted">{{ $next->localStart()->format('l j F, H:i') }} in Cameroon, {{ $next->durationLabel() }}. {{ $people($next) }}.</p>
                        @include('fellow.rounds._count', ['to' => $next->starts_at])
                        <div class="acts"><a class="b b--main b--l" href="{{ route('rounds.show', $next) }}">{{ $mine($next) ? 'Get ready' : 'Register' }}</a>@if($mine($next))<span class="muted">@include('portal.i', ['i' => 'check']) You are in: {{ $mine($next)->divisionLabel() }}</span>@endif</div>
                    @elseif($warmup)
                        <p class="pick__s">No date yet</p>
                        <h2>Be ready when the next round comes</h2>
                        <p class="muted">You hear about it two weeks before. Until then the warm-up shows you the whole way once: one easy problem, always open, never ranked.</p>
                        <div class="acts"><a class="b b--main b--l" href="{{ route('rounds.show', $warmup) }}">Try the warm-up</a></div>
                    @else
                        <p class="pick__s">No date yet</p>
                        <h2>The first round is on its way</h2>
                        <p class="muted">You hear about it two weeks before. Every problem you solve in the Practice Lab makes you faster on the day.</p>
                        <div class="acts"><a class="b b--main b--l" href="{{ route('practice.index') }}">Practise now</a><a class="b b--l" href="{{ route('rounds.guide') }}">Read the guide</a></div>
                    @endif
                </div>
                <span class="pick__k">@include('landing.kick', ['id' => 'flag', 'full' => true])</span>
            </section>

            @if($live || $upcoming->count() > 1 || (($live || $next) && $warmup))
                <ul class="box rows">
                    @foreach($live ? $upcoming : $upcoming->slice(1) as $r)
                        <li><a class="rows__r" href="{{ route('rounds.show', $r) }}"><span class="rows__i">@include('portal.i', ['i' => 'calendar'])</span><span class="rows__t"><b>{{ $r->title }}</b><small>{{ $loop->first && $live ? 'Next round: ' : '' }}{{ $r->localStart()->format('l j F, H:i') }}. {{ $people($r) }}</small></span><span class="b">{{ $mine($r) ? 'You are in' : 'Register' }}</span></a></li>
                    @endforeach
                    @if($warmup)<li><a class="rows__r" href="{{ route('rounds.show', $warmup) }}"><span class="rows__i">@include('portal.i', ['i' => 'flask'])</span><span class="rows__t"><b>Try the warm-up</b><small>One easy problem, always open, never ranked: the whole way once, before it counts</small></span><span class="b">Open</span></a></li>@endif
                </ul>
            @endif

            <section>
                <h2 class="h2">How a round works</h2>
                <ol class="box walk">
                    @foreach($steps as [$icon, $title, $text])<li><i>@include('portal.i', ['i' => $icon])</i><div><b>{{ $title }}</b><p>{{ $text }}</p></div></li>@endforeach
                </ol>
            </section>

            @if($past->isNotEmpty())
                <section>
                    <h2 class="h2">Past rounds</h2>
                    <ul class="box rows">
                        @foreach($past as $r)
                            @php $e = $mine($r); @endphp
                            <li><a class="rows__r" href="{{ route('rounds.show', $r) }}"><span class="rows__i {{ $e && $e->rank && $e->rank <= 3 ? 'is-done' : '' }}">@include('portal.i', ['i' => $e && $e->rank && $e->rank <= 3 ? 'award' : 'flag'])</span>
                                <span class="rows__t"><b>{{ $r->title }}</b><small>{{ $r->localStart()->format('j F Y') }}. {{ $e ? ($e->rank ? "Place {$e->rank} in {$e->divisionLabel()}" : 'You took part') . ($e->verified_at ? ', verified' : '') : 'The problems stay open to practise, with their solutions' }}</small></span>
                                @if($e)<span class="rows__e"><b>{{ $e->score }}</b>points</span>@else<span class="b">Practise</span>@endif</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside>
            @if($results->isNotEmpty())
                <section class="box side"><div class="box__head"><h2>You so far</h2></div><dl class="sum">
                    <div><dt>Rounds</dt><dd>{{ $results->count() }}</dd></div>
                    <div><dt>Best place</dt><dd>{{ $best ? $best->rank : 'None' }}@if($best) <small>{{ $best->divisionLabel() }}</small>@endif</dd></div>
                    <div><dt>Points</dt><dd>{{ $results->sum('score') }}</dd></div>
                </dl></section>
            @endif
            <section class="box side"><div class="box__head"><h2>Why take part</h2></div><div class="box__in"><ul class="dots-in">
                <li>Many companies start with a timed task like this. Here you practise it with no job at risk.</li>
                <li>The first three of each division get a badge.</li>
                <li>Explain your solution in a short call, and your place is <b class="ink">verified</b>: employers see it on your profile.</li>
            </ul></div></section>
            <section class="box side"><div class="box__head"><h2>Fair for everyone</h2></div><div class="box__in"><ul class="dots-in">
                <li>No AI during the round. Your mentor is off for you too, and comes back when it ends.</li>
                <li>Nobody shares code, inputs or answers before the end.</li>
                <li>Your code is compared with everybody's.</li>
            </ul></div></section>
        </aside>
    </div>
</div>
@endsection
