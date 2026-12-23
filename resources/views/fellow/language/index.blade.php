{{-- Speak like a pro: one next step, the ladder of workplace skills, and how the fellow's own speaking and words grow. --}}
@extends('layouts.app')

@section('title', 'Speak like a pro')

@php
    $g = $growth;
    $labels = $content['rating_labels'] ?? [];
    $most = max(1, collect($g['weeks'])->max('owned'));
    [$near, $far] = $g['chapters']->partition(fn ($c) => $c['reached']);
    $here = $near->first(fn ($c) => !$c['unlocked']);
    $now = $far->first();
    // The first two sentences; the whole text is in the guide.
    $lead = implode(' ', array_slice(preg_split('/(?<=[.!?])\s+/u', trim($content['intro'] ?? '')), 0, 2));
    $share = fn ($c) => ($c['check_passed'] ? 1 : 0) + ($c['spoken'] || !$c['moment'] ? 1 : 0) + ($c['own_percent'] >= $settings['own_percent'] ? 1 : 0);
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>{{ $content['title'] ?? 'Speak like a pro' }}</h1><p>{{ $lead }}</p></div>
        <div class="ph__go"><a class="b" href="{{ route('language.guide') }}">@include('portal.i', ['i' => 'book'])How professionals talk</a><a class="b" href="{{ route('language.words') }}">@include('portal.i', ['i' => 'words'])Word bank</a></div></header>

    <div class="two">
        <div>
            <section class="box pick">
                <div class="pick__in"><p class="pick__s">{{ $next['small'] }}</p><h2>{{ $next['title'] }}</h2><p class="muted">{{ $next['why'] }}</p>
                    <div class="acts"><a class="b b--main b--l" href="{{ $next['url'] }}">{{ $next['cta'] }}</a></div></div>
                <span class="pick__k">@include('landing.kick', ['id' => 'pro', 'full' => true])</span>
            </section>

            <section>
                <h2 class="h2">Your ladder of workplace skills</h2>
                <p class="muted small-t" style="margin:2px 0 12px">Each chapter gives you one. It is yours when you pass the word check, say it out loud, and own {{ $settings['own_percent'] }}% of its words.</p>
                <div class="box ladder">
                    @foreach($near as $c)
                        <details {{ $here && $here['chapter'] === $c['chapter'] ? 'open' : '' }} class="{{ $c['unlocked'] ? 'is-done' : '' }}">
                            <summary><i class="ladder__i">@include('portal.i', ['i' => $c['unlocked'] ? 'check' : 'target'])</i><span class="ladder__t"><small>Chapter {{ $c['label'] }}</small><b>{{ $c['capability'] ?? $c['title'] }}</b></span>
                                <span class="pips" role="img" aria-label="{{ $share($c) }} of 3 done">@for($k = 0; $k < 3; $k++)<u class="{{ $k < $share($c) ? 'is-on' : '' }}"></u>@endfor</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                            <ul class="ladder__in">
                                <li>@include('portal.i', ['i' => $c['check_passed'] ? 'check' : 'target', 'ic' => $c['check_passed'] ? 'is-ok' : ''])<span><b>Word check</b><small>{{ $c['best_percent'] !== null ? 'Your best: ' . $c['best_percent'] . '%.' : 'Ten questions on the words of this chapter.' }} You need {{ $settings['pass_percent'] }}%.</small></span><a class="{{ $c['check_passed'] ? 'text-link' : 'b' }}" href="{{ route('language.check', $c['chapter']) }}">{{ $c['check_passed'] ? 'Again' : ($c['best_percent'] !== null ? 'Try again' : 'Take it') }}</a></li>
                                @if($c['moment'])<li>@include('portal.i', ['i' => $c['spoken'] ? 'check' : 'mic', 'ic' => $c['spoken'] ? 'is-ok' : ''])<span><b>{{ $c['moment']['title'] }}</b><small>{{ $c['spoken'] ? 'Said out loud. Your best: ' . mb_strtolower($labels[(string) max(1, (int) round($c['best_speech']))] ?? '') . '.' : 'Say it out loud, once is enough.' }}</small></span><a class="{{ $c['spoken'] ? 'text-link' : 'b' }}" href="{{ route('language.moment', $c['chapter']) }}">{{ $c['spoken'] ? 'Again' : 'Speak' }}</a></li>@endif
                                <li>@include('portal.i', ['i' => $c['own_percent'] >= $settings['own_percent'] ? 'check' : 'words', 'ic' => $c['own_percent'] >= $settings['own_percent'] ? 'is-ok' : ''])<span><b>{{ $c['owned'] }} of {{ $c['words'] }} words are yours</b><span class="meter" style="--v: {{ $c['own_percent'] }}%"><i></i></span></span><a class="text-link" href="{{ route('language.words', ['chapter' => $c['chapter']]) }}">See them</a></li>
                            </ul>
                        </details>
                    @endforeach
                    @if($now)
                        <details class="is-far"><summary><i class="ladder__i">@include('portal.i', ['i' => 'lock'])</i><span class="ladder__t"><small>Chapter {{ $now['label'] }}, opens when you get there</small><b>{{ $now['capability'] ?? $now['title'] }}</b></span>@if($far->count() > 1)<span class="faint">{{ $far->count() - 1 }} more</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])@endif</summary>
                            @if($far->count() > 1)<ul class="ladder__far">@foreach($far->slice(1) as $c)<li><small>Chapter {{ $c['label'] }}</small>{{ $c['capability'] ?? $c['title'] }}</li>@endforeach</ul>@endif</details>
                    @endif
                </div>
            </section>

            <section class="box box__in">
                <h2 class="h2">How you speak{{ $g['latest_speech'] ? ': your first time and now' : '' }}</h2>
                @if(!$g['first_speech'])
                    <p class="muted" style="margin-top:4px">Say your first workplace moment and you see your starting point here: six parts, each from 1 to 4. Everybody starts low somewhere.</p>
                @else
                    <ul class="rateds rateds--two">@foreach($g['speaking'] as $d)@php $v = $d['latest'] ?? $d['first']; $up = $d['latest'] !== null ? $d['latest'] - $d['first'] : 0; @endphp
                        @if($v !== null)<li><span>{{ $d['label'] }}</span><i role="img" aria-label="{{ $v }} of 4{{ $up ? ', ' . $d['first'] . ' the first time' : '' }}">@for($n = 1; $n <= 4; $n++)<u class="{{ $n <= $v ? ($n > $d['first'] ? 'is-new' : 'is-on') : ($n <= $d['first'] ? 'is-was' : '') }}"></u>@endfor</i><small class="{{ $up > 0 ? 'is-up' : '' }}">{{ $up > 0 ? "+{$up}" : ($up < 0 ? $up : $labels[(string) $v] ?? '') }}</small></li>@endif
                    @endforeach</ul>
                    @if($g['latest_speech'])
                        <p class="tells">@include('portal.i', ['i' => 'mic'])<span>You have spoken {{ $g['speeches'] }} times.@if($g['first_speech']->wpm && $g['latest_speech']->wpm) Your pace went from {{ $g['first_speech']->wpm }} to {{ $g['latest_speech']->wpm }} words a minute{{ $g['first_speech']->mode === 'voice' && $g['latest_speech']->mode === 'voice' ? ", filler words from {$g['first_speech']->fillers} to {$g['latest_speech']->fillers}" : '' }}.@endif</span></p>
                        <details class="fold-in"><summary class="text-link">Read your first and your latest side by side</summary><div class="sayings sayings--two">
                            <p class="saying"><small>{{ $g['first_speech']->created_at->format('j F') }}</small>{{ $g['first_speech']->transcript }}</p><p class="saying is-strong"><small>{{ $g['latest_speech']->created_at->format('j F') }}</small>{{ $g['latest_speech']->transcript }}</p></div></details>
                    @endif
                @endif
            </section>
        </div>

        <aside>
            <section class="box box__in">
                <h2 class="h2">Words that are yours</h2>
                <p class="big-n"><b>{{ $g['owned'] }}</b> of {{ $g['total'] }}@if($g['owned_this_week'])<span class="state s-done">+{{ $g['owned_this_week'] }} this week</span>@endif</p>
                @if($g['owned'])<div class="weeksbar" role="img" aria-label="Words you own, week by week: {{ collect($g['weeks'])->pluck('owned')->implode(', ') }}">@foreach($g['weeks'] as $w)<i style="height: {{ max(3, round(100 * $w['owned'] / $most)) }}%" data-tip="Week of {{ $w['label'] }}: {{ $w['owned'] }}"></i>@endforeach</div>@endif
                <p class="faint small-t">A word is yours when you get it right on two different days, or once, and then use it well when you speak.{{ $g['learning'] ? " {$g['learning']} more " . ($g['learning'] === 1 ? 'is' : 'are') . ' on the way.' : '' }}</p>
            </section>
            @if($g['top_advert_words']->isNotEmpty())
                <section class="box box__in">
                    <h2 class="h2">What employers write</h2>
                    <p class="muted small-t" style="margin-top:4px">From {{ $advertsTotal ?: 'real' }} real adverts for a first job. You own {{ $g['advert_owned'] }} of their {{ $g['advert_words'] }} words.</p>
                    <div class="wordsaid">@foreach($g['top_advert_words'] as $w)<span class="state {{ $w['owned'] ? 's-done' : '' }}" data-tip="In {{ $w['adverts'] }} adverts">@if($w['owned'])@include('portal.i', ['i' => 'check'])@endif{{ $w['term'] }}</span>@endforeach</div>
                </section>
            @endif
            <section class="box box__in">
                <h2 class="h2">What reviewers say</h2>
                @if($g['reviewed']['average'] === null)
                    <p class="muted small-t" style="margin-top:4px">A person scores your communication on every chapter project{{ $g['reviewed']['total'] ? ', ' . $g['reviewed']['total'] . ' in all' : '' }}. Employers trust that most, so those scores come here.</p>
                @else
                    <p class="big-n"><b>{{ $g['reviewed']['average'] }}</b> of 100 on average</p>
                    <ul class="bars">@foreach($g['reviewed']['scores'] as $s)<li><span>{{ $s['title'] }}</span><b>{{ $s['score'] }}</b><i><u style="width: {{ $s['score'] }}%"></u></i></li>@endforeach</ul>
                @endif
            </section>
        </aside>
    </div>
</div>
@endsection
