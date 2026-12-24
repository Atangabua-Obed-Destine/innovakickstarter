{{--
    A guided workshop: the task, the code and what it makes. One small change at a time (resources/js/portal/workshop.js).
    What belongs to one language stands in workshop/html-*, sql-*, python-* and policy-*.blade.php.
    @param ?\App\Models\TrackCurriculumActivity $activity  null when the team tries it out
    @param array $workshop  the data, @param array $config  from WorkshopService::page(), @param string $back
--}}
@extends('layouts.focus')

@section('title', $workshop['title'])
@php
    $lang = $workshop['language']; $asks = $lang !== 'html'; $log = ($workshop['game']['kind'] ?? null) === 'log'; $writing = $workshop['writing'] ?? 'message'; $writes = in_array($lang, ['sql', 'policy'], true); // it ends with a message to a person
    // the signs that are hard to find on a phone, and the words that are different in each language
    [$signs, $say] = match ($lang) {
        'sql' => [["'" => 'quote mark', '*' => 'star', ',' => 'comma', '=' => 'equals', '>' => 'greater than', '<' => 'less than', '(' => 'open bracket', ')' => 'close bracket', '%' => 'percent'],
            ['check' => 'Check my query', 'keep' => 'Keep my queries', 'again' => 'step 1', 'piece' => 'Table', 'next' => 'Next table', 'off' => 'Not that one. That number is right: count again.']],
        'python' => [['"' => 'quote mark', '(' => 'open bracket', ')' => 'close bracket', '=' => 'equals', '{' => 'open curly bracket', '}' => 'close curly bracket', ':' => 'colon', '*' => 'star', '/' => 'slash'],
            ['check' => 'Check my code', 'keep' => 'Keep my program', 'again' => 'an empty program', 'piece' => 'Program', 'next' => 'Next program', 'off' => 'Not that. Go through it once more, line by line.']],
        'policy' => [['"' => 'quote mark', ':' => 'colon', ',' => 'comma', '{' => 'open curly bracket', '}' => 'close curly bracket', '[' => 'open square bracket', ']' => 'close square bracket', '/' => 'slash', '*' => 'star'],
            ['check' => 'Check my policy', 'keep' => 'Keep my work', 'again' => 'the first policy', 'piece' => 'Door', 'next' => 'Next door', 'off' => 'Not this one. Read the rule once more, sign by sign.']],
        default => [['<' => 'less than', '>' => 'greater than', '/' => 'slash', '"' => 'quote mark', '=' => 'equals', '#' => 'hash', '-' => 'dash'],
            ['check' => 'Check my code', 'keep' => 'Keep my page', 'again' => 'an empty page', 'piece' => 'Piece', 'next' => 'Next piece', 'off' => 'Not that one. That line is fine: look again.']],
    };
    $say = ($log ? ['piece' => 'Log', 'next' => 'Next log', 'off' => 'Not that one. That line is what you would expect: look again.'] : []) + $say;
@endphp

@push('before')@vite("resources/js/workshop/{$lang}.js")@endpush

