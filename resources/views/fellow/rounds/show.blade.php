{{-- One round: register, wait for the start, the problems with their inputs, the scoreboard, and the solutions afterwards. --}}
@extends('layouts.app')

@section('title', $round->title)
@section('crumb', $round->title)

@php
    $A = \App\Models\KickstartAttempt::class;
    $live = $state === 'live';
    $open = $problems->isNotEmpty() && ($ranked || $practiceMode);
    $end = $round->endsAt();
    $verdict = session('verdict');
    $points = $problems->flatMap->testSets->sum('points');
    $rookie = in_array('rookie', $divisions, true);
    // Everything the page needs to know about each input, once: the markup and the clocks use the same.
    $sets = $problems->flatMap(fn ($p) => $p->testSets->map(function ($s) use ($p, $states, $rankedStates, $practiceMode, $round, $A) {
        $st = $states[$s->id] ?? null; $a = $st['open'] ?? null;
        $small = $p->testSets->firstWhere('kind', 'small')?->id;
        $once = $s->isLarge() && !$practiceMode;
        $on = $a && now()->lte($a->deadline_at->copy()->addSeconds($A::GRACE_SECONDS));
        return ['id' => $s->id, 'letter' => $p->letter, 'kind' => $s->kind, 'minutes' => $s->minutes, 'points' => $s->points, 'once' => $once,
            'start' => route('rounds.start', [$round, $s]), 'wrong' => (int) ($st['wrong'] ?? 0), 'ended' => false, 'used' => $once && $st && !$on,
            'solved' => !$once && ($st['solved'] ?? false), 'sent' => (bool) ($st['last']->submitted_at ?? null),
            'locked' => $s->isLarge() && !($states[$small]['solved'] ?? false) && !($rankedStates[$small]['solved'] ?? false),
            'open' => $on ? ['left' => $a->secondsLeft(), 'download' => route('rounds.download', $a), 'submit' => route('rounds.submit', $a), 'file' => $a->fileName(), 'sent' => (bool) $a->submitted_at] : null];
    }))->keyBy('id');
    $done = fn ($p) => $sets->where('letter', $p->letter)->every(fn ($s) => $s['solved'] || ($s['once'] && $s['sent']));
    $at = ($verdict ? $problems->first(fn ($p) => $p->testSets->contains('id', $verdict['set'])) : null) ?? $problems->first(fn ($p) => !$done($p)) ?? $problems->first();
    $cfg = $open ? ['key' => "iks-round-{$round->id}", 'csrf' => csrf_token(), 'live' => $live, 'left' => $live ? max(0, (int) now()->diffInSeconds($end, false)) : null,
        'tabs' => [...$problems->map(fn ($p) => "problem-{$p->letter}"), ...($round->is_warmup ? [] : ['board'])], 'first' => "problem-{$at->letter}", 'judged' => $verdict['set'] ?? null, 'won' => ($verdict['status'] ?? '') === 'correct',
        'problems' => $problems->map(fn ($p) => ['letter' => $p->letter, 'sample' => (string) $p->sample_output, 'tolerance' => (float) ($p->testSets->max('tolerance') ?? 0)])->values()->all(), 'sets' => $sets->values()->all()] : null;
@endphp

