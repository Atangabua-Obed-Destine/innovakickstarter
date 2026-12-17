@extends('layouts.app')
@section('title', $moment['title'])
@section('content')
@include('fellow.language._styles')
@php
    $labels = $content['rating_labels'] ?? [];
    [$minS, $maxS] = $moment['seconds'] ?? [45, 120];
    $pastJson = $past->map(fn ($s) => \App\Http\Controllers\Fellow\LanguageController::speechJson($s, $track))->values();
@endphp
<div class="max-w-3xl mx-auto space-y-5" x-data="speakMoment({
        transcribeUrl: @js(route('language.transcribe', $moment['chapter'])),
        rateUrl: @js(route('language.rate', $moment['chapter'])),
        csrf: @js(csrf_token()), canTranscribe: @js($canTranscribe), maxSeconds: {{ min(300, $maxS + 60) }},
        labels: @js($labels), past: @js($pastJson) })">
    <div>
        <a href="{{ route('language.index') }}" class="text-primary-400 text-sm">← Speak like a pro</a>
        <p class="sp-label mt-2">Chapter {{ $label }} · workplace moment</p>
        <h1 class="text-2xl font-bold text-white">🎙️ {{ $moment['title'] }}</h1>
    </div>

    <div class="sp-card sp-card-accent space-y-3">
        <p class="text-dark-200">{{ $moment['situation'] }}</p>
        <p><span class="sp-label">Who is listening</span><br><span class="text-white">{{ $moment['audience'] }}</span></p>
        <p><span class="sp-label">Your task</span><br><span class="text-white">{{ $moment['task'] }}</span></p>
        <div>
            <p class="sp-label">A structure that works</p>
            <ol class="sp-steps mt-2">@foreach($moment['structure'] ?? [] as $step)<li>{{ $step }}</li>@endforeach</ol>
        </div>
        <p class="sp-muted">⏱️ Aim for {{ $minS }} to {{ $maxS }} seconds. Speak as you would at work: no script, a short pause is fine.</p>
    </div>

    <div class="grid gap-5" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));">
        <div class="sp-card">
            <p class="text-white font-semibold">Words to use well</p>
            <p class="sp-muted mt-1">Use the ones that fit. Words you use correctly count toward owning them.</p>
            <div class="flex flex-wrap gap-2 mt-3" x-data="{ open: null }">
                @foreach($terms as $t)
                    <button type="button" class="sp-chip" @click="open = open === '{{ $t['key'] }}' ? null : '{{ $t['key'] }}'">{{ $t['term'] }}</button>
                @endforeach
                @foreach($terms as $t)
                    <div x-show="open === '{{ $t['key'] }}'" x-cloak class="sp-word w-full">
                        <p><b class="text-white">{{ $t['term'] }}</b>: <span class="text-dark-200">{{ $t['definition'] }}</span></p>
                        @if($t['pro_says'])<p class="sp-quote sp-quote-strong mt-2">“{{ $t['pro_says'] }}”</p>@endif
                    </div>
                @endforeach
            </div>
        </div>
        <div class="sp-card">
            <p class="text-white font-semibold">Tips</p>
            <ul class="sp-list mt-2">@foreach($moment['tips'] ?? [] as $tip)<li>{{ $tip }}</li>@endforeach</ul>
            <details class="mt-3">
                <summary class="text-primary-300 text-sm" style="cursor: pointer;">See a beginner and a professional version</summary>
                <p class="sp-muted mt-2">Try it yourself first if you can: you learn more from comparing afterwards.</p>
                <p class="sp-label mt-2" style="color: #fca5a5;">✗ Beginner</p><p class="sp-quote sp-quote-weak mt-1">“{{ $moment['weak'] }}”</p>
                <p class="sp-label mt-3" style="color: #6ee7b7;">✓ Professional</p><p class="sp-quote sp-quote-strong mt-1">“{{ $moment['strong'] }}”</p>
                <p class="sp-muted mt-2">{{ $content['example_note'] ?? '' }}</p>
            </details>
        </div>
    </div>

    {{-- Recorder --}}
    <div class="sp-card sp-card-accent text-center space-y-3">
        <template x-if="mode === 'voice'">
            <div class="space-y-2">
                <button type="button" class="sp-mic" :class="recording && 'is-on'" @click="recording ? stop() : (result = null, start())" :disabled="busy" :aria-label="recording ? 'Stop recording' : 'Start recording'">
                    <span x-text="recording ? '■' : '🎙️'"></span>
                </button>
                <p class="text-white font-semibold" x-text="recording ? ('Recording… ' + fmt(elapsed) + ' (tap to stop)') : (busy ? status : 'Tap the microphone and speak')"></p>
                <div class="sp-level" x-show="recording"><span :style="'width:' + level + '%'"></span></div>
                <p class="sp-muted">Your recording is turned into text and then deleted. Only the text is kept.</p>
                <button type="button" class="text-dark-400 text-xs" style="text-decoration: underline;" @click="mode = 'typed'; micNote = 'You chose to type. Speaking is better practice: try the microphone next time.'">My microphone doesn't work: let me type</button>
            </div>
        </template>
        <p class="text-amber-300 text-sm" x-show="micNote" x-text="micNote"></p>

        <div x-show="transcript !== '' || mode === 'typed'" x-cloak class="text-left space-y-2">
            <p class="sp-label" x-text="mode === 'typed' ? 'Type what you would say' : 'What you said (fix only words the transcription got wrong)'"></p>
            <textarea x-model="transcript" rows="6" maxlength="6000" class="sp-text" :placeholder="mode === 'typed' ? 'Write it the way you would say it out loud…' : ''"></textarea>
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="btn btn-primary" @click="rate()" :disabled="busy || transcript.trim().length < 40" x-text="busy ? status : 'Get my rating'"></button>
                <span class="sp-muted" x-show="seconds" x-text="'Length: ' + fmt(seconds)"></span>
                <span class="sp-muted" x-show="transcript.trim().length < 40 && transcript !== ''">Say a little more: a few full sentences.</span>
            </div>
        </div>
        <p class="text-red-400 text-sm" x-show="error" x-text="error"></p>
    </div>

    {{-- Result --}}
    <template x-if="result">
        <div class="sp-card space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-white font-semibold text-lg" x-text="'Your rating: ' + labels[String(Math.max(1, Math.round(result.overall)))] + ' (' + result.overall.toFixed(1) + ' / 4)'"></p>
                <span class="sp-pill" :class="delta() > 0 ? 'sp-pill-ok' : ''" x-show="previous()" x-text="delta() > 0 ? '▲ +' + delta().toFixed(1) + ' since last time' : (delta() < 0 ? '▼ ' + delta().toFixed(1) + ' since last time' : 'Same as last time')"></span>
            </div>
            <p class="text-dark-200" x-text="result.feedback.summary"></p>
            <div class="sp-dims">
                <template x-for="s in result.scores" :key="s.label">
                    <div class="sp-dim"><span x-text="s.label"></span>
                        <div class="sp-dots"><template x-for="n in 4"><span :class="n <= s.score && 'on'"></span></template></div>
                        <span class="text-dark-300 text-xs" x-text="labels[String(s.score)]"></span></div>
                </template>
            </div>
            <template x-if="result.feedback.strengths && result.feedback.strengths.length">
                <div><p class="sp-label" style="color: #6ee7b7;">What worked</p><ul class="sp-list mt-1"><template x-for="s in result.feedback.strengths"><li x-text="s"></li></template></ul></div>
            </template>
            <template x-if="result.feedback.fixes && result.feedback.fixes.length">
                <div><p class="sp-label" style="color: #fcd34d;">Fix next time</p><ul class="sp-list mt-1"><template x-for="f in result.feedback.fixes"><li><b class="text-white" x-show="f.part" x-text="f.part + ': '"></b><span x-text="f.advice"></span></li></template></ul></div>
            </template>
            <template x-if="result.feedback.better_line">
                <div class="space-y-1"><p class="sp-label">Say it better</p>
                    <p class="sp-quote sp-quote-weak" x-show="result.feedback.better_line.you_said" x-text="'You said: “' + result.feedback.better_line.you_said + '”'"></p>
                    <p class="sp-quote sp-quote-strong" x-text="'Stronger: “' + result.feedback.better_line.stronger + '”'"></p></div>
            </template>
            <div class="flex flex-wrap gap-2" x-show="result.terms_used.length">
                <span class="sp-label" style="align-self: center;">Words you used well:</span>
                <template x-for="t in result.terms_used"><span class="sp-chip owned" x-text="'✓ ' + t"></span></template>
            </div>
            <template x-if="result.feedback.misused && result.feedback.misused.length">
                <div><p class="sp-label" style="color: #fca5a5;">Words to check</p><ul class="sp-list mt-1"><template x-for="m in result.feedback.misused"><li><b class="text-white" x-text="m.term + ': '"></b><span x-text="m.why"></span></li></template></ul></div>
            </template>
            <p class="sp-muted" x-show="result.mode === 'voice' && result.wpm" x-text="'Pace: ' + result.wpm + ' words a minute (comfortable is about 120 to 160) · filler words: ' + result.fillers"></p>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary" @click="again()">Try it again</button>
                <a href="{{ route('language.index') }}" class="btn btn-secondary">See my growth</a>
            </div>
        </div>
    </template>

    <template x-if="past.length">
        <div class="sp-card">
            <p class="text-white font-semibold">Your attempts at this moment</p>
            <template x-for="p in past" :key="p.id">
                <details class="mt-2">
                    <summary class="sp-muted" style="cursor: pointer;" x-text="p.at + ' · ' + labels[String(Math.max(1, Math.round(p.overall)))] + ' (' + p.overall.toFixed(1) + ')' + (p.mode === 'typed' ? ' · typed' : '')"></summary>
                    <p class="sp-quote mt-2" x-text="p.transcript"></p>
                </details>
            </template>
        </div>
    </template>
</div>

@include('fellow.language._recorder')
<script>
function speakMoment(cfg) {
    return {
        ...speakRecorder(cfg), result: null,
        previous() { return this.past.find(p => !this.result || p.id !== this.result.id); },
        delta() { const p = this.previous(); return p && this.result ? this.result.overall - p.overall : 0; },
        async rate() {
            this.busy = true; this.status = 'Your coach is listening…'; this.error = '';
            try {
                const r = await fetch(this.rateUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    body: JSON.stringify({ transcript: this.transcript, mode: this.mode, duration_seconds: this.mode === 'voice' ? this.seconds : null }) });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || 'Try again in a minute.');
                this.result = d.speech;
                this.past.unshift(d.speech);
                this.$nextTick(() => window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' }));
            } catch (e) { this.error = e.message || 'No connection. Try again.'; }
            this.busy = false;
        },
        again() { this.result = null; this.transcript = ''; this.seconds = null; if (this.mode === 'typed' && !this.micNote.startsWith('We could')) this.mode = 'voice'; window.scrollTo({ top: 0, behavior: 'smooth' }); },
    };
}
</script>
@endsection
