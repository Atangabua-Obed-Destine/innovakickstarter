{{-- Badges: the chapters as a row of medals (earned, the one being earned, the ones ahead), weeks in a row, and everything else. --}}
@extends('layouts.app')

@section('title', 'Badges')

@php
    $by = $badges->whereNotNull('milestone_id')->keyBy('milestone_id');
    $road = $chapters->reject(fn ($c) => isset($c['choice']));
    $shown = $road->pluck('id')->map(fn ($id) => $by->get($id)?->id)->filter();
    $weeks = (int) ($streak?->current_streak ?? 0);
    $tiers = [2 => 'On Fire', 4 => 'Unstoppable', 8 => 'Diamond'];
    $rest = $badges->reject(fn ($b) => $shown->contains($b->id));
    $now = $road->firstWhere('now', true);
    $icon = fn ($b) => ['milestone' => 'award', 'streak' => 'flame', 'track_completion' => 'home', 'power_week' => 'spark', 'peer_champion' => 'heart'][$b->badge_type?->value] ?? 'award';
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>{{ $badges->count() ? $badges->count() . ' ' . Str::plural('badge', $badges->count()) . ' earned' : 'Your badges' }}</h1>
        <p>{{ $now ? 'Next: Chapter ' . $now['number'] . ', ' . $now['title'] . '. ' . ($now['total'] - $now['done']) . ' ' . Str::plural('lesson', $now['total'] - $now['done']) . ' to go.' : 'A finished chapter, weeks in a row and a good round each leave something here.' }}</p></div></header>

    @if($road->isNotEmpty())
        <section class="box">
            <div class="box__head"><h2>Chapters</h2><span class="end">{{ $road->where('finished', true)->count() }} of {{ $road->count() }}</span></div>
            <ol class="medals">
                @foreach($road as $c)
                    @php $b = $by->get($c['id']); $won = $b || $c['finished']; @endphp
                    <li class="{{ $won ? 'is-won' : ($c['now'] ? 'is-now' : '') }}">
                        <a href="{{ route('curriculum.index') }}#milestone-{{ $c['id'] }}">
                            <span class="medal" style="--v: {{ $won ? 1 : round($c['done'] / max(1, $c['total']), 3) }}"><b>{{ $c['number'] }}</b></span>
                            <strong>{{ $c['title'] }}</strong>
                            <small>{{ $won ? ($b?->earned_at ? $b->earned_at->format('j F Y') : 'Finished') : ($c['now'] ? $c['done'] . ' of ' . $c['total'] . ' lessons' : $c['total'] . ' lessons') }}</small>
                        </a>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    <section class="box">
        <div class="box__head"><h2>Weeks in a row</h2><span class="end">{{ $weeks ? $weeks . ' now' : 'Finish a lesson every week' }}</span></div>
        <ol class="medals medals--few">
            @foreach($tiers as $n => $name)
                <li class="{{ $weeks >= $n || ($streak?->longest_streak ?? 0) >= $n ? 'is-won' : ($weeks > 0 && $weeks < $n && collect($tiers)->keys()->first(fn ($t) => $t > $weeks) === $n ? 'is-now' : '') }}"><div>
                    <span class="medal medal--fire" style="--v: {{ min(1, round($weeks / $n, 3)) }}">@include('portal.i', ['i' => 'flame', 'ic' => 'i--l'])</span><strong>{{ $name }}</strong><small>{{ $n }} weeks in a row</small></div></li>
            @endforeach
        </ol>
    </section>

    @if($rest->isNotEmpty())
        <section class="box">
            <div class="box__head"><h2>{{ $road->isEmpty() ? 'What you earned' : 'More that you earned' }}</h2></div>
            <ul class="rows">
                @foreach($rest as $b)
                    <li><div class="rows__r"><span class="rows__i is-done">@include('portal.i', ['i' => $icon($b)])</span><span class="rows__t"><b>{{ $b->badge_name }}</b><small>{{ $b->badge_description }}</small></span><span class="rows__e">{{ ($b->earned_at ?? $b->created_at)?->format('j M Y') }}</span></div></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if($badges->isEmpty() && $road->where('finished', true)->isEmpty())<p class="muted">Your first one comes with your first finished chapter. <a class="text-link" href="{{ route('curriculum.index') }}">Open your chapters</a></p>@endif
</div>
@endsection
