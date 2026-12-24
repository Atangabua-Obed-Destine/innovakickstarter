{{--
    A guided workshop: the task, the code and the page it makes. One small change at a time (resources/js/portal/workshop.js).
    @param ?\App\Models\TrackCurriculumActivity $activity  null when the team tries it out
    @param array $workshop  the data, @param array $config  from WorkshopService::page(), @param string $back
--}}
@extends('layouts.focus')

@section('title', $workshop['title'])

@section('content')
<div class="ws" x-data="workshop({{ Js::from($config) }})" :class="'is-' + screen + (typing ? ' is-typing' : '') + (pane === 'page' ? ' on-page' : '')" @keydown.window.ctrl.enter.prevent="go()" @keydown.window.meta.enter.prevent="go()">
    <header class="ws__top">
        <a class="ws__back" href="{{ $back }}">@include('portal.i', ['i' => 'left'])<span>{{ $activity ? 'Back to the lesson' : 'Back' }}</span></a>
        <b class="ws__name only-wide">{{ $workshop['title'] }}</b>
        <button type="button" class="ws__road" @click="road = !road" :aria-expanded="road ? 'true' : 'false'" aria-label="All steps" x-show="screen !== 'hello'" x-cloak>
            <span class="ws__dots" aria-hidden="true"><template x-for="(x, n) in steps" :key="x.key"><i :class="{ 'is-ok': isDone(n), 'is-now': n === at && screen === 'step' }"></i></template></span>
            <span class="ws__count" x-text="last ? 'All ' + steps.length + ' steps done' : 'Step ' + (at + 1) + ' of ' + steps.length"></span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])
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
        <ul>@foreach($workshop['hello']['how'] as [$icon, $name, $says])<li>@include('portal.i', ['i' => $icon, 'ic' => 'i--l'])<span><b>{{ $name }}</b>{{ $says }}</span></li>@endforeach</ul>
        <button type="button" class="b b--main b--l" @click="begin()">Begin with step 1 of {{ count($workshop['steps']) }}@include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</button>
        @include('portal.parts.source', ['pro' => $workshop['hello']['pro'] ?? null])
    </section>

    <div class="ws__desk" x-show="['step', 'end'].includes(screen)" x-cloak>
        {{-- 1. What to do --}}
        <section class="ws__task" aria-label="What to do" x-show="screen === 'step'">
            <div class="ws__read" x-ref="task">
                <p class="ws__part" x-text="s.part"></p>
                <h1><span x-text="at + 1"></span><span x-text="s.name"></span></h1>
                <p class="ws__told" x-show="told" x-cloak role="status"><span x-text="told"></span> <button type="button" class="text-link" x-show="canUndo" @click="undo()">Undo</button></p>
                <p class="ws__text lesson-md" x-html="s.text"></p>
                <div class="ws__do"><b>Your turn</b><p class="lesson-md" x-html="s.task"></p><button type="button" class="text-link only-small" x-show="here && !ok" @click="pane = 'code'; $nextTick(() => reveal(here))" x-text="'Go to line ' + here"></button></div>
                <template x-if="s.example"><div class="ws__ex"><small>An example, about something else</small><pre x-html="colour(s.example)"></pre></div></template>
                <ul class="ws__goals" aria-label="Goals of this step">
                    <template x-for="(g, i) in s.goals" :key="s.key + i"><li :class="goals[i] && 'is-ok'"><i aria-hidden="true"><svg class="i"><use href="#i-check"/></svg></i><span x-text="g.say"></span><span class="sr" x-text="goals[i] ? 'done' : 'open'"></span></li></template>
                </ul>
                <div class="ws__show" x-show="shown" x-cloak><small>This is how it can look. Type it yourself: your fingers learn it too.</small><pre x-html="colour(s.show)"></pre></div>
                <template x-if="s.pro"><p class="ws__pro">@include('portal.i', ['i' => 'bag'])<span><span x-text="s.pro.text"></span> <a class="text-link" :href="s.pro.url" target="_blank" rel="noopener noreferrer" x-text="s.pro.source"></a></span></p></template>
            </div>
            <div class="ws__foot">
                <div class="ws__keys" aria-label="Signs for code">
                    @foreach(['<' => 'less than', '>' => 'greater than', '/' => 'slash', '"' => 'quote mark', '=' => 'equals', '#' => 'hash', '-' => 'dash'] as $sign => $name)<button type="button" @pointerdown.prevent="type({{ Js::from((string) $sign) }})" aria-label="{{ $name }}">{{ $sign }}</button>@endforeach
                </div>
                <div class="ws__says" x-ref="says" aria-live="polite">
                    <template x-if="hint && !ok"><div class="ws__hint">@include('portal.i', ['i' => 'pin'])<div>
                        <p><button type="button" class="ws__line" x-show="hint.line" @click="pane = 'code'; $nextTick(() => reveal(hint.line))" x-text="'Line ' + hint.line"></button> <span x-html="tagged(hint.say)"></span></p>
                        <p class="faint" x-show="same > 1 && s.example">Look at the example once more and compare it with your line, sign by sign.</p>
                    </div></div></template>
                    <template x-if="ok"><p class="ws__right">@include('portal.i', ['i' => 'check'])<span>That works. <span class="only-wide">Look at your page.</span><button type="button" class="text-link only-small" x-show="pane === 'code'" @click="pane = 'page'">Look at your page</button></span></p></template>
                </div>
                <div class="ws__act">
                    <button type="button" class="b b--l" :class="ok && 'b--main'" @click="go()"><span x-text="ok ? (finishes ? 'Finish' : 'Next step') : 'Check my code'"></span><template x-if="ok"><svg class="i i-go"><use href="#i-arrow"/></svg></template></button>
                    <button type="button" class="ws__stuck" x-show="!ok" @click="help = !help" :aria-expanded="help ? 'true' : 'false'">@include('portal.i', ['i' => 'help'])Stuck?</button>
                    <span class="ws__tabs only-small" role="tablist"><button type="button" role="tab" :aria-selected="pane === 'code' ? 'true' : 'false'" @click="pane = 'code'">Code</button><button type="button" role="tab" :aria-selected="pane === 'page' ? 'true' : 'false'" @click="pane = 'page'">Page</button></span>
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

        {{-- 2. The code --}}
        <section class="ws__code box" aria-label="Your code" x-show="screen === 'step'">
            <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'code']){{ $workshop['file'] }}</span>
                <button type="button" @click="neat()" data-tip="Every line starts where it belongs">Tidy</button>
                <button type="button" @click="again()" :disabled="!changed">Start this step again</button></div>
            <div class="ws__scroll" x-ref="scroll"><div class="ws__paper">
                <div class="ws__ink" x-ref="ink" aria-hidden="true" x-html="ink"></div>
                <textarea x-ref="ed" :value="code" @input="wrote($event)" @keydown.enter="if (!$event.ctrlKey && !$event.metaKey) enter($event)" @keydown.tab="if (!$event.shiftKey && !free) { $event.preventDefault(); type('  ') }" @keydown.escape="free = true"
                    @focus="typing = true; free = false" @blur="away()" spellcheck="false" autocapitalize="off" autocomplete="off" autocorrect="off" wrap="soft" aria-label="Your HTML. Press Escape, then Tab, to leave the editor."></textarea>
            </div></div>
        </section>

        {{-- 3. The page it makes --}}
        <section class="ws__page box" aria-label="Your page">
            <div class="ws__bar ws__bar--tab"><span class="ws__tab"><i></i><b x-text="tab || 'No name yet'"></b></span><span class="faint only-wide" x-show="screen === 'step'">Your page, live</span>
                <span class="tabs-in" x-show="screen === 'end'"><button type="button" :aria-selected="styled ? 'false' : 'true'" @click="dress(false)">As you wrote it</button><button type="button" :aria-selected="styled ? 'true' : 'false'" @click="dress(true)">With a style</button></span></div>
            <iframe x-ref="page" sandbox="allow-scripts" title="Your page"></iframe>
            <p class="ws__did" x-show="pageSays" x-text="pageSays" x-cloak role="status"></p>
        </section>

        {{-- The end --}}
        <section class="ws__end" x-show="screen === 'end'" x-ref="done">
            <div class="ws__kick">@include('landing.kick', ['id' => 'wk-end'])</div>
            <h1>{{ $workshop['end']['title'] }}</h1>
            <p>{{ $workshop['end']['says'] }}</p>
            <p class="ws__sum"><b x-text="rows"></b> lines of code, <b x-text="kinds.length"></b> kinds of tags:</p>
            <p class="ws__kinds"><template x-for="k in kinds" :key="k"><code x-text="'<' + k + '>'"></code></template></p>
            <button type="button" class="b" x-show="!styled" @click="dress(true); if (matchMedia('(max-width: 899px)').matches) $refs.page.scrollIntoView({ block: 'center', behavior: 'smooth' })">@include('portal.i', ['i' => 'spark'])See your page with a style</button>
            <p class="note" x-show="styled" x-cloak>@include('portal.i', ['i' => 'info'])<span>{{ $workshop['end']['look'] }}</span></p>
            <template x-if="hard.length"><div class="ws__hard"><b>Worth a second look</b><ul><template x-for="h in hard" :key="h.name"><li><span x-text="h.name"></span><button type="button" class="text-link" x-show="h.n >= 0" @click="told = ''; open(h.n)" x-text="'Step ' + (h.n + 1)"></button></li></template></ul>
                <p class="faint" x-show="back.length" x-text="'Comes back in your Daily Review tomorrow: ' + back.join(', ') + '.'"></p></div></template>
            @include('portal.parts.source', ['pro' => $workshop['end']['pro'] ?? null])
            <p class="lesson-md">{!! preg_replace('~&lt;/?[a-z]+&gt;~', '<code>$0</code>', e($workshop['end']['next'])) !!}</p>
            <div class="ws__out"><a class="b b--main b--l" href="{{ $back }}">{{ $activity ? 'Back to the lesson' : 'Back' }}@include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
                <button type="button" class="b" @click="download()">@include('portal.i', ['i' => 'save'])Keep my page</button>
                <button type="button" class="text-link" x-data="{ sure: false }" @click="sure ? (sure = false, restart()) : sure = true" @click.outside="sure = false" x-text="sure ? 'Yes, begin with an empty page' : 'Do it again from the start'"></button></div>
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
                <p class="faint" x-text="'Piece ' + (play.n + 1) + ' of ' + play.list.length"></p>
                <h2 x-text="play.state === 'right' ? 'That is the one' : 'Which line is wrong?'"></h2>
                <ol class="ws__lines"><template x-for="(l, i) in piece.lines" :key="play.n + '-' + i"><li><button type="button" @click="tap(i, $el)" :disabled="play.state === 'right' && !hits(i)" :class="{ 'is-off': play.off.includes(i), 'is-hit': play.state === 'right' && hits(i) }"><span x-text="i + 1"></span><code x-html="colour(l)"></code></button></li></template></ol>
                <p class="ws__why" aria-live="polite"><span x-show="play.state === 'right'" x-html="tagged(piece.why)"></span><span class="faint" x-show="play.state === 'ask' && play.off.length">Not that one. That line is fine: look again.</span></p>
                <div class="ws__out"><button type="button" class="b b--main b--l" x-ref="onward" x-show="play.state === 'right'" @click="onward()" x-text="play.n + 1 < play.list.length ? 'Next piece' : 'See how it went'"></button><button type="button" class="text-link" x-show="play.state === 'ask'" @click="leave()">Stop the game</button></div>
            </div></template>
            <template x-if="play.state === 'end'"><div class="ws__play" x-ref="score">
                <p class="ws__score"><b x-text="play.first"></b> of <span x-text="play.list.length"></span></p>
                <h2 x-text="play.first === play.list.length ? 'Every one at the first try' : 'found at the first try'"></h2>
                <p class="muted" x-text="play.seconds + ' seconds.' + (play.best !== null && play.first > play.best ? ' Better than your last game: ' + play.best + '.' : '')"></p>
                <p x-show="play.missed.length" x-text="'Look out for: ' + [...new Set(play.missed)].map((k) => cfg.ideas[k].toLowerCase()).join(', ') + '.'"></p>
                <div class="ws__out"><button type="button" class="b b--main b--l" @click="leave()" x-text="last ? 'Back' : 'Go on with step ' + (at + 1)"></button><button type="button" class="b b--l" @click="deal()">Play again</button></div>
            </div></template>
        </div></template>
    </section>
</div>
@if($activity)
    @include('partials.mentor.chat', ['track' => $track, 'contextType' => 'activity', 'contextId' => $activity->id, 'button' => false])
@endif
@endsection
