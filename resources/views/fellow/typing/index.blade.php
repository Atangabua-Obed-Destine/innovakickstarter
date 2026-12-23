{{-- The typing trainer: today's five minutes first, then how far you have come, the lessons, and this week's boards. --}}
@extends('layouts.app')

@section('title', 'Typing trainer')

@php
    $best = $stats['best']; $chart = $stats['chart']; $league = $leagues[$stats['league']];
    $top = max(array_merge([$targets['wpm'] + 10], array_column($chart, 'wpm')));
    $passed = $stats['lessons_passed'];
    $next = collect($lessons)->first(fn ($l) => !in_array($l['key'], $passed, true));
    $gain = $stats['first'] && $best ? round($best->wpm - $stats['first']->wpm) : 0;
    $now = match (true) {
        !$stats['sessions'] => ['test', 'Find out where you start', 'One minute of typing. Everyone starts somewhere, and this is your starting line.', 'Start the test'],
        !$stats['drill_today'] => ['drill', "Today's five minutes", 'Sentences mixed with real code from your track. Five minutes every day beat an hour once a week.', 'Start the drill'],
        default => ['test', 'Today is done', 'Want one more? See what a minute gives you now.', 'One minute test'],
    };
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>Typing trainer</h1><p>You will type all day in this job. Learn to do it with ten fingers and without looking, then your head is free for the work.</p></div>
        <div class="ph__go"><a class="b" href="{{ route('typing.arena') }}">@include('portal.i', ['i' => 'flag'])Race classmates</a></div></header>

    <section class="box onward onward--big is-still"><span class="onward__i">@include('portal.i', ['i' => 'keys', 'ic' => 'i--l'])</span><span class="onward__t"><b>{{ $now[1] }}</b><span>{{ $now[2] }}</span></span><a class="b b--main b--l" href="{{ route('typing.practice', $now[0]) }}">{{ $now[3] }}</a></section>

    <div class="two">
        <div>
            <section class="box">
                <div class="box__head"><h2>Your speed</h2><span class="end">Target: {{ $targets['wpm'] }} words a minute, {{ $targets['accuracy'] }}% right</span></div>
                <div class="box__in">
                    @if(count($chart))
                        <div class="speed" role="img" aria-label="Your last {{ count($chart) }} results in words a minute: {{ collect($chart)->pluck('wpm')->map(fn ($w) => round($w))->implode(', ') }}">
                            <span class="speed__t" style="bottom: {{ $targets['wpm'] / $top * 100 }}%"><i>{{ $targets['wpm'] }}</i></span>
                            @foreach($chart as $c)<div class="{{ $c['wpm'] >= $targets['wpm'] ? 'is-over' : '' }}" style="height: {{ max(2, round($c['wpm'] / $top * 100)) }}%" data-tip="{{ $c['d'] }}: {{ round($c['wpm']) }} words a minute, {{ round($c['acc']) }}% right"></div>@endforeach
                        </div>
                        <p class="muted">Best: <b class="ink">{{ round($best->wpm) }}</b> words a minute{{ $gain > 0 ? ', ' . $gain . ' more than your first test' : '' }}. {{ $stats['days'] }} {{ Str::plural('day', $stats['days']) }} of practice.</p>
                    @else
                        <p class="muted">After your first test every result stands here, so you can watch it climb.</p>
                    @endif
                </div>
            </section>
            <section class="box">
                <div class="box__head"><h2>Ten fingers, step by step</h2><span class="end">{{ count($passed) }} of {{ count($lessons) }} passed</span></div>
                <ol class="keyl">
                    @foreach($lessons as $i => $l)
                        @php $ok = in_array($l['key'], $passed, true); @endphp
                        <li class="{{ $ok ? 'is-ok' : ($next && $next['key'] === $l['key'] ? 'is-now' : '') }}"><a href="{{ route('typing.practice', ['lesson', $l['key']]) }}"><i>@if($ok)@include('portal.i', ['i' => 'check'])@else{{ $i + 1 }}@endif</i><span><b>{{ $l['title'] }}</b><small>{{ $l['keys'] }}</small></span></a></li>
                    @endforeach
                </ol>
            </section>
        </div>
        <aside>
            @include('fellow.typing.partials.boards', ['boards' => $boards, 'leagues' => $leagues, 'mine' => $stats['league']])
            <section class="side"><h3>How to get fast</h3><ul class="dots-in"><li>Eyes on the screen, not on your hands.</li><li>First right, then fast.</li><li>Rest your fingers on <code>asdf</code> and <code>jkl;</code>. You can feel F and J.</li></ul></section>
        </aside>
    </div>
</div>
@endsection
