{{-- The Practice Lab: one challenge picked for this fellow first, then what is on this week, then every challenge by skill. --}}
@extends('layouts.app')

@section('title', 'Practice Lab')

@php
    $level = fn ($c) => ['', 'Easy', 'Medium', 'Hard'][max(1, min(3, $c->difficulty))];
    $detective = $experience?->detective() ?? ['name' => 'Data Detective', 'blurb' => ''];
    $worth = fn ($c) => (int) round($c->xp * ($daily?->id === $c->id ? 1 + \App\Services\PracticeService::DAILY_BONUS : 1));
    [$mine, $coming] = $skills->partition(fn ($s) => $s['lesson'] || $s['won']);
    $all = $skills->flatMap(fn ($s) => $s['items']);
    $counts = ['all' => $all->count(), 'todo' => $all->where('state', '!=', 'won')->count(), 'won' => $all->where('state', 'won')->count()];
    $running = $week->where('on', true)->count();
@endphp

@section('content')
<div class="page" x-data="labs({{ Js::from(['picks' => max(1, count($picks)), 'key' => 'iks-labs-' . auth()->id()]) }})">
    <header class="ph"><div><h1>Practice Lab</h1><p>Small, real tasks{{ $experience?->company() ? ' from ' . rtrim($experience->company(), '.') : '' }}. They run in your browser and check themselves at once. A wrong answer costs nothing.</p></div></header>

    <div class="two">
        <div>
            @if($picks)
                <section class="box pick">
                    @foreach($picks as $p)
                        @php $c = $p['challenge']; $is = \App\Support\Portal::challenge($c); $label = collect($skills)->firstWhere('key', $c->skill ?: 'general')['label'] ?? ''; @endphp
                        <div class="pick__in" x-show="n === {{ $loop->index }}" @unless($loop->first) x-cloak @endunless>
                            <p class="pick__s">{{ $daily?->id === $c->id ? "Today's challenge, and it fits you" : 'Picked for you' }}</p>
                            <h2>{{ $c->title }}</h2>
                            <p class="muted">{{ $p['why'] }}</p>
                            <p class="bench__facts"><span class="kind">@include('portal.i', ['i' => $is['icon']]){{ $is['name'] }}</span>@if($label && $label !== $is['name'])<span>{{ $label }}</span>@endif<span>{{ $level($c) }}</span><span>about {{ $is['minutes'] }} minutes</span><span>{{ $worth($c) }} XP</span></p>
                            <div class="acts"><a class="b b--main b--l" href="{{ route('practice.show', $c) }}">Start</a>@if(count($picks) > 1)<button type="button" class="b b--l" @click="other()">Show me another</button>@endif</div>
                        </div>
                    @endforeach
                    <span class="pick__k">@include('landing.kick', ['id' => 'pick', 'full' => true])</span>
                </section>
            @elseif($all->isNotEmpty())
                <section class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'pick'])</div><h2>Every challenge is solved</h2><p>All {{ $all->count() }} of them. The weekly case and the rounds still have something for you.</p></section>
            @else
                <section class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'pick'])</div><h2>No challenges for this track yet</h2><p>They appear here as soon as they are ready.</p></section>
            @endif

            <section>
                <h2 class="h2">Also for you</h2>
                <ul class="box rows">
                    @if($weekly)
                        <li><a class="rows__r" href="{{ route('detective.show', $weekly['case']) }}"><span class="rows__i {{ $weekly['found'] === $weekly['total'] ? 'is-done' : '' }}">@include('portal.i', ['i' => $weekly['found'] === $weekly['total'] ? 'check' : 'search'])</span><span class="rows__t"><small>{{ $detective['name'] }} · this week</small><b>{{ $weekly['case']->title }}</b><small>{{ $detective['blurb'] }}</small></span><span class="rows__e"><b>{{ $weekly['found'] }} of {{ $weekly['total'] }}</b>{{ $weekly['found'] === $weekly['total'] ? 'case closed' : 'found, ' . $weekly['case']->xp . ' XP' }}</span></a></li>
                    @endif
                    <li><a class="rows__r" href="{{ route('flash-review.index') }}"><span class="rows__i {{ $flashLeft ? '' : 'is-done' }}">@include('portal.i', ['i' => $flashLeft ? 'cards' : 'check'])</span><span class="rows__t"><b>Daily review</b><small>{{ $flashLeft ? 'Questions from chapters you know, brought back before you forget them.' : 'Done for today. New questions tomorrow.' }}</small></span>@if($flashLeft)<span class="rows__e"><b>{{ $flashLeft }}</b>waiting</span>@endif</a></li>
                    @if($round)<li><a class="rows__r" href="{{ route('rounds.index') }}"><span class="rows__i">@include('portal.i', ['i' => 'clock'])</span><span class="rows__t"><b>Kickstart Rounds</b><small>{{ $round }}</small></span></a></li>@endif
                </ul>
            </section>

            @if($all->isNotEmpty())
            <section>
                <div class="roadp__tools"><h2 class="h2">All challenges</h2>
                    <div class="tabs-in" role="group" aria-label="Which challenges">@foreach(['all' => 'All', 'todo' => 'To do', 'won' => 'Solved'] as $k => $t)<button type="button" :class="show === '{{ $k }}' && 'is-on'" :aria-pressed="show === '{{ $k }}'" @click="only('{{ $k }}')">{{ $t }} <span class="faint">{{ $counts[$k] }}</span></button>@endforeach</div></div>
                @foreach([[$mine, null], [$coming, $mine->isNotEmpty() ? 'Later in your track' : null]] as [$set, $head])
                    @if($set->isNotEmpty())
                        @if($head)<h3 class="labs__h">{{ $head }} <span>You can try them now. Your lessons will come back to them.</span></h3>@endif
                        <div class="box labs">
                            @foreach($set as $s)
                                <details id="skill-{{ $s['key'] }}" @if($loop->first && !$head) open @endif x-show="has('{{ $s['items']->pluck('state')->unique()->implode(' ') }}')">
                                    <summary><span class="labs__t"><b>{{ $s['label'] }}</b>@if($s['lesson'])<small>In your lesson "{{ Str::limit($s['lesson'], 56) }}"</small>@endif</span>
                                        <span class="labs__d" aria-hidden="true">@foreach($s['items'] as $x)<i class="{{ ['won' => 'is-won', 'tried' => 'is-tried', 'new' => ''][$x['state']] }}"></i>@endforeach</span>
                                        <span class="labs__n">{{ $s['won'] }} of {{ $s['items']->count() }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                                    <ul>
                                        @foreach($s['items'] as $x)
                                            <li x-show="has('{{ $x['state'] }}')"><a href="{{ route('practice.show', $x['c']) }}"><i class="lsn {{ ['won' => 's-done', 'tried' => 's-wait', 'new' => 's-open'][$x['state']] }}">@include('portal.i', ['i' => $x['state'] === 'won' ? 'check' : $x['is']['icon']])</i><span class="labs__c">{{ $x['c']->title }}<small>{{ $x['is']['name'] }}, about {{ $x['is']['minutes'] }} minutes{{ $x['tries'] ? '. Tried ' . ($x['tries'] === 1 ? 'once' : $x['tries'] . ' times') : '' }}</small></span><small>{{ $level($x['c']) }}</small><small class="only-wide">{{ $x['c']->xp }} XP</small></a></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endforeach
                        </div>
                    @endif
                @endforeach
                <p class="muted" x-show="show === 'won'" x-cloak @if($counts['won']) hidden @endif>Nothing solved yet. The first one is above.</p>
            </section>
            @endif
        </div>

        <aside>
            <section class="box side">
                <div class="box__head"><h2>Practice streak</h2><span class="flame {{ $stats['streak'] ? 'is-lit' : '' }}">@include('portal.i', ['i' => 'flame']){{ $stats['streak'] }} {{ Str::plural('day', $stats['streak']) }}</span></div>
                <div class="box__in">
                    <ol class="wk">@foreach($week as $d)<li class="{{ $d['on'] ? 'is-on' : '' }} {{ $d['today'] ? 'is-now' : '' }}" title="{{ $d['day'] }}{{ $d['on'] ? ': practised' : '' }}"><i>@if($d['on'])@include('portal.i', ['i' => 'check'])@endif</i>{{ $d['day'][0] }}</li>@endforeach</ol>
                    <p class="muted small-t">{{ $stats['practiced_today'] ? 'Today counts. ' . ($stats['streak'] > 1 ? 'Come back tomorrow for day ' . ($stats['streak'] + 1) . '.' : 'Come back tomorrow for day 2.') : ($stats['streak'] ? 'One right answer today keeps it going.' : 'One right answer starts it.') }}</p>
                    <dl class="wk__n"><div><dt>This week</dt><dd>{{ $stats['week_xp'] }} XP</dd></div><div><dt>In total</dt><dd>{{ $stats['xp'] }} XP</dd></div><div><dt>Solved</dt><dd>{{ $stats['solved'] }} of {{ $stats['total'] }}</dd></div></dl>
                </div>
            </section>
            <section class="box side">
                <div class="box__head"><h2>This week's leaderboard</h2></div>
                <div class="box__in">
                    @if($leaderboard->isNotEmpty())<ol class="board" style="margin-top:0">@foreach($leaderboard as $i => $row)<li class="{{ $row->fellow_id === auth()->id() ? 'is-me' : '' }}"><i>{{ $i + 1 }}</i><span>{{ $row->display_name }}{{ $row->fellow_id === auth()->id() ? ' (you)' : '' }}</span><b>{{ (int) $row->xp }}</b></li>@endforeach</ol>@else<p class="muted">Nobody has points this week yet. The first place is free.</p>@endif
                    <p class="faint small-t">It starts again every Monday. Practice points are for fun and habit: they do not change your Career Capital.</p>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection
