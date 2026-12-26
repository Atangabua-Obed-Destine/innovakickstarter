{{-- The interview room. Before: who it is, what comes, how it works, the microphone. Then one question at a time, answered out loud or in an editor. --}}
@extends('layouts.app')

@section('title', 'Interview room')
@section('crumb', 'Interview room')
@section('deep', '1')

@php
    $b = $briefing;
    $who = $b['interviewer']['name'] ?? 'Your interviewer';
    $plain = trim(preg_replace('/^(Mr|Mrs|Ms|Dr)\.?\s+/', '', $who));
    $initials = collect(explode(' ', $plain))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->join('');
    $short = collect(explode(' ', $plain))->last();
    $manner = Str::of((string) ($b['interviewer']['style'] ?? ''))->before('. ')->finish('.')->toString();
    $langs = ['javascript' => 'JavaScript', 'typescript' => 'TypeScript', 'python' => 'Python', 'php' => 'PHP', 'dart' => 'Dart', 'sql' => 'SQL', 'bash' => 'Bash', 'yaml' => 'YAML', 'csharp' => 'C#', 'html' => 'HTML', 'css' => 'CSS'];
    $lang = fn ($l) => $langs[strtolower((string) $l)] ?? ucfirst((string) $l);
    $cfg = [
        'urls' => [
            'begin' => route('interviews.begin', $interview),
            'state' => route('interviews.state', $interview),
            'answer' => route('interviews.answer', $interview),
            'transcribe' => route('interviews.transcribe', $interview),
            'events' => route('interviews.events', $interview),
            'finish' => route('interviews.finish', $interview),
            'scoreStatus' => route('interviews.score-status', $interview),
            'results' => route('interviews.show', $interview),
        ],
        'csrf' => csrf_token(),
        'begun' => $b['begun'],
        'transcription' => $transcription,
        'sandbox' => $sandbox,
        'interviewerName' => $who,
        'langs' => $langs,
        'warmUp' => $b['warm_up'],
    ];
    $mode = ['voice' => ['mic', 'you speak'], 'code' => ['code', 'code editor'], 'sql' => ['data', 'SQL editor']];
    $scenes = ['meet' => 'Who you meet', 'plan' => 'What comes', 'rules' => 'How it works', 'ready' => 'Your microphone'];
@endphp

