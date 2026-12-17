@extends('layouts.app')
@section('title', 'My growth')
@section('content')
@include('fellow.language._styles')
@php
    $path = $g['path'];
    $manager = $experience->hasStory() ? $experience->manager() : null;
    $v = $g['voice'];
    $p = $g['potential'];
    $num2 = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 1), '0'), '.');
@endphp
<style>
    .gr-wrap { max-width: 64rem; margin: 0 auto; display: grid; gap: 22px; }
    .gr-wrap > * { min-width: 0; }
    .gr-h { color: #fff; font-size: 1.15rem; font-weight: 700; }
    .gr-sub { color: #94a3b8; font-size: .9rem; margin-top: 2px; }
    .gr-top { display: grid; gap: 22px; } @media (min-width: 900px) { .gr-top { grid-template-columns: 1.15fr 1fr; align-items: center; } }
    .gr-road { display: flex; gap: 4px; margin-top: 16px; } .gr-road span { flex: 1; height: 12px; border-radius: 4px; background: rgba(148, 163, 184, .18); overflow: hidden; }
    .gr-road i { display: block; height: 100%; background: var(--color-primary-500); } .gr-road .now { outline: 2px solid rgba(255, 255, 255, .55); outline-offset: 2px; }
    .gr-step { display: flex; flex-wrap: wrap; gap: 12px 16px; align-items: center; padding: 14px 0; } .gr-step + .gr-step { border-top: 1px solid rgba(148, 163, 184, .12); }
    .gr-step > div { flex: 1; min-width: 200px; } .gr-step p:first-child { color: #fff; font-weight: 600; }
    .gr-two { display: grid; gap: 22px; } .gr-two > * { min-width: 0; } @media (min-width: 900px) { .gr-two { grid-template-columns: 1fr 1fr; align-items: start; } }
    .gr-skill { display: grid; grid-template-columns: minmax(8rem, 1fr) 1.4fr 5.5rem; gap: 12px; align-items: center; padding: 7px 0; font-size: .9rem; color: #e2e8f0; }
    .gr-track { height: 10px; border-radius: 4px; background: rgba(148, 163, 184, .15); overflow: hidden; display: flex; }
    .gr-track .was { background: var(--color-primary-500); } .gr-track .new { background: #facc15; }
    .gr-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; } .gr-num em { font-style: normal; color: #fde047; font-size: .8rem; }
    .gr-sign { display: flex; gap: 12px; padding: 11px 0; } .gr-sign + .gr-sign { border-top: 1px solid rgba(148, 163, 184, .12); }
    .gr-sign b { color: #fff; display: block; font-size: .93rem; } .gr-sign span.t { color: #cbd5e1; font-size: .86rem; }
    .gr-mark { flex: none; width: 1.6rem; height: 1.6rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .8rem; font-weight: 700; border: 2px dashed rgba(148, 163, 184, .4); color: #94a3b8; }
    .gr-mark.yes { border: 0; background: #059669; color: #fff; } .gr-mark.not_yet { border: 2px solid #f59e0b; color: #fcd34d; }
    .gr-weeks { display: flex; gap: 14px; align-items: flex-end; margin-top: 12px; } .gr-weeks > div { flex: 1; text-align: center; font-size: .78rem; color: #94a3b8; }
    .gr-days { display: grid; gap: 3px; margin-bottom: 6px; } .gr-days span { height: 9px; border-radius: 3px; background: rgba(148, 163, 184, .15); } .gr-days span.on { background: var(--color-primary-500); }
    @media (max-width: 520px) { .gr-skill { grid-template-columns: 1fr 5.5rem; } .gr-track { order: 3; } .gr-skill .gr-track { grid-column: 1 / -1; } }
</style>

<div class="gr-wrap">
    <div class="tx-hero">
        <div class="gr-top" style="position: relative; z-index: 1;">
            <div>
                <p class="text-dark-300 text-sm">{{ $track->name }} · {{ $path['level'] }}</p>
                <h1 class="text-2xl font-bold text-white">{{ $path['current'] ? "Chapter {$path['current']['number']}: {$path['current']['title']}" : 'You finished every chapter' }}</h1>
                <p class="text-dark-200 mt-1">
                    @if($path['current'] && $path['current']['done'] < $path['current']['total'])
                        {{ $path['current']['total'] - $path['current']['done'] }} more approved {{ Str::plural('lesson', $path['current']['total'] - $path['current']['done']) }} and {{ $path['finished'] + 1 < count($path['chapters']) ? 'the next chapter opens' : 'you have finished the track' }}.
                    @endif
                    You have {{ $path['done'] }} approved so far{{ $path['recent'] ? ", {$path['recent']} of them in the last 30 days" : '' }}.
                </p>
                <div class="gr-road" role="img" aria-label="{{ $path['finished'] }} of {{ count($path['chapters']) }} chapters finished">
                    @foreach($path['chapters'] as $c)<span title="Chapter {{ $c['number'] }}: {{ $c['title'] }} ({{ $c['done'] }} of {{ $c['total'] }})" class="{{ $c['current'] ? 'now' : '' }}"><i style="width: {{ $c['percent'] }}%"></i></span>@endforeach
                </div>
                <p class="text-dark-400 text-sm mt-2">{{ $path['finished'] }} of {{ count($path['chapters']) }} chapters finished.{{ $path['to_choose'] ? " Your pathway adds {$path['to_choose']} more when you choose it." : '' }}@if($path['next']) Your Career Capital is {{ $num2($path['score']) }}; {{ $path['next'] }} starts at {{ $num($path['at']) }}.@endif @if($path['road_to']) Every finished lesson lifts it; finishing your whole road takes you to {{ $path['road_to'] }}.@endif</p>
            </div>
            @if($manager && $g['line'])
                <div class="flex items-start gap-3">
                    <div class="tx-avatar" style="flex: none;" aria-hidden="true">{{ $manager['initials'] }}</div>
                    <div><p class="text-white">“{{ $g['line'] }}”</p><p class="text-dark-400 text-sm mt-1">{{ $manager['name'] }}, your manager</p></div>
                </div>
            @endif
        </div>
    </div>

    <section class="sp-card sp-card-accent">
        <h2 class="gr-h">How to step up</h2>
        @if(count($g['steps']) > 1)<p class="gr-sub">Start with the first one.</p>@endif
        @forelse($g['steps'] as $s)
            <div class="gr-step"><span style="font-size: 1.4rem;" aria-hidden="true">{{ $s['icon'] }}</span><div><p>{{ $s['title'] }}</p><p class="sp-muted">{{ $s['why'] }}</p></div><a href="{{ $s['url'] }}" class="btn {{ $loop->first ? 'btn-primary' : 'btn-secondary' }}">{{ $s['cta'] }}</a></div>
        @empty
            <p class="text-dark-200 mt-3">Nothing new is waiting for you right now. When your work comes back from the reviewers, your next step shows here.</p>
        @endforelse
    </section>

    @php [$skillsNow, $skillsAhead] = collect($g['skills'])->partition(fn ($s) => $s['percent'] > 0)->all(); @endphp
    @if($g['skills'])
    <section class="sp-card">
        <h2 class="gr-h">What you can do now</h2>
        <p class="gr-sub">Counted from approved work only. Yellow is what you added in the last 30 days.</p>
        <div class="mt-3">
            @foreach($skillsNow as $s)
                <div class="gr-skill"><span>{{ $s['label'] }}</span>
                    <div class="gr-track" role="img" aria-label="{{ $s['label'] }}: {{ $s['percent'] }} percent"><span class="was" style="width: {{ min($s['before'], $s['percent']) }}%"></span><span class="new" style="width: {{ max(0, $s['percent'] - $s['before']) }}%"></span></div>
                    <span class="gr-num">{{ $s['percent'] }}% @if($s['percent'] > $s['before'])<em>+{{ $s['percent'] - $s['before'] }}</em>@endif</span></div>
            @endforeach
        </div>
        @if($skillsNow->isEmpty())<p class="text-dark-200">Your first approved lesson starts your first skill.</p>@endif
        @if($skillsAhead->isNotEmpty())<p class="text-dark-300 text-sm mt-3"><b class="text-white">Still ahead in your track:</b> {{ $skillsAhead->pluck('label')->implode(', ') }}.</p>@endif
        @if($g['strong']->isNotEmpty())
            <p class="text-dark-200 text-sm mt-4"><b class="text-white">Lessons you know well:</b>
                @foreach($g['strong']->take(6) as $l)<a href="{{ route('curriculum.activity.show', $l->id) }}" class="text-primary-300 hover:text-primary-200">{{ $l->title }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
        @endif
    </section>
    @endif

    @if($v !== null)
    <section class="sp-card">
        <h2 class="gr-h">How you speak about your work</h2>
        @if(!$v['count'])
            <p class="text-dark-200 mt-2">You have not talked with your team yet. Open a lesson you started and look for “Talk it through”. Your first answer is kept here, so later you can read how far you have come.</p>
        @else
            <p class="gr-sub">{{ $v['better'] ? "The part that grew most: {$v['better']['label']}, from {$num($v['better']['first'])} to {$num($v['better']['now'])} of 4." : ($v['latest'] ? 'No part has moved yet. That is normal in the first talks.' : 'This is your starting point. Your next talk shows the first difference.') }}{{ $v['averaged'] ? ' Yellow is the growth from your first three talks to your last three.' : '' }}</p>
            <div class="gr-two mt-4">
                <div>
                    @foreach($v['parts'] as $part)
                        @php $now = $part['now'] ?? $part['first']; @endphp
                        <div class="gr-skill" title="{{ $part['how'] }}"><span>{{ $part['label'] }}</span>
                            <div class="gr-track" role="img" aria-label="{{ $part['label'] }}: {{ $num($now) }} of 4"><span class="was" style="width: {{ 25 * min($part['first'], $now) }}%"></span><span class="new" style="width: {{ 25 * max(0, $now - $part['first']) }}%"></span></div>
                            <span class="gr-num">{{ $num($now) }} of 4</span></div>
                    @endforeach
                </div>
                <div class="space-y-3">
                    <div><p class="text-dark-400 text-sm mb-1">Your first talk, {{ $v['first']->created_at->format('j M') }}</p><p class="sp-quote">“{{ Str::limit($v['first']->transcript, 260) }}”</p></div>
                    @if($v['latest'])<div><p class="text-dark-400 text-sm mb-1">Your latest, {{ $v['latest']->created_at->format('j M') }}</p><p class="sp-quote sp-quote-strong">“{{ Str::limit($v['latest']->transcript, 260) }}”</p></div>@endif
                </div>
            </div>
        @endif
    </section>
    @endif

    <div class="gr-two">
        <section class="sp-card">
            <h2 class="gr-h">Are you working at your best?</h2>
            @if(!$p['ready'])
                <p class="text-dark-200 mt-2">We compare your best reviewed work with your usual. That needs {{ $p['need'] }} approved pieces; you have {{ $p['have'] }}.</p>
            @else
                <p class="text-dark-200 mt-2">Your best is <b class="text-white">{{ $p['best'] }} out of 100</b>, for “{{ $p['best_title'] }}”. Your usual is <b class="text-white">{{ $p['usual'] }}</b>.
                    {{ $p['gap'] >= 8 ? 'You already showed you can work at the higher level.' : 'You work close to your best almost every time.' }}</p>
                @if($p['weak'])<p class="text-dark-200 mt-2">Reviewers most often take marks away for <b class="text-white">{{ $p['weak']['label'] }}</b> ({{ $p['weak']['score'] }} on average). Check that part before you send your next piece.</p>@endif
            @endif
            <p class="text-white font-semibold mt-5">Days you were active</p>
            <div class="gr-weeks">
                @foreach($g['pace'] as $w)
                    <div><div class="gr-days" role="img" aria-label="{{ $w['days'] }} days">@foreach(range(7, 1) as $n)<span class="{{ $n <= $w['days'] ? 'on' : '' }}"></span>@endforeach</div><b class="text-white">{{ $w['days'] }}</b><br>{{ $w['label'] }}</div>
                @endforeach
            </div>
        </section>
        <section class="sp-card">
            <h2 class="gr-h">Is {{ $track->name }} right for you?</h2>
            <p class="gr-sub">{{ $g['fit']['summary'] }}</p>
            <div class="mt-2">
                @foreach($g['fit']['signs'] as $s)
                    <div class="gr-sign"><span class="gr-mark {{ $s['state'] }}" aria-hidden="true">{{ ['yes' => '✓', 'not_yet' => '!', 'open' => ''][$s['state']] }}</span><div><b>{{ $s['title'] }}{{ $s['state'] === 'not_yet' ? ': not yet' : '' }}</b><span class="t">{{ $s['text'] }}</span></div></div>
                @endforeach
            </div>
            <p class="sp-muted mt-3">These are signs, not a judgement. Not sure? <a class="text-primary-400" href="{{ route('help.index') }}">Talk to a person on our team</a>.</p>
        </section>
    </div>
</div>
@endsection
