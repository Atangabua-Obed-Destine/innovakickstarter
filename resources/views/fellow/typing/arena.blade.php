{{-- A live race on the same text (component "arena" in resources/js/portal/keys.js). Alone you race your own best speed. --}}
@extends('layouts.app')

@section('title', 'Typing Arena')
@section('crumb', 'Arena')

@php $league = $leagues[$lobby['league']]; @endphp

@section('content')
@include('partials.typing.styles')
<div class="page typing" x-data="arena({{ Js::from(['joinUrl' => route('typing.arena.join'), 'stateBase' => url('/typing/arena/races')]) }})">
    <header><a class="les__up" href="{{ route('typing.index') }}">@include('portal.i', ['i' => 'left'])Typing trainer</a>
        <div class="ph"><div><h1>Typing Arena</h1><p>Race classmates live on the same text. You meet fellows of your own speed, so every race is fair. Nobody there? Then you race yourself at your best.</p></div></div></header>

    @php $hold = \App\Support\Portal::hold(auth()->user()); @endphp
    @include('portal.parts.hold')
    <template x-if="!race">
        <section class="box asker"><span class="asker__k">@include('landing.kick', ['id' => 'race'])</span>
            <div><h2>{{ $lobby['waiting'] ? $lobby['waiting'] . ' ' . Str::plural('fellow', $lobby['waiting']) . ' waiting right now' : 'Ready when you are' }}</h2>
                <p class="muted">You race in the {{ $league['label'] }} league.{{ $lobby['recently_racing'] ? ' ' . $lobby['recently_racing'] . ' raced in the last ten minutes.' : '' }}</p><p class="tells is-no" x-show="error" x-text="error"></p></div>
            @unless($hold)<button type="button" class="b b--main b--l" @click="join()" :disabled="busy" x-text="busy ? 'Finding a race' : 'Race now'">Race now</button>@endunless</section>
    </template>

    <template x-if="race"><section class="box race">
        <div class="box__head"><h2 x-text="says"></h2><span class="end" x-show="race.status === 'waiting' && race.starts_in === null" x-text="`You start against yourself in ${race.waiting_for} seconds`"></span></div>
        <ol class="lanes"><template x-for="(e, i) in lanes" :key="e.name + i"><li :class="{ 'is-me': e.me, 'is-ghost': e.ghost, 'is-first': e.place === 1 }"><span class="lanes__n" x-text="e.me ? 'You' : e.name"></span><span class="lanes__t"><u :style="`width: ${e.pct}%`"></u><i :style="`left: ${e.pct}%`" x-text="e.place ?? letters(e.name)"></i></span><b x-text="e.wpm ? Math.round(e.wpm) : ''"></b></li></template></ol>
        <p class="race__n" x-show="race.status !== 'running' && race.status !== 'finished' && race.starts_in > 0" x-text="Math.ceil(race.starts_in)" aria-live="assertive"></p>
        <div class="box__in" x-show="race.status === 'running' || (race.status === 'waiting' && race.starts_in !== null)"><div class="te-box" tabindex="0" x-ref="box" aria-label="Type this text" @keydown="key($event)" @paste.prevent x-html="html"></div><p class="faint">A wrong key does not move you forward.</p></div>
        <template x-if="race.status === 'finished' || engine?.done"><div class="empty"><div class="empty__kick">@include('landing.kick', ['id' => 'won'])</div>
            <h2 x-text="place === 1 ? 'You won!' : place ? `You came ${['first', 'second', 'third'][place - 1] ?? 'number ' + place}` : 'You are through'"></h2>
            <p x-text="`${Math.round(engine.wpm())} words a minute, ${Math.round(engine.accuracy())}% right.${race.status === 'finished' ? '' : ' The others are still typing.'}`"></p>
            <div class="acts acts--mid" x-show="race.status === 'finished'"><button type="button" class="b b--main" @click="again()">Race again</button><a class="b" href="{{ route('typing.index') }}">Back to the trainer</a></div></div></template>
    </section></template>

    @include('fellow.typing.partials.boards', ['boards' => $boards, 'leagues' => $leagues, 'mine' => $lobby['league']])
</div>
@endsection