@section('content')
<div id="iks-room" class="room" x-data="interviewRoom({{ Js::from($cfg) }})" :data-exam="phase === 'interview' ? '' : null">

    {{-- ======================= BEFORE ======================= --}}
    <div x-show="phase === 'briefing' || phase === 'resume'" class="page read-page">
        <header><a class="les__up" href="{{ route('interviews.index') }}">@include('portal.i', ['i' => 'left'])Mock interviews</a>
            <ol class="stages" x-show="phase === 'briefing'">@foreach($scenes as $k => $t)<li :class="{ 'is-now': at === {{ $loop->index }}, 'is-done': at > {{ $loop->index }} }"><button type="button" @click="at = {{ $loop->index }}">@include('portal.i', ['i' => ['meet' => 'user', 'plan' => 'route', 'rules' => 'shield', 'ready' => 'mic'][$k]]){{ $t }}</button></li>@endforeach</ol>
        </header>

        <section class="box brief">
            <div class="scene" x-show="phase === 'briefing' && at === 0">
                <div class="brief__who"><span class="face face--xxl" aria-hidden="true">{{ $initials }}</span><div>
                    <p class="faint">{{ $b['practice'] ? 'Practice, it does not count' : ($b['warm_up'] ? 'Your warm-up interview' : 'The interview of your chapter') }}{{ $b['chapter'] ? ': ' . $b['chapter']['title'] : '' }}</p>
                    <h1>You meet {{ $who }}</h1><p class="muted">{{ $b['interviewer']['title'] ?? '' }}</p>@if(mb_strlen($manner) > 3)<p>{{ $manner }}</p>@endif</div></div>
                <div class="brief__job"><h3>The job: {{ $b['role']['title'] ?? 'your first job in tech' }}</h3>@if(!empty($b['role']['summary']))<p class="muted">{{ $b['role']['summary'] }}</p>@endif</div>
            </div>

            <div class="scene" x-show="phase === 'briefing' && at === 1" x-cloak>
                <h2>{{ $b['questions'] }} questions in about {{ $b['minutes'] }} minutes</h2>
                <p class="lead">One at a time, each with its own clock. {{ $short }} may ask back, also about a project of yours.</p>
                <ol class="rounds-in">@foreach($b['rounds'] as $r)<li style="flex-grow: {{ $r['count'] }}"><i>@include('portal.i', ['i' => $mode[$r['answer_mode']][0] ?? 'pencil'])</i><b>{{ $r['label'] }}</b><small>{{ $r['count'] }} {{ Str::plural('question', $r['count']) }}, {{ $mode[$r['answer_mode']][1] ?? $r['answer_mode'] }}{{ $r['language'] && $r['answer_mode'] === 'code' && !Str::contains($r['label'], $lang($r['language']), true) ? ' (' . $lang($r['language']) . ')' : '' }}</small></li>@endforeach</ol>
                <h3>What {{ $short }} listens for</h3>
                <div class="listens">@foreach($b['rubric'] as $r)<details><summary>{{ $r['label'] }}@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><p class="muted">{{ $r['what_it_means'] }}</p></details>@endforeach</div>
                <p class="tells">@include('portal.i', ['i' => 'target'])<span>{{ $b['warm_up'] ? 'This is your warm-up: there is no pass mark. Answer at least half of the questions as well as you can, and it counts.' : 'The pass mark is ' . $b['pass_mark'] . ' of 100.' }} Afterwards you see what a strong answer has, for every question.</span></p>
            </div>

            <div class="scene" x-show="phase === 'briefing' && at === 2" x-cloak>
                <h2>How it works</h2>
                <ul class="ways">
                    @foreach([['mic', 'You speak', 'Press the button, talk, press again. Your words appear, and you can correct what was heard wrong. Then you send.'],
                        ['split', 'Full screen, no camera', 'Stay in full screen and on this tab. When you leave, it is noted with how long you were away.'],
                        ['pencil', 'Your own words', 'Pasting is switched off, and so is copying the question. Both are noted.'],
                        ['clock', 'Every question has a clock', 'When it runs out you can still send what you have.'],
                        ['help', 'Not knowing is allowed', 'Say what you do know and how you would find out the rest. That is worth more than skipping.']] as [$i, $t, $d])
                        <li><i>@include('portal.i', ['i' => $i])</i><div><b>{{ $t }}</b><p class="muted">{{ $d }}</p></div></li>
                    @endforeach
                </ul>
                <p class="tells">@include('portal.i', ['i' => 'users'])<span>What is noted never fails you on its own. A person looks at it together with your answers.</span></p>
            </div>

            <div class="scene" x-show="phase === 'briefing' && at === 3" x-cloak>
                <h2>Is your microphone listening?</h2>
                <p class="lead">Say for three seconds: "My name is {{ explode(' ', trim(auth()->user()->name))[0] }}, and I am ready for my interview."</p>
                <div class="mic">
                    <button type="button" class="rec rec--s" :class="mic.state === 'recording' && 'is-on'" :style="{ '--l': rec.level / 100 }" @click="micTest()" :disabled="mic.state === 'recording' || mic.state === 'transcribing'" aria-label="Test the microphone">@include('portal.i', ['i' => 'mic'])</button>
                    <div><p x-show="mic.state === 'idle' && !mic.error" class="muted">Press the microphone to test it.</p><p x-show="mic.state === 'recording'" x-cloak><b x-text="`Speak now: ${mic.count}`"></b></p><p x-show="mic.state === 'transcribing'" x-cloak class="muted">Writing down what I heard…</p>
                        <p x-show="mic.text" x-cloak class="tells is-ok" style="margin:0">@include('portal.i', ['i' => 'check'])<span x-text="`I heard: &quot;${mic.text}&quot;`"></span></p><p x-show="mic.error" x-cloak class="tells is-no" style="margin:0">@include('portal.i', ['i' => 'alert'])<span x-text="mic.error"></span></p></div>
                </div>
                <label class="pledge"><input type="checkbox" x-model="consent"><span>I answer on my own: no help from others, no notes, no AI tools. My answers and what is noted are shared with my reviewer.</span></label>
                <p class="tells" x-show="!fsSupported" x-cloak>@include('portal.i', ['i' => 'info'])<span>This browser cannot switch to full screen, for example on an iPhone. You can still take the interview: stay on this page.</span></p>
            </div>

            <div class="scene" x-show="phase === 'resume'" x-cloak><h1>{{ $short }} is waiting</h1><p class="lead">You are in the middle of the interview, and the clock of the question kept running.</p></div>

            <p class="tells is-no" x-show="error" x-text="error" x-cloak role="alert"></p>
            <div class="brief__go">
                <button type="button" class="b" x-show="phase === 'briefing' && at > 0" x-cloak @click="at--">Back</button>
                <button type="button" class="b b--main b--l" x-show="phase === 'briefing' && at < 3" @click="at++">Next</button>
                <button type="button" class="b b--main b--l" x-show="phase === 'briefing' && at === 3" x-cloak :disabled="!consent || busy" @click="start()"><span x-text="busy ? 'Starting…' : 'Enter full screen and start'">Enter full screen and start</span></button>
                <button type="button" class="b b--main b--l" x-show="phase === 'resume'" x-cloak :disabled="busy" @click="resume()">Back to full screen, and go on</button>
            </div>
        </section>
    </div>

    {{-- ======================= THE INTERVIEW ======================= --}}
    <div x-show="phase === 'interview'" x-cloak class="live" :class="prompt && prompt.answer_mode !== 'voice' && 'is-code'">
        <header class="live__top">
            <span class="face face--l" aria-hidden="true">{{ $initials }}</span>
            <div class="live__who"><b>{{ $who }}</b><small x-text="busy ? 'is reading your answer…' : (rec.on ? 'is listening' : (rec.busy ? 'is writing down what you said…' : 'waits for your answer'))"></small></div>
            <div class="live__n" x-show="prompt"><span x-text="prompt ? `Question ${prompt.n} of ${prompt.total}` : ''"></span><i><template x-for="k in (prompt ? prompt.total : 0)" :key="k"><u :class="{ 'is-done': k < prompt.n, 'is-now': k === prompt.n }"></u></template></i></div>
            <p class="live__c" x-show="totalLeft !== null"><b x-text="clock(totalLeft)"></b><small>left</small></p>
            <button type="button" class="b b--s" @click="sure = 'end'">End</button>
        </header>

        <div class="live__in">
            {{-- The conversation (the interviewer's text cannot be selected or copied) --}}
            <div class="live__log" x-ref="log" @copy="onCopy($event)" @cut="onCopy($event)">
                <template x-for="(m, i) in messages" :key="i">
                    <div class="mc-msg" :class="m.role === 'fellow' ? 'mc-user' : 'mc-bot no-pick'" @contextmenu="m.role !== 'fellow' && $event.preventDefault()">
                        <template x-if="m.code"><pre class="sb-out" x-text="m.code"></pre></template>
                        <template x-if="m.role === 'fellow'"><span x-text="m.text"></span></template>
                        {{-- Interviewer text: rendered and escaped on the server (code blocks, bold). --}}
                        <template x-if="m.role !== 'fellow'"><div class="lesson-md" x-html="m.html || ''"></div></template>
                    </div>
                </template>
                <div class="mc-msg mc-bot" x-show="busy"><span class="dots"><i></i><i></i><i></i></span></div>
                <template x-if="prompt && prompt.setup_html"><div class="live__set no-pick lesson-md" x-html="prompt.setup_html" @copy="onCopy($event)"></div></template>
            </div>

            <div class="live__me">
                {{-- Code or SQL --}}
                <div x-show="prompt && prompt.answer_mode !== 'voice'" class="live__code">
                    <p class="faint" x-text="prompt && prompt.answer_mode === 'sql' ? 'Write your SQL here. You can run it.' : `Write your ${cfg.langs[prompt?.language] || 'code'} here.`"></p>
                    <textarea class="sb-editor" x-model="code" spellcheck="false" autocapitalize="off" autocomplete="off" @keydown="codeKey($event)" @paste="blockPaste($event)" @drop="blockDrop($event)" @dragover.prevent @beforeinput="beforeInput($event)" @input="burst('code')" aria-label="Code editor"></textarea>
                    <div class="desk__b"><button type="button" class="b" x-show="runnable()" @click="runCode()" :disabled="run.busy" x-text="run.busy ? 'Running…' : 'Run'"></button><span class="faint" x-text="run.status"></span></div>
                    <template x-if="run.table"><div class="desk__t"><table class="sb-table"><thead><tr><template x-for="(c, i) in run.table.columns" :key="i"><th x-text="c"></th></template></tr></thead><tbody><template x-for="(row, i) in run.table.rows" :key="i"><tr><template x-for="(v, j) in row" :key="j"><td x-text="v === null ? 'NULL' : v"></td></template></tr></template></tbody></table><p class="faint desk__s" x-show="run.table.more" x-text="run.table.more"></p></div></template>
                    <pre class="sb-out" x-show="run.output" x-text="run.output"></pre>
                    <pre class="sb-out is-bad" x-show="run.error" x-text="run.error"></pre>
                </div>

                {{-- Speaking --}}
                <div class="live__say">
                    <div class="live__r">
                        <button type="button" class="rec" x-show="!micOff" :class="{ 'is-on': rec.on, 'is-late': qLeft <= 0, 'is-low': qLeft > 0 && qLeft < 30 }" :style="{ '--l': rec.level / 100, '--q': prompt ? Math.max(0, qLeft) / Math.max(1, prompt.time_limit_seconds) : 1 }" @click="rec.on ? stopRec() : startRec()" :disabled="rec.busy || busy" :aria-label="rec.on ? 'Stop recording' : 'Record your answer'"><span x-show="!rec.on">@include('portal.i', ['i' => 'mic'])</span><span x-show="rec.on" x-cloak>@include('portal.i', ['i' => 'stop'])</span></button>
                        <div><b x-text="micOff ? 'You are typing' : (rec.on ? `Recording, ${clock(rec.seconds)}. Press again when you are done.` : (rec.busy ? 'Writing down what you said…' : (answer ? 'Say more, or send it' : (prompt && prompt.answer_mode !== 'voice' ? 'Explain your code out loud, if you like' : 'Press and answer out loud'))))"></b>
                            <small :class="qLeft <= 0 ? 'is-late' : (qLeft < 30 ? 'is-low' : '')" x-text="totalLeft !== null && totalLeft <= 0 ? 'The time of the interview is over.' : qLeft > 0 ? `${clock(qLeft)} left for this question` : 'Time is up for this one: send what you have.'"></small></div>
                    </div>
                    <textarea class="field" x-show="answer || micOff" x-model="answer" rows="5" :placeholder="micOff ? 'Type your answer here.' : ''" @keydown="key()" @paste="blockPaste($event)" @drop="blockDrop($event)" @dragover.prevent @beforeinput="beforeInput($event)" @input="burst('answer')" aria-label="Your answer"></textarea>
                    <p class="faint small-t" x-show="answer && !micOff">Correct words that were heard wrong.</p>
                    <p class="tells is-no" x-show="error" x-cloak role="alert">@include('portal.i', ['i' => 'alert'])<span x-text="error"></span></p>
                    <p x-show="kept.length && !rec.on && !rec.busy" x-cloak><button type="button" class="b" @click="again()">Try my recording again</button></p>
                    <p class="tells is-no" x-show="notice" x-cloak role="status">@include('portal.i', ['i' => 'info'])<span x-text="notice"></span></p>
                    <div class="live__go"><button type="button" class="b b--main b--l" @click="send(false)" :disabled="!canSend()" x-text="busy ? 'Sending…' : 'Send my answer'"></button>
                        <button type="button" class="text-link" @click="sure = 'skip'" :disabled="busy || rec.on">I don't know this one</button>
                        <label class="faint"><input type="checkbox" x-model="micOff" @change="if (micOff) { log('mic_off'); dropRec(); }"> My microphone isn't working</label></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Asking first stays inside the room: a browser question box would throw the fellow out of full screen. --}}
    <div class="sure" x-show="sure" x-cloak @keydown.escape.window="sure = null"><div class="box" role="alertdialog" aria-modal="true" :aria-label="sure === 'end' ? 'End the interview?' : 'Skip this question?'">
        <h2 x-text="sure === 'end' ? 'End the interview now?' : 'Skip this question?'"></h2>
        <p class="muted" x-text="sure === 'end' ? 'It is scored on the answers you gave so far.' + (rec.on || rec.busy || kept.length ? ' Your recording is not sent yet.' : (hasAnswer() ? ' The answer on your screen is not sent yet.' : '')) + (cfg.warmUp ? ' It counts when you answered at least half of the questions.' : '') : 'Saying what you do know, and how you would find out the rest, is almost always worth more.'"></p>
        <div class="acts"><button type="button" class="b b--main" @click="sure = null" x-text="sure === 'end' ? 'Stay' : 'I will try'"></button><button type="button" class="b" @click="const s = sure; sure = null; s === 'end' ? finish('fellow_ended') : send(true)" x-text="sure === 'end' ? 'End it' : 'Skip it'"></button></div>
    </div></div>

    {{-- ======================= SCORING ======================= --}}
    <div x-show="phase === 'scoring'" x-cloak class="page read-page"><section class="box empty">
        <div class="empty__kick">@include('landing.kick', ['id' => 'score', 'full' => true])</div>
        <h2>Well done for finishing it</h2><p>Your scorecard is being written. That takes about a minute, and it opens by itself.</p><span class="dots" style="margin-top:12px"><i></i><i></i><i></i></span>
        <p style="margin-top:16px"><a :href="cfg.urls.results" class="text-link">Open the results page</a></p>
    </section></div>

    {{-- Out of full screen: moved under <body> so it covers the whole window. It only shows when the fellow is out of full screen, so living outside the full-screen element is fine. --}}
    <template x-teleport="body">
        <div class="sure" x-show="overlay && phase === 'interview'" x-cloak><div class="box">
            <h2>Come back to full screen</h2>
            <p class="muted">The interview needs it. The clock of the question keeps running, and time away is noted for your reviewer.</p>
            <div class="acts"><button type="button" class="b b--main b--l" @click="enterFullscreen()">Return to full screen</button></div>
        </div></div>
    </template>
</div>
@endsection

@push('scripts')
<script src="{{ asset('course-files/practice/practice-lab.js') }}?v=2"></script>
<script>
function interviewRoom(cfg) {
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    // On a phone only one of the two can use the microphone: the recording, or the browser's own listening.
    const phone = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    return {
        cfg,
        phase: cfg.begun ? 'resume' : 'briefing',
        at: 0, sure: null, consent: false, busy: false, error: '', notice: '', ending: false,
        fsSupported: !!(document.fullscreenEnabled || document.webkitFullscreenEnabled),
        overlay: false,
        mic: { state: 'idle', text: '', error: '', count: 3 },
        messages: [], prompt: null, turn: 0,
        answer: '', code: '', micOff: false, source: 'none', voiceSeconds: 0,
        rec: { on: false, busy: false, level: 0, seconds: 0 },
        run: { busy: false, output: '', error: '', table: null, status: '' },
        qLeft: 0, totalLeft: null,
        events: [], away: { fs: null, hidden: null, blur: null },
        stats: { keystrokes: 0, max_burst: 0, heard_chars: 0 }, lens: { answer: 0, code: 0 },
        stream: null, recorder: null, sr: null, hush: null, recStart: 0, raf: null, audioCtx: null,
        // clip: the number of the newest recording, an older one has nothing to say any more. kept: recordings that are not written down yet.
        clip: 0, writing: null, kept: [], serverOff: !cfg.transcription, noSR: false, browserParts: 0,
        askAgain: 0, retried: false, autoSent: 0,

        init() {
            const fsChange = () => this.onFullscreen();
            document.addEventListener('fullscreenchange', fsChange);
            document.addEventListener('webkitfullscreenchange', fsChange);
            document.addEventListener('visibilitychange', () => this.onVisibility());
            window.addEventListener('blur', () => { if (this.phase === 'interview' && !document.hidden) this.away.blur = Date.now(); });
            window.addEventListener('focus', () => {
                if (this.away.blur && this.phase === 'interview') {
                    const ms = Date.now() - this.away.blur;
                    if (ms > 1500) this.log('blur', { duration_ms: ms });
                }
                this.away.blur = null;
            });
            window.addEventListener('pagehide', () => this.beacon());
            this.$watch('at', () => { scrollTo({ top: 0 }); this.$nextTick(() => this.$root.querySelector('.stages .is-now')?.scrollIntoView({ block: 'nearest', inline: 'center' })); });
            setInterval(() => this.tick(), 1000);
            setInterval(() => { if (this.phase === 'interview' && !document.hidden) this.flush(); }, 60000);
        },

        // ------------------------------------------------ helpers
        clock(s) { s = Math.max(0, Math.floor(s || 0)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); },
        log(type, extra = {}) { if (this.events.length < 190) this.events.push(Object.assign({ type, turn: this.turn }, extra)); },
        takeEvents() { const e = this.events; this.events = []; return e; },
        // Never throws: without a connection the status is 0.
        async post(url, body) {
            let r;
            try { r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify(body || {}) }); }
            catch (e) { return { ok: false, status: 0, data: {} }; }
            let data = {}; try { data = await r.json(); } catch (e) {}
            return { ok: r.ok, status: r.status, data };
        },
        scroll() {
            this.$nextTick(() => {
                const el = this.$refs.log, last = el && [...el.querySelectorAll('.mc-bot')].filter(x => x.offsetParent).pop();
                if (el) el.scrollTop = el.scrollHeight;
                // On a phone the question and the editor scroll together: start at the question.
                if (last && el.parentElement.scrollHeight > el.parentElement.clientHeight + 4) el.parentElement.scrollTop = last.offsetTop - el.parentElement.offsetTop - 8;
            });
        },
        tick() {
            if (this.phase !== 'interview') return;
            if (this.rec.on) this.rec.seconds = Math.round((Date.now() - this.recStart) / 1000);
            if (this.prompt) this.qLeft--;
            if (this.totalLeft !== null && --this.totalLeft <= -5) this.timeUp();
        },
        // The clock of the whole interview is over. The answer in the works still counts for two minutes: it is sent, then the interview ends.
        timeUp() {
            const over = -this.totalLeft;
            if (this.busy || this.ending || (this.rec.busy && over < 300)) return; // a slow upload gets its time
            if (over < 100) {
                if (this.rec.on) {
                    if (over >= 45) this.stopRec(); else this.notice = 'The time is over. Finish your sentence and press the button: this answer still counts.';
                    return;
                }
            }
            if (this.kept.length && !this.retried && over < 300) { // a recording that never reached the server goes again until it does
                if (Date.now() < this.askAgain) return;
                this.askAgain = Date.now() + 8000; this.retried = true;
                this.again();
                return;
            }
            if (this.hasAnswer() && this.autoSent < 3) {
                if (over < 30) { this.notice = 'The time is over. This is your last answer: send it, or it is sent for you in a moment.'; return; }
                if (Date.now() < this.askAgain) return;
                this.askAgain = Date.now() + 8000; this.autoSent++;
                this.send(false);
                return;
            }
            if (Date.now() < this.askAgain) return;
            this.askAgain = Date.now() + 10000;
            this.finish('time_up');
        },

        // ------------------------------------------------ full screen & focus
        async enterFullscreen() {
            const el = document.getElementById('iks-room');
            try {
                if (el.requestFullscreen) await el.requestFullscreen();
                else if (el.webkitRequestFullscreen) el.webkitRequestFullscreen();
                else throw new Error('unsupported');
            } catch (e) {
                if (!this.fsSupported) this.log('fullscreen_unsupported');
            }
        },
        isFullscreen() { return !!(document.fullscreenElement || document.webkitFullscreenElement); },
        onFullscreen() {
            if (this.phase !== 'interview' || this.ending) return;
            if (!this.isFullscreen()) { this.away.fs = Date.now(); this.overlay = true; }
            else { if (this.away.fs) this.log('fullscreen_exit', { duration_ms: Date.now() - this.away.fs }); this.away.fs = null; this.overlay = false; }
        },
        onVisibility() {
            if (this.phase !== 'interview' || this.ending) return;
            if (document.hidden) { this.away.hidden = Date.now(); if (this.rec.on) this.stopRec(); }
            else if (this.away.hidden) {
                this.log('visibility_hidden', { duration_ms: Date.now() - this.away.hidden });
                this.away.hidden = null;
                if (this.fsSupported && !this.isFullscreen()) this.overlay = true;
            }
        },
        beacon() {
            if (this.phase !== 'interview' || !navigator.sendBeacon) return;
            const fd = new FormData();
            fd.append('_token', cfg.csrf);
            fd.append('events', JSON.stringify(this.takeEvents().concat([{ type: 'page_left', turn: this.turn }])));
            navigator.sendBeacon(cfg.urls.events, fd);
        },
        async flush() {
            const events = this.takeEvents();
            const r = await this.post(cfg.urls.events, { events });
            if (r.status === 0) this.events = events.concat(this.events);
        },

        // ------------------------------------------------ blocked input
        blockPaste(e) { e.preventDefault(); const t = (e.clipboardData && e.clipboardData.getData('text')) || ''; this.log('paste_blocked', { chars: t.length }); this.notice = 'Pasting is turned off in the interview.'; },
        blockDrop(e) { e.preventDefault(); this.log('drop_blocked'); this.notice = 'Dropping text is turned off in the interview.'; },
        beforeInput(e) {
            if (e.inputType && /^insertFrom(Paste|Drop|Yank|PasteAsQuotation)/.test(e.inputType)) { e.preventDefault(); this.log(e.inputType.includes('Drop') ? 'drop_blocked' : 'paste_blocked'); this.notice = 'Pasting is turned off in the interview.'; }
        },
        onCopy(e) { e.preventDefault(); this.log('copy_blocked'); this.notice = 'Copying the interviewer\'s text is turned off.'; },
        key() { this.stats.keystrokes++; },
        burst(field) {
            const now = (field === 'code' ? this.code : this.answer).length;
            const delta = now - this.lens[field];
            if (delta > 60) { this.log('large_burst', { chars: delta }); this.stats.max_burst = Math.max(this.stats.max_burst, delta); }
            this.lens[field] = now;
        },
        codeKey(e) {
            this.stats.keystrokes++;
            if (e.key === 'Tab') {
                e.preventDefault();
                const t = e.target, s = t.selectionStart, end = t.selectionEnd;
                this.code = this.code.slice(0, s) + '  ' + this.code.slice(end);
                this.lens.code = this.code.length;
                this.$nextTick(() => { t.selectionStart = t.selectionEnd = s + 2; });
            }
        },

        // ------------------------------------------------ starting
        async start() {
            if (!this.consent) return;
            this.busy = true; this.error = '';
            await this.enterFullscreen();
            const r = await this.post(cfg.urls.begin, { consent: 1 });
            this.busy = false;
            if (!r.ok) { this.error = r.data.message || (r.status === 0 ? 'No connection. Check your internet and press again.' : 'The interview could not start. Please reload the page.'); if (this.isFullscreen()) (document.exitFullscreen || document.webkitExitFullscreen).call(document); return; }
            this.phase = 'interview';
            this.apply(r.data);
            this.askFullscreen();
        },
        async resume() {
            this.busy = true; this.error = '';
            await this.enterFullscreen();
            const r = await fetch(cfg.urls.state, { headers: { Accept: 'application/json' } }).catch(() => ({ ok: false, json: async () => ({ message: 'No connection. Check your internet and press again.' }) }));
            const d = await r.json().catch(() => ({}));
            this.busy = false;
            if (!r.ok) { this.error = d.message || 'The interview could not be loaded.'; return; }
            this.log('resumed');
            this.phase = 'interview';
            this.apply(d);
            this.askFullscreen();
        },
        // Full screen was refused or failed: ask again (nothing is logged until they leave it).
        askFullscreen() { if (this.phase === 'interview' && this.fsSupported && !this.isFullscreen()) this.overlay = true; },
        apply(s) {
            this.messages = s.messages || [];
            // Over is over: another question after the last second does not start the clock again.
            if (!(this.totalLeft < 0 && s.interview_remaining_seconds === 0)) this.totalLeft = s.interview_remaining_seconds;
            if (s.done || !s.prompt) { this.scoring(); return; }
            const changed = !this.prompt || this.prompt.turn !== s.prompt.turn;
            this.prompt = s.prompt; this.turn = s.turn;
            if (changed) {
                this.dropRec(); this.kept = [];
                this.answer = ''; this.source = 'none'; this.voiceSeconds = 0; this.browserParts = 0;
                this.code = s.prompt.answer_mode !== 'voice' ? (s.prompt.starter || '') : '';
                this.lens = { answer: 0, code: this.code.length };
                this.stats = { keystrokes: 0, max_burst: 0, heard_chars: 0 };
                this.run = { busy: false, output: '', error: '', table: null, status: '' };
                this.serverOff = !cfg.transcription; this.retried = false; this.autoSent = 0; this.askAgain = 0;
                this.qLeft = s.prompt.remaining_seconds; this.notice = ''; this.error = '';
            }
            this.scroll();
        },

        // ------------------------------------------------ recording
        async ensureStream() {
            const track = this.stream && this.stream.getAudioTracks()[0];
            if (track && track.readyState === 'live' && !track.muted) return this.stream;
            this.closeStream(); // a call or another app took the microphone: ask for it again
            this.stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
            return this.stream;
        },
        closeStream() { try { if (this.stream) this.stream.getTracks().forEach(t => t.stop()); } catch (e) {} this.stream = null; },
        mime() {
            const types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'];
            return window.MediaRecorder && MediaRecorder.isTypeSupported ? (types.find(t => MediaRecorder.isTypeSupported(t)) || '') : '';
        },
        meter(stream) {
            try {
                this.audioCtx = this.audioCtx || new (window.AudioContext || window.webkitAudioContext)();
                const src = this.audioCtx.createMediaStreamSource(stream), an = this.audioCtx.createAnalyser();
                an.fftSize = 512; src.connect(an);
                const data = new Uint8Array(an.fftSize);
                const loop = () => {
                    an.getByteTimeDomainData(data);
                    let sum = 0; for (const v of data) { const x = (v - 128) / 128; sum += x * x; }
                    this.rec.level = Math.min(100, Math.round(Math.sqrt(sum / data.length) * 300));
                    if (this.rec.on || this.mic.state === 'recording') this.raf = requestAnimationFrame(loop); else this.rec.level = 0;
                };
                loop();
            } catch (e) {}
        },
        // Listening by the browser alone: on a phone, while the server cannot write it down.
        listens() { return phone && this.serverOff && !!SR && !this.noSR; },
        async record(maxSeconds) {
            const clip = this.clip, stream = await this.ensureStream();
            if (!window.MediaRecorder) throw new Error('This browser cannot record audio.');
            if (clip !== this.clip) throw new Error('called off');
            const type = this.mime(), chunks = [], said = { text: '' };
            const recorder = new MediaRecorder(stream, Object.assign({ audioBitsPerSecond: 48000 }, type ? { mimeType: type } : {}));
            recorder.ondataavailable = e => { if (e.data && e.data.size) chunks.push(e.data); };
            let sr = null;
            if (SR && !phone) { try { sr = this.listener(said); sr.start(); } catch (e) { sr = null; } }
            const began = this.recStart = Date.now();
            this.hush = null; this.recorder = recorder; this.sr = sr;
            recorder.start(1000);
            this.meter(stream);
            return new Promise(resolve => {
                const timer = setTimeout(() => { if (recorder.state !== 'inactive') recorder.stop(); }, maxSeconds * 1000);
                recorder.onstop = () => { // also by itself, when a call takes the microphone
                    clearTimeout(timer);
                    try { if (sr) sr.stop(); } catch (e) {}
                    const t = recorder.mimeType || type || 'audio/webm';
                    const done = { id: began, blob: new Blob(chunks, { type: t.split(';')[0] }), seconds: (Date.now() - began) / 1000, ext: t.includes('mp4') ? 'mp4' : (t.includes('ogg') ? 'ogg' : 'webm'), heard: () => said.text.trim() };
                    if (!sr || cfg.transcription) { resolve(done); return; }
                    // Only the browser writes it down: its last words come a moment after the stop.
                    sr.onend = () => resolve(done);
                    setTimeout(() => resolve(done), 1500);
                };
            });
        },
        listener(said) {
            const r = new SR(); r.lang = 'en-US'; r.continuous = true; r.interimResults = false;
            r.onresult = e => { for (let i = e.resultIndex; i < e.results.length; i++) if (e.results[i].isFinal) said.text += e.results[i][0].transcript + ' '; };
            r.onerror = () => {};
            return r;
        },
        // The browser listens by itself, without a recording. Phones stop after a pause: it goes on until the fellow presses again.
        async listen(maxSeconds) {
            this.closeStream(); this.recorder = null;
            const said = { text: '' }, began = this.recStart = Date.now();
            return new Promise((resolve, reject) => {
                let sr = null, asked = false, over = false, quiet = 0, timer = null, last = null;
                const hush = () => {
                    if (asked) return;
                    asked = true;
                    last = setTimeout(() => { try { sr.abort(); } catch (e) {} end(); }, 3000); // when the phone never says that it stopped
                    try { sr.stop(); } catch (e) { end(); }
                };
                const end = error => {
                    if (over) return;
                    over = true; clearTimeout(timer); clearTimeout(last);
                    if (this.hush === hush) this.hush = null;
                    if (error) reject(error); else resolve({ id: began, blob: null, seconds: (Date.now() - began) / 1000, ext: '', heard: () => said.text.trim() });
                };
                const go = () => {
                    const before = said.text.length;
                    let failed = false;
                    sr = this.listener(said);
                    sr.onerror = e => {
                        if (e.error === 'no-speech') return;
                        failed = true;
                        if (['not-allowed', 'audio-capture', 'service-not-allowed'].includes(e.error) && !said.text.trim()) end(new Error(e.error));
                    };
                    sr.onend = () => {
                        if (over) return;
                        quiet = said.text.length > before ? 0 : quiet + 1;
                        if (!asked && !failed && quiet < 3) { try { go(); return; } catch (e) {} }
                        if (!asked && said.text.trim()) this.notice = 'Your phone stopped listening. Press the microphone to say more.';
                        end();
                    };
                    sr.start();
                };
                this.hush = hush;
                timer = setTimeout(hush, maxSeconds * 1000);
                try { go(); } catch (e) { end(e); }
            });
        },
        stopRecorder() {
            if (this.hush) { this.hush(); return; }
            try { if (this.sr) this.sr.stop(); } catch (e) {}
            if (this.recorder && this.recorder.state !== 'inactive') this.recorder.stop();
        },
        // "My microphone isn't working" in the middle of it, or a new question: typing is free at once. What was being written down is kept.
        dropRec() {
            this.clip++;
            if (this.writing) this.keep(this.writing);
            this.stopRecorder();
            this.writing = null; this.rec.on = false; this.rec.busy = false;
        },
        keep(rec, part = '') { if (rec.blob && !this.kept.some(k => k.rec.id === rec.id)) this.kept.push({ rec, part }); },
        async transcribe(rec, turn) {
            if (!rec.blob || !cfg.transcription) return { fallback: true };
            if (rec.blob.size < 600) { this.closeStream(); return { error: 'Nothing was recorded. Record it once more: if that happens again, tick "My microphone isn\'t working" and type.' }; }
            const fd = new FormData();
            fd.append('audio', rec.blob, 'answer.' + rec.ext);
            fd.append('turn', turn);
            fd.append('duration_seconds', Math.round(rec.seconds * 10) / 10);
            // A slow connection gets its time (30 KB a second), a dead one does not hold the fellow for ever.
            const stop = new AbortController(), timer = setTimeout(() => stop.abort(), 60000 + rec.blob.size / 30);
            try {
                const r = await fetch(cfg.urls.transcribe, { signal: stop.signal, method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: fd });
                const d = await r.json().catch(() => ({}));
                if (r.ok) return d;
                if (r.status >= 500 || r.status === 429 || d.fallback) return { fallback: true };
                return { error: d.message || 'The recording could not be transcribed.' };
            } catch (e) { return { fallback: true, offline: !stop.signal.aborted }; } finally { clearTimeout(timer); }
        },
        async micTest() {
            this.mic = { state: 'recording', text: '', error: '', count: 3 };
            const countdown = setInterval(() => { if (this.mic.count > 1) this.mic.count--; }, 1000);
            try {
                const rec = await (this.listens() ? this.listen(3) : this.record(3));
                clearInterval(countdown);
                this.mic.state = 'transcribing';
                const r = await this.transcribe(rec, 0);
                const text = r.text || (r.fallback ? rec.heard() : '');
                this.mic.state = 'done';
                if (text) this.mic.text = text;
                else this.mic.error = r.error || (r.fallback && rec.blob ? 'We could not write down your words just now. Test it once more. You can also start: when it does not work there, you type your answers.' : null) || 'We could not hear any words. Check that the right microphone is selected and speak a little louder, or use "My microphone isn\'t working" during the interview.';
            } catch (e) {
                clearInterval(countdown);
                this.closeStream();
                this.mic.state = 'idle';
                this.mic.error = 'The microphone is blocked or missing. Allow microphone access for this site in your browser settings, then try again.';
            }
        },
        async startRec() {
            if (this.rec.on || this.rec.busy) return;
            this.error = ''; this.notice = '';
            const clip = ++this.clip, turn = this.turn, listening = this.listens();
            this.rec.on = true; this.rec.seconds = 0; this.recStart = Date.now();
            let rec = null;
            try { rec = await (listening ? this.listen(300) : this.record(300)); } catch (e) {}
            if (clip !== this.clip) return;
            this.rec.on = false;
            if (listening && (!rec || !rec.heard())) {
                // It has one chance. After that the recording is used again, which the server may write down by now.
                this.noSR = !!cfg.transcription;
                this.error = cfg.transcription ? 'Your phone could not write this down by itself. Press the microphone and say it again, or tick "My microphone isn\'t working" and type your answer.'
                    : (rec ? 'We could not hear an answer. Please try again, closer to the microphone.' : 'The microphone is blocked, or this phone cannot write down what you say. Allow it in your browser settings, or tick "My microphone isn\'t working" and type.');
                return;
            }
            if (!rec) { this.error = 'The microphone is blocked or missing. Allow it in your browser settings, or tick "My microphone isn\'t working".'; return; }
            await this.write(rec, turn, clip);
        },
        // The recording becomes text. When the server does not answer, it is tried twice, and the recording is kept.
        async write(rec, turn, clip) {
            this.rec.busy = true; this.error = ''; this.writing = rec;
            let r = await this.transcribe(rec, turn);
            if (r.fallback && rec.blob && cfg.transcription && clip === this.clip) {
                await new Promise(done => setTimeout(done, 1500));
                if (clip === this.clip) r = await this.transcribe(rec, turn);
            }
            if (clip !== this.clip || turn !== this.turn) return false;
            this.rec.busy = false; this.writing = null;
            const text = (r.text || '').trim(), heard = rec.heard(), before = this.kept.find(k => k.rec.id === rec.id), part = before ? before.part : '';
            if (!r.fallback) this.kept = this.kept.filter(k => k.rec.id !== rec.id);
            if (r.offline) this.retried = false;
            if (text) {
                this.serverOff = false;
                this.say(text, part, part ? 0 : rec.seconds);
                return true;
            }
            const waits = r.fallback && rec.blob && cfg.transcription;
            if (waits) { this.serverOff = true; this.keep(rec, heard); }
            if (heard && !before) {
                this.browserParts++;
                this.say(heard, '', rec.seconds);
                if (waits) this.notice = 'This is what your browser heard. If something is missing, press "Try my recording again".';
                return true;
            }
            this.error = waits ? 'Your recording is safe, but we could not write it down just now. Try it again below, or tick "My microphone isn\'t working" and type your answer.'
                : (r.error || (r.fallback && !SR ? 'This browser cannot write down what you say. Tick "My microphone isn\'t working" and type your answer.' : 'We could not hear an answer. Please record again, closer to the microphone.'));
            return false;
        },
        // Put the words into the answer. "part" is what the browser had heard of the same recording: the full text takes its place.
        say(text, part, seconds) {
            if (part) {
                this.browserParts--;
                this.stats.heard_chars -= part.length;
            }
            if (part && this.answer.includes(part)) this.answer = this.answer.replace(part, () => text);
            else {
                this.answer = (this.answer ? this.answer.trimEnd() + ' ' : '') + text;
                if (part) this.notice = 'Your whole recording is written down below. Delete what is there twice.';
            }
            this.stats.heard_chars += text.length;
            this.voiceSeconds += seconds;
            this.source = this.browserParts > 0 ? 'browser' : (cfg.transcription ? 'groq' : 'browser');
            this.lens.answer = this.answer.length;
        },
        stopRec() { this.stopRecorder(); },
        async again() {
            if (this.rec.on || this.rec.busy) return;
            const clip = ++this.clip, turn = this.turn;
            this.notice = '';
            for (const k of [...this.kept]) {
                if (await this.write(k.rec, turn, clip)) continue;
                // A silent one is gone now and does not hold up the next. A new question or a server that is still away does.
                if (clip !== this.clip || this.kept.some(x => x.rec.id === k.rec.id)) break;
            }
        },

        // ------------------------------------------------ running code
        runnable() { return this.prompt && ((this.prompt.answer_mode === 'sql' && Object.keys(cfg.sandbox.sqlTables || {}).length) || ['javascript', 'python'].includes(this.prompt.language)); },
        async runCode() {
            if (!window.PracticeLab) { this.run.error = 'The code runner could not load.'; return; }
            this.run = { busy: true, output: '', error: '', table: null, status: '' };
            const run = this.run; // a run that ends after the next question came belongs to the old one
            const status = s => { run.status = s; };
            try {
                if (this.prompt.answer_mode === 'sql') {
                    const r = await window.PracticeLab.runSql(this.code, { tables: cfg.sandbox.sqlTables, ordered: true, onStatus: status });
                    const rows = (r.rows || []).slice(0, 30);
                    run.table = { columns: r.columns || [], rows, more: (r.rows || []).length > 30 ? (r.rows.length + ' rows, first 30 shown') : '' };
                    run.output = (r.rows || []).length ? '' : 'The query ran and returned no rows.';
                } else if (this.prompt.language === 'javascript') {
                    const r = await window.PracticeLab.runJs(this.code, { setup: '', canonUrl: cfg.sandbox.jsCanonUrl });
                    run.output = [r.output, r.preview && r.preview !== 'null' ? 'answer = ' + r.preview : ''].filter(Boolean).join('\n') || '(no output: use console.log)';
                    if (r.error && !/variable named answer/.test(r.error)) run.error = r.error;
                } else if (this.prompt.language === 'python') {
                    const r = await window.PracticeLab.runPython(this.code + '\nanswer = None', { setup: '', needsPandas: true, files: cfg.sandbox.pythonFiles, canonUrl: cfg.sandbox.canonUrl, onStatus: status });
                    run.output = r.output || '(no output: use print)';
                    if (r.error) run.error = r.error;
                }
            } catch (e) { run.error = String(e && e.message ? e.message : e); }
            run.busy = false; run.status = '';
        },
        runSummary() {
            const parts = [];
            if (this.run.table) parts.push(this.run.table.columns.join(' | ') + '\n' + this.run.table.rows.slice(0, 10).map(r => r.join(' | ')).join('\n'));
            if (this.run.output) parts.push(this.run.output);
            if (this.run.error) parts.push('Error: ' + this.run.error);
            return parts.join('\n').slice(0, 3900) || null;
        },

        // ------------------------------------------------ sending
        canSend() {
            if (!this.prompt || this.busy || this.rec.on || this.rec.busy) return false;
            return this.hasAnswer();
        },
        // The code that was there from the start is not an answer.
        hasAnswer() {
            if (!this.prompt) return false;
            return this.answer.trim() !== '' || (this.prompt.answer_mode !== 'voice' && this.code.trim() !== '' && this.code.trim() !== (this.prompt.starter || '').trim());
        },
        async send(skip) {
            if (this.busy) return;
            this.busy = true; this.error = ''; this.notice = '';
            const events = this.takeEvents();
            const body = {
                turn: this.turn, skip: !!skip, answer: this.answer, code: this.prompt.answer_mode !== 'voice' ? this.code : null,
                explanation_mode: this.micOff || this.source === 'none' ? 'typed' : 'voice',
                transcription_source: this.micOff ? 'none' : this.source, voice_seconds: Math.min(900, Math.round(this.voiceSeconds * 10) / 10),
                run_output: this.prompt.answer_mode !== 'voice' ? this.runSummary() : null, mic_off: this.micOff, stats: this.stats, events,
            };
            const r = await this.post(cfg.urls.answer, body);
            this.busy = false;
            if (r.ok) { this.apply(r.data); return; }
            this.events = events.concat(this.events);
            if (r.status === 0) this.autoSent = 0; // it never reached the server: it goes again when the connection is back
            if (r.data.reason === 'wrong_turn') { this.resync(); return; }
            if (r.data.reason === 'finished') { this.scoring(); return; }
            if (this.isOver(r)) return;
            this.error = r.data.message || (r.status === 0 ? 'No connection. Your answer is still here: press Send again.' : 'Your answer could not be sent. Press Send again.');
        },
        // Closed on the server (a long pause, or ended somewhere else): say so and go to the results page.
        isOver(r) {
            if (r.status !== 410 && r.data.reason !== 'expired' && r.data.reason !== 'closed') return false;
            this.ending = true; this.error = (r.data.message || 'This interview is closed.') + ' You go to its page now.';
            setTimeout(() => location.href = cfg.urls.results, 4000);
            return true;
        },
        async resync() {
            const r = await fetch(cfg.urls.state, { headers: { Accept: 'application/json' } }).catch(() => null);
            const state = r && r.ok ? await r.json().catch(() => null) : null;
            if (state) this.apply(state); else this.error = 'The next question could not be loaded. Press Send again.';
        },
        async finish(reason) {
            if (this.ending) return;
            this.ending = true;
            this.error = '';
            const events = this.takeEvents();
            const r = await this.post(cfg.urls.finish, { reason, events });
            if (this.isOver(r)) return;
            if (!r.ok && r.data.reason !== 'finished') { this.ending = false; this.events = events.concat(this.events); this.error = r.status === 0 ? 'No connection. What you have sent is saved: press End again in a moment.' : (r.data.message || 'The interview could not be ended. Try again.'); return; }
            this.scoring();
        },
        scoring() {
            this.ending = true; this.phase = 'scoring'; this.overlay = false; this.sure = null; this.prompt = null; scrollTo(0, 0);
            this.dropRec(); this.closeStream();
            try { if (this.isFullscreen()) (document.exitFullscreen || document.webkitExitFullscreen).call(document); } catch (e) {}
            let tries = 0;
            const poll = async () => {
                tries++;
                try {
                    const r = await fetch(cfg.urls.scoreStatus, { headers: { Accept: 'application/json' } });
                    const d = await r.json();
                    if (d.ready || tries > 100) { location.href = d.url || cfg.urls.results; return; }
                } catch (e) {}
                setTimeout(poll, 3000);
            };
            poll();
        },
    };
}
</script>
@endpush