@section('content')
<div class="page" @if($open) x-data="round({{ Js::from($cfg) }})" @endif>
    <header class="ph"><div><h1>{{ $round->title }}</h1>
        <p>@if($round->is_warmup)One easy problem to learn the way once. Nothing here is ranked, so take your time.@elseif($practiceMode)The round of {{ $round->localStart()->format('j F Y') }} is over. The problems stay open to practise, with their solutions. Nothing you do here changes the ranking.@else{{ $round->localStart()->format('l j F Y, H:i') }} to {{ $end->copy()->timezone(\App\Models\KickstartRound::TIMEZONE)->format('H:i') }} in Cameroon. {{ $live && $open ? "{$points} points to win." : $round->durationLabel() . ', four problems.' }}@endif</p></div>
        <div class="ph__go"><a class="b" href="{{ route('rounds.guide') }}">@include('portal.i', ['i' => 'book'])Read the guide</a></div></header>

    @if($open)
        @if($live)
            <dl class="box sum sum--now">
                <div><dt>Time left</dt><dd :class="left < 600 && 'is-low'" x-text="over ? 'It is over' : clock(left)"></dd></div>
                <div><dt>Your points</dt><dd>{{ $myRow['score'] ?? 0 }} <small>of {{ $points }}</small></dd></div>
                <div><dt>Your place</dt><dd>@if($myRow && $myRow['score']){{ $myRow['division_rank'] }} <small>{{ $entry->divisionLabel() }}</small>@else<small>{{ $entry->divisionLabel() }}, no points yet</small>@endif</dd></div>
                <div class="only-wide"><dt>Taking part</dt><dd>{{ $crowd }}</dd></div>
            </dl>
        @elseif($myRow)
            <section class="box endcard">
                <span class="endcard__k">@include('landing.kick', ['id' => 'end', 'full' => true])</span>
                <div><h2>{{ $myRow['division_rank'] && $myRow['division_rank'] <= 3 ? "Place {$myRow['division_rank']} in {$entry->divisionLabel()}. That is yours!" : ($myRow['score'] ? "You brought home {$myRow['score']} points" : 'You were there, and that counts') }}</h2>
                    <p class="muted">@if($entry->verified_at)The team heard you explain your solutions: your place is verified, and employers see it on your profile.@elseif($myRow['division_rank'] && $myRow['division_rank'] <= 3)The team will invite you to explain your solutions in a short call. After that your place is verified for employers.@else Look at the problem where you lost the most points first. Its solution says where most people went wrong.@endif</p></div>
                <dl class="sum"><div><dt>Points</dt><dd>{{ $myRow['score'] }} <small>of {{ $points }}</small></dd></div><div><dt>{{ $entry->divisionLabel() }}</dt><dd>{{ $myRow['division_rank'] ? "Place {$myRow['division_rank']}" : 'No place' }}</dd></div><div><dt>Time</dt><dd>{{ \App\Services\KickstartService::clock($myRow['penalty']) }}</dd></div></dl>
            </section>
        @endif

        <div class="tabs-in tabs-in--l tabs-in--r" role="tablist" aria-label="Problems">
            @foreach($problems as $p)<button type="button" role="tab" :aria-selected="at === 'problem-{{ $p->letter }}' ? 'true' : 'false'" @click="at = 'problem-{{ $p->letter }}'"><b>{{ $p->letter }}</b><span>{{ $p->title }}</span>@if($done($p))@include('portal.i', ['i' => 'check'])@endif<em x-show="running('{{ $p->letter }}')" x-text="running('{{ $p->letter }}')" x-cloak></em></button>@endforeach
            @unless($round->is_warmup)<button type="button" role="tab" :aria-selected="at === 'board' ? 'true' : 'false'" @click="at = 'board'"><span>Scoreboard</span></button>@endunless
        </div>

        @if($round->is_warmup)<div class="note note--info">@include('portal.i', ['i' => 'flask'])<div><b>Warm-up.</b> Nothing here is ranked. Go the whole way once, exactly as in a real round: sample, download, run, give back.</div></div>@endif

        @foreach($problems as $p)
            @php $L = $p->letter; $csv = $p->input_extension === 'csv'; @endphp
            <div class="rdp" x-show="at === 'problem-{{ $L }}'" x-cloak>
                <div class="rdp__l">
                    <article class="box read-page__t">
                        <div class="rdp__h"><h2>{{ $L }}. {{ $p->title }}</h2><span class="muted">{{ $p->testSets->sum('points') }} points</span></div>
                        <div class="lesson-md">{{ \App\Support\LessonMarkdown::render($p->statement) }}</div>
                        @if($p->sample_input !== null)
                            <div class="rdp__two">
                                <div><p><b>Sample input</b><a class="text-link" href="{{ route('rounds.sample', [$round, $p]) }}">Download</a></p><div class="lesson-md"><pre><code>{{ rtrim(\Illuminate\Support\Str::limit($p->sample_input, 4000)) }}</code></pre></div></div>
                                <div><p><b>Sample output</b></p><div class="lesson-md"><pre><code>{{ rtrim((string) $p->sample_output) }}</code></pre></div></div>
                            </div>
                        @endif
                    </article>
                    @if($practiceMode && ($p->analysis || $p->solution))
                        <details class="box file"><summary class="box__head"><h2>The solution, explained</h2><span class="faint small-t">Try it yourself first</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><div class="rdp__s">
                            @if($p->analysis)<div class="lesson-md">{{ \App\Support\LessonMarkdown::render($p->analysis) }}</div>@endif
                            @if($p->solution)<p><b>{{ $p->solution_file }}</b>@if($p->solutionCommand()) <span class="muted">Run it with <code>{{ $p->solutionCommand() }}</code></span>@endif</p><div class="lesson-md"><pre><code>{{ rtrim($p->solution) }}</code></pre></div>@endif
                        </div></details>
                    @endif
                </div>

                <aside class="rdp__r"><section class="box">
                    <div class="box__head"><h2>Your work</h2></div>
                    <ol class="asks">
                        @if($p->sample_output !== null)
                            <li :class="ready('{{ $L }}') && 'is-done'"><i><span x-show="!ready('{{ $L }}')">1</span><span x-show="ready('{{ $L }}')" x-cloak>@include('portal.i', ['i' => 'check'])</span></i><div>
                                <div class="asks__t"><b>Is your code right on the sample?</b><span class="faint">free</span></div>
                                <textarea class="field field--code rdp__m" rows="3" x-model="mine.{{ $L }}" spellcheck="false" placeholder="Paste what your code printed for the sample" aria-label="What your code printed for the sample"></textarea>
                                <template x-if="sample('{{ $L }}')"><div>
                                    <p class="tells" :class="sample('{{ $L }}').ok ? 'is-ok' : 'is-no'"><svg class="i" aria-hidden="true"><use :href="sample('{{ $L }}').ok ? '#i-check' : '#i-info'"/></svg><span x-text="sample('{{ $L }}').text"></span></p>
                                    <dl class="differs" x-show="!sample('{{ $L }}').ok && sample('{{ $L }}').want"><dt>Sample</dt><dd x-text="sample('{{ $L }}').want"></dd><dt>Yours</dt><dd x-text="sample('{{ $L }}').got || 'nothing'"></dd></dl>
                                </div></template>
                            </div></li>
                        @endif
                        @foreach($p->testSets as $set)
                            @include('fellow.rounds._input', ['c' => $sets[$set->id], 'n' => $loop->iteration + ($p->sample_output !== null ? 1 : 0), 'rs' => $practiceMode && $ranked ? ($rankedStates[$set->id] ?? null) : null, 'verdict' => ($verdict['set'] ?? null) === $set->id ? $verdict['status'] : null])
                        @endforeach
                    </ol>
                    @if($done($p) && ($to = $problems->first(fn ($x) => !$done($x))))<button type="button" class="onward onward--in" @click="at = 'problem-{{ $to->letter }}'; scrollTo({ top: 0, behavior: 'smooth' })"><span class="onward__t"><small>Go on</small><b>{{ $to->letter }}. {{ $to->title }}</b></span><span class="onward__go">@include('portal.i', ['i' => 'arrow'])</span></button>@endif
                </section></aside>
            </div>
        @endforeach

        @unless($round->is_warmup)<section class="box" x-show="at === 'board'" x-cloak id="board-in">@include('fellow.rounds._board')</section>@endunless
    @elseif($ranked)
        {{-- In, and waiting for the start --}}
        <div class="two">
            <div><section class="box pick"><div class="pick__in">
                <p class="state s-done">@include('portal.i', ['i' => 'check'])You are in: {{ $entry->divisionLabel() }}</p>
                <h2>The problems appear right here</h2>
                <p class="muted">On {{ $round->localStart()->format('l j F') }} at {{ $round->localStart()->format('H:i') }} this page opens them by itself. {{ $crowd > 1 ? ($crowd - 1) . ' ' . ($crowd === 2 ? 'other fellow is' : 'other fellows are') . ' in too.' : '' }}</p>
                @include('fellow.rounds._count', ['to' => $round->starts_at])
                <div class="acts"><a class="b b--main" href="{{ route('rounds.calendar', $round) }}">@include('portal.i', ['i' => 'calendar'])Put it in my calendar</a></div>
            </div><span class="pick__k">@include('landing.kick', ['id' => 'wait', 'full' => true])</span></section>
            @if($round->intro)<section class="box read-page__t"><div class="lesson-md">{{ \App\Support\LessonMarkdown::render($round->intro) }}</div></section>@endif</div>
            <aside><section class="box side"><div class="box__head"><h2>Get ready</h2></div><div class="box__in">@include('fellow.rounds._ready', ['key' => "iks-ready-{$round->id}"])</div></section></aside>
        </div>
    @elseif(in_array($state, ['upcoming', 'live'], true))
        <div class="two">
            <div>
                <form method="POST" action="{{ route('rounds.register', $round) }}" class="box join" x-data="{ mine: false, noai: false, quiet: false }">
                    @csrf
                    <h2>Register</h2>
                    <p class="muted">{{ $live ? 'The round is running. You can still join: the clock of the round is the same for everyone.' : 'It takes a minute. You can look at everything first.' }}</p>
                    <fieldset><legend>Your division</legend><div class="join__d">
                        <label class="opt" @unless($rookie) aria-disabled="true" @endunless><input type="radio" name="division" value="rookie" {{ $rookie ? 'checked' : 'disabled' }}><span><b>Rookie</b><small>{{ $rookie ? "Up to Chapter {$round->rookie_max_chapter}. You are ranked with other rookies only." : "Up to Chapter {$round->rookie_max_chapter}. You are in Chapter {$chapter} already, so Open is yours." }}</small></span></label>
                        <label class="opt"><input type="radio" name="division" value="open" {{ $rookie ? '' : 'checked' }}><span><b>Open</b><small>For everyone who wants the full challenge. The problems are the same.</small></span></label>
                    </div></fieldset>
                    <fieldset><legend>My pledge</legend>
                        <label class="pledge"><input type="checkbox" x-model="mine"><span>I write my own code, and I give back the code I really ran.</span></label>
                        <label class="pledge"><input type="checkbox" x-model="noai"><span>No AI during the round: no ChatGPT, Copilot, Gemini, and not my mentor here.</span></label>
                        <label class="pledge"><input type="checkbox" x-model="quiet"><span>I share no code, input or answer before the end.</span></label>
                        <input type="hidden" name="pledge" :value="mine && noai && quiet ? 1 : ''">
                        <p class="faint small-t">Your code is compared with everybody's, and the team may ask you to explain it.</p>
                        @error('pledge')<p class="tells is-no">{{ $message }}</p>@enderror
                    </fieldset>
                    <button class="b b--main b--l" :disabled="!(mine && noai && quiet)">{{ $live ? 'Join and see the problems' : 'I am in' }}</button>
                </form>
                @if($round->intro)<section class="box read-page__t"><div class="lesson-md">{{ \App\Support\LessonMarkdown::render($round->intro) }}</div></section>@endif
            </div>
            <aside>
                <section class="box side"><div class="box__head"><h2>{{ $live ? 'It ends in' : 'It starts in' }}</h2></div><div class="box__in">@include('fellow.rounds._count', ['to' => $live ? $end : $round->starts_at, 'reload' => true])<p class="muted small-t">{{ $crowd === 0 ? 'Nobody has joined yet. Be the first.' : ($crowd === 1 ? 'One fellow is in.' : "{$crowd} fellows are in.") }}</p></div></section>
                <section class="box side"><div class="box__head"><h2>Get ready</h2></div><div class="box__in">@include('fellow.rounds._ready', ['key' => "iks-ready-{$round->id}"])</div></section>
            </aside>
        </div>
    @endif
</div>
@endsection
