{{-- My growth: the road and the goal month, what to do next, what each skill is made of, how the fellow speaks, and the score. --}}
@extends('layouts.app')

@section('title', 'My growth')

@php
    $path = $g['path'];
    $goal = $g['goal'];
    $v = $g['voice'];
    $p = $g['potential'];
    $cap = $g['capital'];
    $manager = $experience->hasStory() ? $experience->manager() : null;
    $num = fn ($n, $d = 1) => rtrim(rtrim(number_format((float) $n, $d), '0'), '.');
    // The part of the whole road, with the lessons of a pathway that is not chosen yet.
    $share = $path['done'] + $goal['left'] ? (int) floor(100 * $path['done'] / ($path['done'] + $goal['left'])) : 0;
    // The width of a chapter is its number of lessons. Chapters of a pathway not chosen yet stand in their place, with the usual width.
    $usual = max(4, (int) round(collect($path['chapters'])->avg('total')));
    $byNumber = collect($path['chapters'])->keyBy('number');
    $road = $path['to_choose'] ? collect(range(1, (int) $byNumber->keys()->max()))->map(fn ($n) => $byNumber->get($n)) : $byNumber->values();
    $wide = fn ($c) => $c ? max(4, $c['total']) : $usual;
    $before = $road->takeUntil(fn ($c) => $c && $c['current'])->sum($wide);
    $at = round(100 * ($path['current'] ? $before + $wide($path['current']) * $path['current']['percent'] / 100 : $road->sum($wide)) / max(1, $road->sum($wide)), 1);
    $open = $path['current'] ? $path['current']['total'] - $path['current']['done'] : 0;
    [$skillsNow, $skillsAhead] = collect($g['skills'])->partition(fn ($s) => $s['percent'] > 0)->all();
    $month = fn ($m) => \Carbon\Carbon::createFromFormat('Y-m-d', $m . '-01')->format('F Y');
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>My growth</h1>
        @if($manager && $g['line'])<div class="heard"><span class="face" aria-hidden="true">{{ $manager['initials'] }}</span><p>{{ $g['line'] }} <small>{{ $manager['name'] }}, your manager</small></p></div>@endif</div></header>

    <section class="box trek" aria-labelledby="way-t">
        <div class="trek__top">
            <div><p class="faint">{{ $path['level'] }}</p>
                <h2 id="way-t">{{ $path['current'] ? "Chapter {$path['current']['number']}: {$path['current']['title']}" : 'You finished every chapter' }}</h2>
                <p class="muted">@if($open > 0){{ $open === 1 ? 'One more approved lesson' : "{$open} more approved lessons" }} and {{ $path['finished'] + 1 < count($path['chapters']) || $path['to_choose'] ? 'the next chapter opens' : 'your road is complete' }}. @endif{{ $path['done'] ? "You have {$path['done']} approved" . ($path['recent'] ? ", {$path['recent']} of them in the last 30 days." : '.') : 'Your first approved lesson moves you along this road.' }}</p></div>
            <p class="trek__n"><b>{{ $share }}%</b><small>of your road</small></p>
        </div>
        <div class="trek__r">
            <div class="trek__b">
                <span class="trek__k" style="--at: {{ $at }}%" aria-hidden="true">@include('landing.kick', ['id' => 'way', 'full' => true])</span>
                <nav aria-label="Your chapters: {{ $path['finished'] }} of {{ count($path['chapters']) }} finished">
                    @foreach($road as $c)@if($c)<a href="{{ route('curriculum.index') }}#milestone-{{ $c['id'] }}" class="{{ $c['finished'] ? 'is-done' : ($c['current'] ? 'is-now' : '') }}" style="flex-grow: {{ $wide($c) }}; --v: {{ $c['percent'] }}%" data-tip="{{ $c['title'] }}: {{ $c['done'] }} of {{ $c['total'] }}" aria-label="Chapter {{ $c['number'] }}: {{ $c['title'] }}, {{ $c['done'] }} of {{ $c['total'] }}"><b>{{ $c['number'] }}</b></a>
                    @else<a href="{{ route('curriculum.pathway') }}" class="is-choice" style="flex-grow: {{ $usual }}" data-tip="You choose this chapter with your pathway" aria-label="Chapter {{ $loop->iteration }}: you choose it with your pathway"><b>?</b></a>@endif @endforeach
                </nav>
            </div>
            <span class="trek__f">@include('portal.i', ['i' => 'flag'])<span>{{ $path['road_to'] ?? 'The end of your road' }}</span></span>
        </div>

        @if($goal['left'] > 0 && $goal['month'])
            <form class="plan-in" method="POST" action="{{ route('growth.goal') }}" x-data="pace({{ Js::from(['left' => $goal['left'], 'per' => $goal['per_week'], 'need' => $goal['need'], 'goal' => $goal['month']]) }})">@csrf
                <div><label for="pace-n"><b>Lessons a week</b><output for="pace-n" x-text="n"></output></label>
                    <input id="pace-n" type="range" min="0.5" max="10" :max="max" step="0.5" :style="`--h: ${share}%`" x-model.number="n">
                    <p class="faint">{{ $goal['per_week'] > 0 ? "You finish about {$num($goal['per_week'])} a week now, counted over four weeks." : 'No lesson was approved in the last four weeks, so choose what you can keep.' }} {{ $goal['left'] }} are left.</p></div>
                <div class="plan-in__r" :class="gap > 0 && 'is-no'" aria-live="polite"><small>You finish in</small><b x-text="end.label">{{ $goal['finish']?->format('F Y') ?? $month($goal['month']) }}</b>
                    <p x-text="says">Your goal is {{ $month($goal['month']) }}.</p>
                    <input type="hidden" name="goal_month" :value="end.key"><button class="b b--s" x-cloak x-show="gap !== 0" x-text="`Make ${end.label} my goal`"></button></div>
            </form>
        @endif
        @if($letter = $goal['letter'])
            <div class="letter {{ $letter['can'] || $letter['text'] ? 'is-ready' : '' }}" x-data="letter({{ Js::from(['url' => route('curriculum.orientation.letter'), 'text' => $letter['text']]) }})">
                @include('portal.i', ['i' => 'mail'])
                <p x-show="!text">{{ $letter['can'] ? 'You finished your road. The letter you wrote to yourself' . ($letter['on'] ? " on {$letter['on']}" : '') . ' can open now.' : 'The letter you wrote to yourself' . ($letter['on'] ? " on {$letter['on']}" : '') . ' opens at the end of this road.' }}</p>
                <div x-show="text" x-cloak><small>You wrote this{{ $letter['on'] ? " on {$letter['on']}" : '' }}</small><p class="letter__t" x-text="text"></p></div>
                @if($letter['can'])<button type="button" class="b b--main" x-show="!text" @click="open()" :disabled="busy">Open my letter</button>@endif
                <p class="tells is-no" x-show="error" x-cloak x-text="error"></p>
            </div>
        @endif
    </section>

    <div class="two">
        <div>
            <section class="box">
                <div class="box__head"><h2>How to step up</h2></div>
                @if($g['steps'])
                    <ul class="rows">@foreach($g['steps'] as $s)<li><div class="rows__r"><span class="rows__i">@include('portal.i', ['i' => $s['icon']])</span><span class="rows__t"><b>{{ $s['title'] }}</b><small>{{ $s['why'] }}</small></span><a class="b {{ $loop->first ? 'b--main' : '' }}" href="{{ $s['url'] }}" aria-label="{{ $s['cta'] }}: {{ $s['title'] }}">{{ $s['cta'] }}</a></div></li>@endforeach</ul>
                @else
                    <p class="box__in muted">Nothing new is waiting for you right now. When your work comes back from the reviewers, your next step shows here.</p>
                @endif
            </section>

            @if($g['skills'])
            <section class="box">
                <div class="box__head"><h2>What you can do</h2><span class="end faint">From approved work only</span></div>
                @if($skillsNow->isEmpty())<p class="box__in muted">Your first approved lesson starts your first skill.</p>@endif
                <div class="grown">
                    @foreach($skillsNow->values() as $s)
                        {{-- A track can have more than twenty skills: the strongest eight are open, the rest is one click away. --}}
                        @if($loop->index === 8 && $loop->remaining)<details class="grown__far"><summary><b>{{ $loop->remaining + 1 }} more you started</b>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><div>@endif
                        @php $more = $s['more']; $up = $s['percent'] - $s['before']; @endphp
                        <details name="skill"><summary><b>{{ $s['label'] }}</b><span class="grown__m" role="img" aria-label="{{ $s['percent'] }} percent{{ $up > 0 ? ", {$up} of them in the last 30 days" : '' }}"><i style="width: {{ min($s['before'], $s['percent']) }}%"></i><u style="width: {{ max(0, $up) }}%"></u></span><span class="grown__n">@if($up > 0)<em data-tip="Added in the last 30 days">+{{ $up }}</em>@endif{{ $s['percent'] }}%</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                            <div class="grown__in"><p>{{ $s['description'] }}</p>
                                <ul>
                                    @if($more['next'] ?? null)<li>@include('portal.i', ['i' => $more['next']['open'] ? 'arrow' : 'lock'])<span><small>Grows next with</small>@if($more['next']['open'])<a class="text-link" href="{{ $more['next']['url'] }}">{{ $more['next']['title'] }}</a>@else{{ $more['next']['title'] }}<small>{{ $more['next']['chapter'] }}</small>@endif</span></li>
                                    @else<li>@include('portal.i', ['i' => 'check'])<span>Every lesson for this skill is approved.</span></li>@endif
                                    @if($more['built'] ?? [])<li>@include('portal.i', ['i' => 'check'])<span><small>Built by {{ $s['completed'] }} of {{ $s['total'] }} lessons, last by</small>@foreach($more['built'] as $b)<a class="text-link" href="{{ $b['url'] }}">{{ $b['title'] }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</span></li>@endif
                                    @if($more['practice'] ?? null)<li>@include('portal.i', ['i' => 'code'])<span><small>Practice Lab</small><a class="text-link" href="{{ $more['practice']['url'] }}">{{ $more['practice']['solved'] }} of {{ $more['practice']['total'] }} solved</a></span></li>@endif
                                    @if($more['market'] ?? null)<li>@include('portal.i', ['i' => 'market'])<span><small>Employers</small>{{ $more['market']['percent'] }}% of the job adverts we studied ask for {{ $more['market']['label'] }}</span></li>@endif
                                </ul></div></details>
                        @if($loop->last && $loop->index > 8)</div></details>@endif
                    @endforeach
                    @if($skillsAhead->isNotEmpty())
                        <details class="grown__far"><summary><b>{{ $skillsAhead->count() }} {{ Str::plural('skill', $skillsAhead->count()) }} still ahead</b>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                            <ul class="grown__l">@foreach($skillsAhead as $s)<li><b>{{ $s['label'] }}</b><span>{{ $s['description'] }}</span>@if($s['more']['next'] ?? null)<small>Starts in {{ $s['more']['next']['chapter'] }}</small>@endif</li>@endforeach</ul></details>
                    @endif
                </div>
            </section>
            @endif

            @if($v !== null)
            <section class="box box__in">
                <h2 class="h2">How you speak about your work</h2>
                @if(!$v['count'])
                    <p class="muted">You have not talked with your team yet. Open a lesson you started and look for “Talk it through”. Your first answer is kept, so later you can read how far you have come.</p>
                @else
                    <p class="muted">{{ $v['better'] ? "\"{$v['better']['label']}\" grew most: from {$num($v['better']['first'])} to {$num($v['better']['now'])} of 4." : ($v['latest'] ? 'No part has moved yet. That is normal in the first talks.' : 'This is your starting point. Your next talk shows the first difference.') }}{{ $v['averaged'] ? ' Your first three talks against your last three.' : '' }}</p>
                    <ul class="rateds rateds--two">@foreach($v['parts'] as $d)@php $is = $d['now'] ?? $d['first']; $up = round($is - $d['first'], 1); @endphp <li data-tip="{{ $d['how'] }}"><span>{{ $d['label'] }}</span><i role="img" aria-label="{{ $num($is) }} of 4">@for($n = 1; $n <= 4; $n++)<u class="{{ $n <= round($is) ? ($n > round($d['first']) ? 'is-new' : 'is-on') : ($n <= round($d['first']) ? 'is-was' : '') }}"></u>@endfor</i><small class="{{ $up > 0 ? 'is-up' : '' }}">{{ $up > 0 ? "+{$num($up)}" : ($up < 0 ? $num($up) : '') }}</small></li>@endforeach</ul>
                    <div class="then" x-data="{ at: '{{ $v['latest'] ? 'now' : 'then' }}' }">
                        @if($v['latest'])<div class="tabs-in" role="tablist" aria-label="Your words"><button type="button" role="tab" :aria-selected="at === 'then'" @click="at = 'then'">First, {{ $v['first']->created_at->format('j M') }}</button><button type="button" role="tab" :aria-selected="at === 'now'" @click="at = 'now'">Latest, {{ $v['latest']->created_at->format('j M') }}</button></div>@endif
                        <p class="saying" x-show="at === 'then'" @if($v['latest']) x-cloak @endif>{{ Str::limit($v['first']->transcript, 420) }}</p>
                        @if($v['latest'])<p class="saying is-strong" x-show="at === 'now'">{{ Str::limit($v['latest']->transcript, 420) }}</p>@endif
                    </div>
                @endif
            </section>
            @endif
        </div>

        <aside>
            <section class="box box__in">
                <h2 class="h2">Career Capital</h2>
                <p class="big-n"><b>{{ $num($cap['total']) }}</b>{{ $path['next'] ? "{$path['next']} starts at {$num($path['at'])}" : 'The highest level' }}</p>
                @if($path['next'])<div class="meter" role="img" aria-label="{{ $num($cap['total']) }} of {{ $num($path['at']) }}" style="--v: {{ min(100, max(2, round(100 * $cap['total'] / max(1, $path['at'])))) }}%"><i></i></div>@endif
                <p class="muted small-t" style="margin-top:12px">{{ $path['road_to'] ? "Every approved lesson lifts it, and finishing your whole road takes you to {$path['road_to']}." : 'From here, five kinds of work lift it.' }}</p>
                <details class="fold-in" {{ $path['road_to'] ? '' : 'open' }}><summary class="text-link">{{ $path['road_to'] ? 'What lifts it after that' : 'What lifts it' }}</summary>
                    <ul class="lifts">@foreach($cap['parts'] as $c)<li><a href="{{ $c['url'] }}">@include('portal.i', ['i' => $c['icon']])<span><b>{{ $c['label'] }}</b><small>{{ $c['how'] }}</small></span><em data-tip="How much this counts in the score">{{ $c['weight'] }}%</em></a></li>@endforeach</ul></details>
            </section>

            <section class="box box__in">
                <h2 class="h2">Your best and your usual</h2>
                @if(!$p['ready'])
                    <p class="muted small-t">This compares your best reviewed work with your usual. It needs {{ $p['need'] }} approved pieces; you have {{ $p['have'] }}.</p>
                @else
                    <div class="tops" style="--u: {{ $p['usual'] }}%">@foreach($p['last'] as $m)<a href="{{ $m['url'] }}" class="{{ $m['best'] ? 'is-best' : '' }}" style="height: {{ max(4, $m['score']) }}%" data-tip="{{ $m['title'] }}: {{ $m['score'] }}" aria-label="{{ $m['title'] }}: {{ $m['score'] }} out of 100"></a>@endforeach<i></i></div>
                    <dl class="tops__l"><div><dt>Best</dt><dd>{{ $p['best'] }}</dd></div><div><dt>Usual</dt><dd>{{ $p['usual'] }}</dd></div></dl>
                    <p class="small-t">{{ $p['gap'] >= 8 ? 'You already showed you can work at the higher level.' : 'You work close to your best almost every time.' }}@if($p['weak']) Reviewers most often take marks away for <b>{{ $p['weak']['label'] }}</b>, so check that part before you send your next piece.@endif</p>
                @endif
            </section>

            <section class="box box__in">
                <h2 class="h2">Is {{ $track->name }} right for you?</h2>
                <p class="muted small-t">{{ $g['fit']['summary'] }}</p>
                <ul class="signs">@foreach($g['fit']['signs'] as $s)<li class="is-{{ $s['state'] }}"><i>@if($s['state'] !== 'open')@include('portal.i', ['i' => $s['state'] === 'yes' ? 'check' : 'alert'])@endif</i><span><b>{{ $s['title'] }}{{ $s['state'] === 'not_yet' ? ': not yet' : '' }}</b><small>{{ $s['text'] }}</small></span></li>@endforeach</ul>
                <a class="text-link small-t" href="{{ route('help.index') }}">Not sure? Talk to a person</a>
            </section>
        </aside>
    </div>
</div>
@endsection
