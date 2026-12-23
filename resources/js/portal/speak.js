/* Everything about speaking and the words of the job: the recorder, the talk inside a lesson, a workplace moment,
   the words of the day, a chapter's key-word check and the word bank. */
import { join, stage, cards } from './ask.js';
import { heard, stepAt } from './logic.js';

/** The microphone, and turning what was said into text. cfg: transcribeUrl, canTranscribe, maxSeconds. */
const recorder = (token) => (cfg) => {
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    return {
        ...cfg, mode: 'voice', recording: false, busy: false, status: '', error: '', micNote: '', transcript: '', seconds: null,
        elapsed: 0, level: 0, mic: null, stream: null, chunks: [], sr: null, srText: '', tick: null,
        fmt(s) { s = Math.round(s || 0); return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`; },
        /** For the round button: how loud it is, and how much of the time is left. */
        get ring() { return { '--l': this.level / 100, '--q': this.recording ? Math.max(0, 1 - this.elapsed / this.maxSeconds) : 1 }; },
        mime() { const t = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4']; return window.MediaRecorder?.isTypeSupported ? (t.find((x) => MediaRecorder.isTypeSupported(x)) || '') : ''; },
        async start() {
            this.error = ''; this.micNote = ''; this.transcript = '';
            try {
                if (!navigator.mediaDevices || !window.MediaRecorder) throw new Error('unsupported');
                this.stream = this.stream || await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
            } catch {
                this.mode = 'typed';
                this.micNote = 'Your microphone is switched off for this site, or this browser has none. Type what you would say, or allow the microphone and load the page again.';
                return;
            }
            const type = this.mime();
            this.mic = new MediaRecorder(this.stream, type ? { mimeType: type } : undefined);
            this.chunks = []; this.srText = '';
            this.mic.ondataavailable = (e) => { if (e.data?.size) this.chunks.push(e.data); };
            this.mic.onstop = () => this.finish(type);
            if (SR) {
                try {
                    const r = new SR(); r.lang = 'en-US'; r.continuous = true; r.interimResults = false;
                    r.onresult = (e) => { for (let i = e.resultIndex; i < e.results.length; i++) if (e.results[i].isFinal) this.srText += `${e.results[i][0].transcript} `; };
                    r.onerror = () => {}; r.start(); this.sr = r;
                } catch { this.sr = null; }
            }
            this.started = Date.now(); this.elapsed = 0; this.recording = true;
            this.mic.start(1000);
            this.tick = setInterval(() => { this.elapsed = (Date.now() - this.started) / 1000; if (this.elapsed >= this.maxSeconds) this.stop(); }, 250);
            this.meter();
        },
        meter() {
            try {
                this.ctx = this.ctx || new (window.AudioContext || window.webkitAudioContext)();
                const an = this.ctx.createAnalyser(); an.fftSize = 512; this.ctx.createMediaStreamSource(this.stream).connect(an);
                const data = new Uint8Array(an.fftSize);
                const loop = () => {
                    an.getByteTimeDomainData(data);
                    let s = 0; for (const v of data) { const x = (v - 128) / 128; s += x * x; }
                    this.level = Math.min(100, Math.round(Math.sqrt(s / data.length) * 300));
                    if (this.recording) requestAnimationFrame(loop); else this.level = 0;
                };
                loop();
            } catch { /* only the moving ring is missing */ }
        },
        stop() {
            clearInterval(this.tick); this.recording = false;
            try { this.sr?.stop(); } catch { /* already stopped */ }
            if (this.mic && this.mic.state !== 'inactive') this.mic.stop();
        },
        async finish(type) {
            this.seconds = (Date.now() - this.started) / 1000;
            if (this.seconds < 5) { this.error = 'That was very short. Press the microphone and say a few full sentences.'; return; }
            const t = this.mic.mimeType || type || 'audio/webm', blob = new Blob(this.chunks, { type: t.split(';')[0] });
            this.busy = true; this.status = 'Writing down what you said…';
            let text = '';
            if (this.canTranscribe) {
                try {
                    const fd = new FormData();
                    fd.append('audio', blob, `answer.${t.includes('mp4') ? 'mp4' : t.includes('ogg') ? 'ogg' : 'webm'}`);
                    fd.append('duration_seconds', this.seconds.toFixed(1));
                    const r = await fetch(this.transcribeUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: fd }), d = await r.json().catch(() => ({}));
                    if (r.ok) { text = d.text || ''; if (d.duration_seconds) this.seconds = d.duration_seconds; } else if (!d.fallback) this.error = d.message || 'The recording could not be turned into text.';
                } catch { /* the browser's own words are used below */ }
            }
            text ||= this.srText.trim();
            this.busy = false;
            if (!text) { this.error ||= 'We could not hear any words. Check your microphone and try again, or type it.'; return; }
            this.transcript = text;
        },
        type() { this.mode = 'typed'; this.micNote = ''; },
        speak() { this.mode = 'voice'; this.micNote = ''; },
    };
};

/** Sends the words and gives what came back, or throws a sentence for the fellow. */
async function send(post, url, body) {
    let r;
    try { r = await post(url, body); } catch { throw new Error('No connection. Your words are still here: try again.'); }
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(d.message || (r.status === 429 ? 'That was a lot in one minute. Take a breath and try again.' : 'That did not work. Try again in a minute.'));
    return d;
}

/** "Talk it through" inside a lesson: one answer, one question back. */
export const talk = ({ post, token }) => (cfg) => join(recorder(token)(cfg), {
    stopped: false, xp: 0,
    get last() { return this.thread.length ? this.thread[this.thread.length - 1] : null; },
    // The first answer gets one follow-up question; the second closes the talk.
    get canReply() { return this.thread.length === 1 && !this.stopped; },
    moved(f) {
        if (!f) return '';
        if (f.before === null) return `${f.now} of 4 today. This is your starting point.`;
        if (f.now > f.before) return `from ${f.before} to ${f.now} of 4. You worked on it and it moved.`;
        return f.now === f.before ? `still ${f.now} of 4. Use the tip below next time.` : `${f.now} of 4, and ${f.before} last time. It happens. Use the tip below.`;
    },
    restart() { this.thread = []; this.stopped = false; this.xp = 0; this.transcript = ''; this.error = ''; document.getElementById('talk').scrollIntoView({ behavior: 'smooth' }); },
    async send() {
        this.busy = true; this.status = `${this.who} is listening…`; this.error = '';
        try {
            const d = await send(post, this.url, { transcript: this.transcript, mode: this.mode, duration_seconds: this.mode === 'voice' ? this.seconds : null, reply_to: this.canReply ? this.thread[0].id : null });
            this.thread.push(d.speech); this.xp += d.xp || 0; this.transcript = ''; this.seconds = null;
            this.$dispatch('understanding', d.understanding);
        } catch (e) { this.error = e.message; }
        this.busy = false;
    },
});

/** A workplace moment: a prompter that walks along while the fellow speaks, then a rating to compare with the last one. */
export const moment = ({ post, token, cheer }) => (cfg) => join(recorder(token)(cfg), {
    result: null, word: null, shown: cfg.past.length > 0,
    get step() { return this.recording ? stepAt(this.elapsed, this.to, this.steps) : -1; },
    get pace() { return this.elapsed < this.from ? `Speak for at least ${this.from} seconds.` : this.elapsed <= this.to ? 'A good length. Finish when you have said it all.' : 'Time to close: say what happens next.'; },
    get used() { return heard(this.result?.transcript ?? this.transcript, this.terms); },
    get before() { return this.past.find((p) => !this.result || p.id !== this.result.id) ?? null; },
    get delta() { return this.before && this.result ? Math.round((this.result.overall - this.before.overall) * 10) / 10 : 0; },
    say(n) { return this.labels[String(Math.max(1, Math.round(n)))] ?? ''; },
    async rate() {
        this.busy = true; this.status = 'Your coach is listening…'; this.error = '';
        try {
            const d = await send(post, this.rateUrl, { transcript: this.transcript, mode: this.mode, duration_seconds: this.mode === 'voice' ? this.seconds : null });
            this.result = d.speech; this.past.unshift(d.speech); this.transcript = ''; this.shown = true;
            this.$nextTick(() => { const el = this.$refs.result; el?.scrollIntoView({ behavior: 'smooth', block: 'start' }); if (this.past.length === 1 || this.delta > 0) setTimeout(() => cheer(el), 500); });
        } catch (e) { this.error = e.message; }
        this.busy = false;
    },
    again() { this.result = null; this.transcript = ''; this.seconds = null; this.error = ''; this.$nextTick(() => this.$refs.speak?.scrollIntoView({ behavior: 'smooth', block: 'center' })); },
});

/** The words of the day: the cards of the daily review, plus the word's own card and the moment it becomes theirs. */
export const words = ({ post, cheer }) => (cfg) => {
    const base = cards({ post })(cfg), check = base.check;
    return join(base, {
        won: 0, labels: cfg.labels,
        async check() {
            await check.call(this);
            if (this.result?.became_owned) { this.won++; this.$nextTick(() => cheer(this.$refs.said)); }
        },
    });
};

/** A chapter's key-word check: one question at a time, then the whole paper goes in as a form. */
export const paper = () => (cfg) => join(stage(), { questions: cfg.questions, check() { this.busy = true; this.$nextTick(() => this.$refs.paper.submit()); } });

/** The word bank: search, filter, and test yourself with the meanings covered. */
export const bank = ({ keep }) => ({ words: list, key, at }) => ({
    words: list, q: '', chapter: at ?? 0, state: 'all', kind: 'all', open: null, cover: keep.get(key) === '1', seen: [],
    get shown() {
        const q = this.q.trim().toLowerCase();
        return this.words.filter((w) => (!this.chapter || w.c === this.chapter) && (this.state === 'all' || w.s === this.state) && (this.kind === 'all' || w.kind === this.kind) && (!q || w.t.toLowerCase().includes(q) || w.d.toLowerCase().includes(q)));
    },
    hide() { this.cover = !this.cover; this.seen = []; this.open = null; keep.set(key, this.cover ? '1' : '0'); },
    press(w) {
        // Covered: the first press shows the meaning, the next one opens the rest.
        if (this.cover && !this.seen.includes(w.k)) { this.seen.push(w.k); return; }
        this.open = this.open === w.k ? null : w.k;
    },
});