@section('content')
<div class="ws ws--{{ $lang }}" x-data="workshop({{ Js::from($config) }})" :class="'is-' + screen + (typing ? ' is-typing' : '') + {{ ['html' => "(pane === 'page' ? ' on-page' : '')", 'sql' => "(writes ? ' is-letter' : ok ? ' is-right' : '')", 'policy' => "(writes ? ' is-letter' : ok ? ' is-right' : '') + (s.kind === 'doors' ? ' is-doors' : '')"][$lang] ?? "(ok ? ' is-right' : '')" }}" @keydown.window.ctrl.enter.prevent="go()" @keydown.window.meta.enter.prevent="go()">
    <header class="ws__top">
        <a class="ws__back" href="{{ $back }}">@include('portal.i', ['i' => 'left'])<span>{{ $activity ? 'Back to the lesson' : 'Back' }}</span></a>
        <b class="ws__name only-wide">{{ $workshop['title'] }}</b>
        <button type="button" class="ws__road" @click="road = !road" :aria-expanded="road ? 'true' : 'false'" aria-label="All steps" x-show="!['hello', 'wait'].includes(screen)" x-cloak>
            <span class="ws__dots" aria-hidden="true"><template x-for="(x, n) in steps" :key="x.key"><i :class="{ 'is-ok': isDone(n), 'is-now': n === at && screen === 'step' }"></i></template></span>
            <span class="ws__count" x-text="extra ? 'One more question' : last ? 'All ' + steps.length + ' steps done' : 'Step ' + (at + 1) + ' of ' + steps.length"></span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])
        </button>
        <span class="ws__lost" x-show="lost" x-cloak role="status">@include('portal.i', ['i' => 'alert'])<span>Not sent yet. It is kept on this device.</span></span>
    </header>

    {{-- All steps: look back at a finished one, or see what comes --}}
    <div class="ws__all box" x-show="road" x-cloak @click.outside="if (!$event.target.closest('.ws__road')) road = false" @keydown.escape.window="road = false">
        <template x-for="p in parts" :key="p.name"><div>
            <h3 x-text="p.name"></h3>
            <template x-for="x in p.steps" :key="x.key">
                <button type="button" class="row" :disabled="!isDone(x.n) && x.n !== at" :class="x.n === at && 'is-on'" @click="told = ''; open(x.n)">
                    <span class="ws__n" :class="isDone(x.n) && 'is-ok'"><template x-if="isDone(x.n)"><svg class="i"><use href="#i-check"/></svg></template><template x-if="!isDone(x.n)"><span x-text="x.n + 1"></span></template></span><span x-text="x.name"></span>
                </button>
            </template>
        </div></template>
        <div><h3>On the way</h3><button type="button" class="row" @click="told = ''; pause(at)"><span class="ws__n">@include('portal.i', ['i' => 'play'])</span><span>{{ $workshop['game']['name'] }}<small x-text="game ? 'Your best: ' + game.found + ' of ' + game.of : 'A short game'"></small></span></button></div>
    </div>

    {{-- Before the first step --}}
    <section class="ws__hello" x-show="screen === 'hello'">
        <div class="ws__kick">@include('landing.kick', ['id' => 'wk'])</div>
        <p class="faint">Workshop</p>
        <h1>{{ $workshop['title'] }}</h1>
        <p class="ws__who">{{ $workshop['hello']['who'] }}</p>
        @isset($workshop['hello']['ask'])@php [$who, $says] = $workshop['hello']['ask']; $who = $workshop['people'][$who]; @endphp
        <div class="ws__msg"><span class="ava">{{ $who['sign'] }}</span><p><b>{{ $who['name'] }}</b> <small>{{ $who['role'] }}</small><span>{{ str_replace('{name}', $config['name'], $says) }}</span></p></div>@endisset
        <ul>@foreach($workshop['hello']['how'] as [$icon, $name, $says])<li>@include('portal.i', ['i' => $icon, 'ic' => 'i--l'])<span><b>{{ $name }}</b>{{ $says }}</span></li>@endforeach</ul>
        <button type="button" class="b b--main b--l" @click="start()">Begin with step 1 of {{ count($workshop['steps']) }}@include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</button>
        @include('portal.parts.source', ['pro' => $workshop['hello']['pro'] ?? null])
    </section>

    @includeIf("fellow.curriculum.workshop.{$lang}-wait")

    <div class="ws__desk" x-show="['step', 'end'].includes(screen)" x-cloak>
        {{-- 1. What to do --}}
        <section class="ws__task" aria-label="What to do" x-show="screen === 'step'">
            <div class="ws__read" x-ref="task">
                <div class="ws__part"><span x-text="s.part"></span>@isset($workshop['case'])<b class="ws__left" x-show="!extra" :class="!left && 'is-ok'"><span x-text="(left || {{ (int) $workshop['case']['sum'] }}).toLocaleString('en-US') + ' {{ $workshop['case']['unit'] }} ' + (left ? '{{ $workshop['case']['open'] }}' : '{{ $workshop['case']['shut'] }}')"></span></b>@endisset</div>
                @isset($workshop['board'])<ol class="ws__five" x-show="!extra" aria-label="The questions of this case"><template x-for="b in board" :key="b.step"><li :class="b.ok && 'is-ok'"><span x-text="b.name"></span><span class="sr" x-text="b.ok ? 'answered' : 'open'"></span></li></template></ol>@endisset
                <h1><span x-text="at + 1" x-show="!extra"></span><span x-text="s.name"></span></h1>
                <p class="ws__told" x-show="told" x-cloak role="status"><span x-text="told"></span> <button type="button" class="text-link" x-show="canUndo" @click="undo()">Undo</button></p>
                @if($asks)<template x-if="s.ask"><div class="ws__msg"><span class="ava" x-text="who(s.ask[0]).sign"></span><p><b x-text="who(s.ask[0]).name"></b> <small x-text="who(s.ask[0]).role"></small><span x-text="fill(s.ask[1])"></span></p></div></template>@endif
                <p class="ws__text lesson-md" x-html="s.text" x-show="s.text"></p>
                <div class="ws__do"><b>Your turn</b><p class="lesson-md" x-html="s.task"></p><button type="button" class="text-link only-small" x-show="here > 1 && !ok" @click="{{ $lang === 'html' ? "pane = 'code'; " : '' }}$nextTick(() => reveal(here))" x-text="'Go to line ' + here"></button></div>
                <template x-if="s.example"><div class="ws__ex"><small>An example, about something else</small><pre x-html="colour(s.example)"></pre></div></template>
                <ul class="ws__goals" aria-label="Goals of this step">
                    <template x-for="(g, i) in s.goals" :key="s.key + i"><li :class="goals[i] && 'is-ok'"><i aria-hidden="true"><svg class="i"><use href="#i-check"/></svg></i><span x-text="g.say"></span><span class="sr" x-text="goals[i] ? 'done' : 'open'"></span></li></template>
                </ul>
                <div class="ws__show" x-show="shown" x-cloak><small @if($writes) x-show="!s.plain"@endif>This is how it can look. Type it yourself: your fingers learn it too.</small>@if($writes)<p x-show="writes || s.plain" x-text="s.show"></p><pre x-show="!writes && !s.plain" x-html="writes || s.plain ? '' : colour(s.show)"></pre>@else<pre x-html="colour(s.show)"></pre>@endif</div>
                <template x-if="s.pro && (!s.pro.after || ok)"><p class="ws__pro">@include('portal.i', ['i' => 'bag'])<span><span x-text="s.pro.text"></span> <a class="text-link" :href="s.pro.url" target="_blank" rel="noopener noreferrer" x-text="s.pro.source"></a></span></p></template>
                @if($lang === 'sql')<details class="ws__know" x-show="known.length && !writes && !extra" :open="!matchMedia('(max-width: 899px)').matches"><summary>What you know so far <span x-text="known.length"></span></summary><ol><template x-for="k in known" :key="k.key"><li x-text="k.text"></li></template></ol></details>@endif
            </div>
            <div class="ws__foot" x-ref="foot">
                <div class="ws__keys" aria-label="Signs for code" style="--n: {{ count($signs) }}">
                    @foreach($signs as $sign => $name)<button type="button" @pointerdown.prevent="type({{ Js::from((string) $sign) }})" aria-label="{{ $name }}">{{ $sign }}</button>@endforeach
                </div>
                @if($lang === 'sql')<button type="button" class="ws__jump only-small" x-show="jump && !inView && !writes" x-cloak @click="toAnswer()">@include('portal.i', ['i' => 'grid'])<b x-text="jump"></b><span>See the answer</span>@include('portal.i', ['i' => 'down'])</button>@endif
                @if($lang === 'python')<button type="button" class="ws__jump only-small" :class="fault && !meant && 'is-no1'" x-show="jump && !inView" x-cloak @click="toAnswer()">@include('portal.i', ['i' => 'paper'])<b x-text="jump"></b><span>See it</span>@include('portal.i', ['i' => 'down'])</button>@endif
                @if($lang === 'policy')<button type="button" class="ws__jump only-small" :class="(fault || count.much) && 'is-no1'" x-show="jump && !inView" x-cloak @click="toAnswer()">@include('portal.i', ['i' => 'lock'])<b x-text="jump"></b><span>See the doors</span>@include('portal.i', ['i' => 'down'])</button>@endif
                <div class="ws__says" x-ref="says" aria-live="polite">
                    <template x-if="hint && !ok{{ $writes ? ' && !judges' : '' }}"><div class="ws__hint">@include('portal.i', ['i' => 'pin'])<div>
                        <p><button type="button" class="ws__line" x-show="hint.line" @click="{{ $lang === 'html' ? "pane = 'code'; " : '' }}$nextTick(() => reveal(hint.line))" x-text="'Line ' + hint.line"></button> <span x-html="tagged(hint.say)"></span></p>
                        <p class="faint" x-show="same > 1 && s.example">Look at the example once more and compare it with your line, sign by sign.</p>
                    </div></div></template>
                    @include("fellow.curriculum.workshop.{$lang}-right")
                </div>
                <div class="ws__act">
                    <button type="button" class="b b--l" :class="ok && 'b--main'" @click="go()"><span x-text="ok ? {{ $writes ? "writes && !sent ? 'Send it' : " : '' }}extra ? 'Back to the end' : finishes ? 'Finish' : 'Next step' : {{ $writes ? "(writes ? 'Check my {$writing}' : s.kind ? 'Check it' : '{$say['check']}')" : "'{$say['check']}'" }}"></span><template x-if="ok"><svg class="i i-go"><use href="#i-arrow"/></svg></template></button>
                    <button type="button" class="ws__stuck" x-show="!ok" @click="help = !help" :aria-expanded="help ? 'true' : 'false'">@include('portal.i', ['i' => 'help'])Stuck?</button>
                    @if($lang === 'html')<span class="ws__tabs only-small" role="tablist"><button type="button" role="tab" :aria-selected="pane === 'code' ? 'true' : 'false'" @click="pane = 'code'">Code</button><button type="button" role="tab" :aria-selected="pane === 'page' ? 'true' : 'false'" @click="pane = 'page'">Page</button></span>@endif
                    <kbd class="only-wide">Ctrl Enter</kbd>
                </div>
                <div class="chips" x-show="help && !ok" x-cloak>
                    <button type="button" class="chip" @click="check(); help = false">Give me a hint</button>
                    @if($mentor)<button type="button" class="chip" @click="$dispatch('mentor-ask', { message: question('Can you explain this step more simply, with a small example about something else?') }); help = false">Ask {{ $mentor['short'] }} to explain it</button>@endif
                    <button type="button" class="chip" x-show="wrong >= 3 && !shown" @click="reveals(); help = false; $nextTick(() => $refs.task.querySelector('.ws__show').scrollIntoView({ block: 'center' }))">Show me how it looks</button>
                    @if($activity)<button type="button" class="chip" @click="$dispatch('ask-human', { question: 'In the workshop, step ' + (at + 1) + ' (' + s.name + '): ', activity_id: '{{ $activity->id }}' }); help = false">Ask a person</button>@endif
                    <small class="faint" x-show="wrong < 3 && !shown">After three checks you can see how it looks.</small>
                </div>
            </div>
        </section>

        {{-- 2. The code, and 3. what it makes --}}
        @include("fellow.curriculum.workshop.{$lang}-desk")

        {{-- The end --}}
        <section class="ws__end" x-show="screen === 'end'" x-ref="done">
            <div class="ws__kick">@include('landing.kick', ['id' => 'wk-end'])</div>
            <h1>{{ $workshop['end']['title'] }}</h1>
            <p>{{ $workshop['end']['says'] }}</p>
            @include("fellow.curriculum.workshop.{$lang}-end")
            <template x-if="hard.length"><div class="ws__hard"><b>Worth a second look</b><ul><template x-for="h in hard" :key="h.name"><li><span x-text="h.name"></span>@if($asks)<span class="ws__did1" x-show="didMore(h.idea)">@include('portal.i', ['i' => 'check'])Done</span><button type="button" class="text-link" x-show="hasMore(h.idea) && !didMore(h.idea)" @click="more(h.idea)">One more question</button>@endif<button type="button" class="text-link"@if($asks) x-show="!hasMore(h.idea)"@endif @click="told = ''; h.n < 0 ? pause(at) : open(h.n)" x-text="h.n < 0 ? 'Play again' : 'Step ' + (h.n + 1)"></button></li></template></ul>
                <p class="faint" x-show="back.length" x-text="'Comes back in your Daily Review tomorrow: ' + back.join(', ') + '.'"></p></div></template>
            @include('portal.parts.source', ['pro' => $workshop['end']['pro'] ?? null])
            <p class="lesson-md">{!! preg_replace(['~&lt;/?[a-z]+&gt;|&#039;\d[\d-]+&#039;~', '~`([^`]+)`~'], ['<code>$0</code>', '<code>$1</code>'], e($workshop['end']['next'])) !!}</p>
            <div class="ws__out"><a class="b b--main b--l" href="{{ $back }}">{{ $activity ? 'Back to the lesson' : 'Back' }}@include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
                <button type="button" class="b" @click="download()">@include('portal.i', ['i' => 'save']){{ $say['keep'] }}</button>
                <button type="button" class="text-link" x-data="{ sure: false }" @click="sure ? (sure = false, restart()) : sure = true" @click.outside="sure = false" x-text="sure ? 'Yes, begin with {{ $say['again'] }}' : 'Do it again from the start'"></button></div>
        </section>
    </div>

    {{-- The game on the way --}}
    <section class="ws__game" x-show="screen === 'game'" x-cloak>
        <template x-if="play"><div class="box">
            <template x-if="play.state === 'hello'"><div class="ws__play">
                <div class="ws__kick">@include('landing.kick', ['id' => 'wk-game'])</div>
                <p class="faint">A short break</p><h1>{{ $workshop['game']['name'] }}</h1><p>{{ $workshop['game']['says'] }}</p>
                <div class="ws__out"><button type="button" class="b b--main b--l" @click="deal()">Play</button><button type="button" class="b b--l" @click="leave()" x-text="last ? 'Back' : 'Go on with step ' + (at + 1)"></button></div>
            </div></template>
            <template x-if="piece && ['ask', 'right'].includes(play.state)"><div class="ws__play">
                <p class="faint" x-text="'{{ $say['piece'] }} ' + (play.n + 1) + ' of ' + play.list.length"></p>
                <h2 x-text="play.state === 'right' ? 'That is the one' : {{ $lang === 'policy' ? 'piece.ask' : Js::from($workshop['game']['ask'] ?? 'Which line is wrong?') }}"></h2>
                @if($log)<p class="ws__about1" x-text="piece.says"></p>@elseif($lang === 'sql')<div class="ws__table ws__table--game"><table><thead><tr><template x-for="c in piece.columns" :key="play.n + c"><th x-text="c" :class="typeof piece.rows[0][piece.columns.indexOf(c)] === 'number' && 'is-num'"></th></template></tr></thead><tbody><template x-for="(row, k) in piece.rows" :key="play.n + '-' + k"><tr><template x-for="(v, m) in row" :key="m"><td :class="typeof v === 'number' && 'is-num'" x-html="v === null ? '<i>NULL</i>' : v"></td></template></tr></template></tbody></table></div>@endif
                @if($lang === 'python')<pre class="ws__small" x-html="colour(piece.code.join('\n'))"></pre>@endif
                <ol class="ws__lines{{ $log ? ' ws__lines--log' : '' }}"><template x-for="(l, i) in piece.lines" :key="play.n + '-' + i"><li><button type="button" @click="tap(i, $el)" :disabled="play.state === 'right' && !hits(i)" :class="{ 'is-off': play.off.includes(i), 'is-hit': play.state === 'right' && hits(i) }"><span x-text="i + 1"></span>@if($lang === 'policy')<span class="ws__rule"><b x-text="l.name"></b><template x-for="(r, k) in l.rules" :key="k"><span><i :class="r[0] === 'Deny' && 'is-no'" x-text="r[0]"></i><template x-for="(v, n) in [r[1], r[2]]" :key="n"><code x-html="v.replace(/\*/g, '<u>*</u>')"></code></template><small x-show="r[3]">only with the code from the phone</small></span></template></span>@elseif($lang === 'python')<span class="ws__out1" :class="l.startsWith('It stops') && 'is-words'" x-text="l"></span>@elseif($log)<template x-for="(v, k) in l" :key="k"><span class="ws__cell" :class="{ failure: 'is-bad', success: 'is-ok' }[v]" x-text="v"></span></template>@else<code x-html="colour(l)"></code>@endif @if($lang === 'sql' && !$log)<b x-text="piece.gives[i] + (piece.gives[i] === 1 ? ' row' : ' rows')"></b>@endif</button></li></template></ol>
                <p class="ws__why" aria-live="polite"><span x-show="play.state === 'right'" x-html="tagged(piece.why)"></span><span class="faint" x-show="play.state === 'ask' && play.off.length">{{ $say['off'] }}</span></p>
                <div class="ws__out"><button type="button" class="b b--main b--l" x-ref="onward" x-show="play.state === 'right'" @click="onward()" x-text="play.n + 1 < play.list.length ? '{{ $say['next'] }}' : 'See how it went'"></button><button type="button" class="text-link" x-show="play.state === 'ask'" @click="leave()">Stop the game</button></div>
            </div></template>
            <template x-if="play.state === 'end'"><div class="ws__play" x-ref="score">
                <p class="ws__score"><b x-text="play.first"></b> of <span x-text="play.list.length"></span></p>
                <h2 x-text="play.first === play.list.length ? 'Every one at the first try' : 'found at the first try'"></h2>
                <p class="muted" x-text="play.seconds + ' seconds.' + (play.best !== null && play.first > play.best ? ' Better than your last game: ' + play.best + '.' : '')"></p>
                <p x-show="play.missed.length" x-text="'Look out for: ' + lookOut + '.'"></p>
                <div class="ws__out"><button type="button" class="b b--main b--l" @click="leave()" x-text="last ? 'Back' : 'Go on with step ' + (at + 1)"></button><button type="button" class="b b--l" @click="deal()">Play again</button></div>
            </div></template>
        </div></template>
    </section>
</div>
@if($activity)
    @include('partials.mentor.chat', ['track' => $track, 'contextType' => 'activity', 'contextId' => $activity->id, 'button' => false])
@endif
@endsection
