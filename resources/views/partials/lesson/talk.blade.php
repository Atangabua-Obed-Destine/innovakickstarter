{{--
    "Talk it through": somebody from the track's team asks about this lesson, the fellow answers out loud.
    @param \App\Models\TrackCurriculumActivity $activity
    @param array $talk   from LessonTalkService::talk()
    @param array $focus  from LessonTalkService::focus()
    @param \Illuminate\Support\Collection $talks  earlier answers, newest first
--}}
@include('fellow.language._styles')
@include('fellow.language._recorder')
@php
    $service = app(\App\Services\Language\LessonTalkService::class);
    $who = $talk['from'];
    $short = preg_match('/^(Mr|Mrs|Ms|Dr)\.?\s+(\S+)/', $who['name'], $m) ? $m[1] . '. ' . $m[2] : explode(' ', $who['name'])[0];
    // The last conversation (first answer and its follow-up), shown again when the fellow comes back.
    $lastFirst = $talks->firstWhere('parent_id', null);
    $thread = $lastFirst ? $talks->filter(fn ($s) => $s->id === $lastFirst->id || $s->parent_id === $lastFirst->id)->sortBy('id')->map(fn ($s) => $service->json($s, $activity->track))->values() : collect();
    $me = mb_strtoupper(mb_substr(auth()->user()->name, 0, 1));
    [$minS, $maxS] = \App\Services\Language\LessonTalkService::SECONDS;
    $levels = collect(range(1, 5))->mapWithKeys(fn ($n) => [$n => \App\Services\UnderstandingService::understood($n)]);
    $canTranscribe = app(\App\Services\Interview\WhisperTranscriber::class)->available();
@endphp
@once
<style>
    .tk-line { display: flex; gap: 12px; align-items: flex-start; margin-top: 14px; }
    .tk-line.me { flex-direction: row-reverse; }
    .tk-face { flex: none; width: 42px; height: 42px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: .85rem; color: #fff; background: color-mix(in srgb, var(--color-primary-600) 85%, #0f141d); }
    .tk-line.me .tk-face { background: #334155; }
    .tk-says { max-width: min(34rem, 82%); padding: 12px 16px; border-radius: 4px 16px 16px 16px; background: #182030; color: #e8edf5; line-height: 1.55; white-space: pre-line; overflow-wrap: anywhere; }
    .tk-line:not(.me) > div > .tk-says { max-width: 34rem; }
    .tk-line.me .tk-says { border-radius: 16px 4px 16px 16px; background: color-mix(in srgb, var(--color-primary-600) 22%, #0f141d); }
    .tk-name { color: #94a3b8; font-size: .8rem; margin-bottom: 4px; }
    .tk-focus { border-radius: 12px; padding: 12px 14px; background: rgba(245, 158, 11, .08); color: #fde9c0; font-size: .9rem; }
    .tk-know { display: flex; gap: 5px; } .tk-know span { width: 34px; height: 9px; border-radius: 4px; background: rgba(148, 163, 184, .2); } .tk-know span.on { background: #34d399; } .tk-know.low span.on { background: #f59e0b; }
    @media (max-width: 480px) { .tk-says { max-width: 100%; } .tk-face { width: 34px; height: 34px; font-size: .75rem; } .tk-line { gap: 8px; } }
</style>
@endonce
<div class="card p-6" id="talk" x-data="lessonTalk({
        url: @js(route('curriculum.activity.talk', $activity)), transcribeUrl: @js(route('curriculum.activity.talk.transcribe', $activity)),
        csrf: @js(csrf_token()), canTranscribe: @js($canTranscribe), maxSeconds: 120,
        thread: @js($thread), words: @js($levels), who: @js($short) })">
    <h3 class="text-white font-semibold text-lg">🎙️ Talk it through with {{ $who['name'] }}</h3>
    <p class="text-dark-400 text-sm mt-1">Answer out loud, like at work. It doesn't change your grade. It shows you what you really understood.</p>

    <div class="tk-line">
        <div class="tk-face" aria-hidden="true">{{ $who['initials'] }}</div>
        <div><p class="tk-name">{{ $who['name'] }}{{ $who['title'] ? ', ' . $who['title'] : '' }}</p><div class="tk-says">{{ $talk['says'] }}</div></div>
    </div>

    <template x-for="t in thread" :key="t.id">
        <div>
            <div class="tk-line me"><div class="tk-face" aria-hidden="true">{{ $me }}</div><div class="tk-says" x-text="t.transcript"></div></div>
            <div class="tk-line"><div class="tk-face" aria-hidden="true">{{ $who['initials'] }}</div><div class="tk-says" x-text="t.feedback.reply"></div></div>
        </div>
    </template>

    {{-- What you got from it --}}
    <template x-if="last && !recording && !busy && transcript === ''">
        <div class="mt-5 space-y-4" style="border-top: 1px solid rgba(148,163,184,.14); padding-top: 18px;">
            <div class="flex flex-wrap items-center gap-3">
                <div class="tk-know" :class="last.understanding < 3 && 'low'" role="img" :aria-label="'Understanding ' + last.understanding + ' of 5'"><template x-for="n in 5"><span :class="n <= last.understanding && 'on'"></span></template></div>
                <p class="text-white font-semibold" x-text="words[last.understanding]"></p>
                <span class="text-green-400 text-sm" x-show="xp" x-text="'+' + xp + ' XP'"></span>
            </div>
            <p class="text-dark-200 text-sm" x-show="last.feedback.got_it"><b style="color: #6ee7b7;">You have this:</b> <span x-text="last.feedback.got_it"></span></p>
            <p class="text-dark-200 text-sm" x-show="last.feedback.still_unclear"><b style="color: #fcd34d;" x-text="last.understanding >= 4 ? 'To go further:' : 'Still unclear:'"></b> <span x-text="last.feedback.still_unclear"></span></p>
            <p class="text-dark-200 text-sm" x-show="last.focus"><b class="text-white" x-text="last.focus ? last.focus.label + ': ' : ''"></b> <span x-text="moved(last.focus)"></span></p>
            <p class="text-dark-200 text-sm" x-show="last.feedback.fixes && last.feedback.fixes.length"><b class="text-white">One tip:</b> <span x-text="last.feedback.fixes && last.feedback.fixes.length ? last.feedback.fixes[0].advice : ''"></span></p>
            <template x-if="last.feedback.better_line">
                <div class="space-y-1"><p class="sp-quote sp-quote-weak" x-show="last.feedback.better_line.you_said" x-text="'You said: “' + last.feedback.better_line.you_said + '”'"></p>
                    <p class="sp-quote sp-quote-strong" x-text="'Stronger: “' + last.feedback.better_line.stronger + '”'"></p></div>
            </template>
            <div class="flex flex-wrap gap-2" x-show="last.terms_used.length"><template x-for="w in last.terms_used"><span class="sp-chip owned" x-text="'✓ ' + w"></span></template></div>
            <ul class="sp-list" x-show="last.feedback.misused && last.feedback.misused.length"><template x-for="m in (last.feedback.misused || [])"><li><b class="text-white" x-text="m.term + ': '"></b><span x-text="m.why"></span></li></template></ul>
            <details><summary class="text-primary-300 text-sm" style="cursor: pointer;">How you said it, part by part</summary>
                <div class="sp-dims mt-3"><template x-for="s in last.scores" :key="s.key"><div class="sp-dim"><span x-text="s.label"></span><div class="sp-dots"><template x-for="n in 4"><span :class="n <= s.score && 'on'"></span></template></div><span class="text-dark-300 text-xs" x-text="s.score + ' / 4'"></span></div></template></div>
            </details>
            <div class="flex flex-wrap gap-2" x-show="!canReply">
                <button type="button" class="btn btn-secondary" @click="restart()">Talk about it again</button>
                <a href="{{ route('growth.index') }}" class="btn btn-secondary">See my growth</a>
            </div>
        </div>
    </template>

    {{-- Recorder: the first answer, or the answer to the follow-up question --}}
    <div class="mt-5 space-y-3" x-show="!last || canReply">
        <div class="tk-focus" x-show="!canReply">
            <p><b>{{ $focus['was'] === null ? 'Start with one habit' : 'Work on one thing' }}: {{ $focus['label'] }}.</b> {{ $focus['how'] }}@if($focus['was'] !== null) Your last talks: {{ rtrim(rtrim(number_format($focus['was'], 1), '0'), '.') }} of 4.@endif</p>
            <p class="mt-1"><b>For this answer:</b> {{ $talk['tip'] }}</p>
        </div>
        <p class="text-white font-semibold" x-show="canReply" x-text="'Answer ' + who + '’s question, or stop here.'"></p>

        <div x-show="mode === 'voice'" class="flex flex-wrap items-center gap-4">
            <button type="button" class="sp-mic" style="width: 64px; height: 64px; font-size: 1.5rem;" :class="recording && 'is-on'" @click="recording ? stop() : start()" :disabled="busy" :aria-label="recording ? 'Stop recording' : 'Start recording'"><span x-text="recording ? '■' : '🎙️'"></span></button>
            <div style="flex: 1; min-width: 200px;">
                <p class="text-white font-semibold" x-text="recording ? ('Recording ' + fmt(elapsed) + '. Tap to stop.') : (busy ? status : 'Tap the microphone and speak')"></p>
                <p class="sp-muted" x-show="!recording">{{ $minS }} to {{ $maxS }} seconds is enough. Only the text is kept, never your voice.</p>
                <div class="sp-level" style="margin: 8px 0 0;" x-show="recording"><span :style="'width:' + level + '%'"></span></div>
                <button type="button" class="text-dark-400 text-xs" style="text-decoration: underline;" x-show="!recording && !busy" @click="mode = 'typed'">I can't speak now: let me type</button>
            </div>
        </div>
        <p class="text-amber-300 text-sm" x-show="micNote" x-text="micNote"></p>
        <div x-show="transcript !== '' || mode === 'typed'" x-cloak class="space-y-2">
            <label class="sp-label" for="talk-text" x-text="mode === 'typed' ? 'Write it the way you would say it' : 'What you said. Fix only words we heard wrong.'"></label>
            <textarea id="talk-text" x-model="transcript" rows="4" maxlength="4000" class="sp-text"></textarea>
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="btn btn-primary" @click="send()" :disabled="busy || transcript.trim().length < 40" x-text="busy ? status : 'Send to ' + who"></button>
                <button type="button" class="text-dark-400 text-sm" x-show="mode === 'typed' && !busy" @click="mode = 'voice'; micNote = ''">Use the microphone</button>
                <span class="sp-muted" x-show="transcript !== '' && transcript.trim().length < 40">Two or three full sentences, please.</span>
            </div>
        </div>
        <p class="text-red-400 text-sm" x-show="error" x-text="error" role="alert"></p>
        <button type="button" class="btn btn-secondary" x-show="canReply && !recording && !busy" @click="stopped = true">Stop here</button>
    </div>
</div>
@once
<script>
function lessonTalk(cfg) {
    return Object.defineProperties({
        ...speakRecorder(cfg), stopped: false, xp: 0,
        moved(f) {
            if (!f) return '';
            if (f.before === null) return f.now + ' of 4 today. This is your starting point.';
            if (f.now > f.before) return 'from ' + f.before + ' to ' + f.now + ' of 4. You worked on it and it moved.';
            return f.now === f.before ? 'still ' + f.now + ' of 4. Use the tip below next time.' : f.now + ' of 4, and ' + f.before + ' last time. It happens. Use the tip below.';
        },
        restart() { this.thread = []; this.stopped = false; this.xp = 0; this.transcript = ''; this.error = ''; document.getElementById('talk').scrollIntoView({ behavior: 'smooth' }); },
        async send() {
            this.busy = true; this.status = this.who + ' is listening…'; this.error = '';
            try {
                const r = await fetch(this.url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify({ transcript: this.transcript, mode: this.mode, duration_seconds: this.mode === 'voice' ? this.seconds : null, reply_to: this.canReply ? this.thread[0].id : null }) });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || 'Try again in a minute.');
                this.thread.push(d.speech); this.xp += d.xp || 0; this.transcript = ''; this.seconds = null;
                this.$dispatch('understanding', d.understanding);
            } catch (e) { this.error = e instanceof TypeError ? 'No connection. Your words are still here: try again.' : e.message; }
            this.busy = false;
        },
    }, {
        last: { enumerable: true, configurable: true, get() { return this.thread.length ? this.thread[this.thread.length - 1] : null; } },
        // The first answer gets one follow-up question; the second closes the talk.
        canReply: { enumerable: true, configurable: true, get() { return this.thread.length === 1 && !this.stopped; } },
    });
}
</script>
@endonce
