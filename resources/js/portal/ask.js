/* Questions one at a time, with the answers checked on the server: the daily review (each one at once),
   Base Camp's practice and tests (all together), and the skills check (typing first, then every area). */
import { waits } from './logic.js';

/** What all three share: which question is open, what was answered, and moving on by itself. */
export const stage = () => ({
    answers: {}, n: 0, busy: false, error: '',
    get q() { return this.questions[this.n] ?? null; },
    get all() { return this.questions.length > 0 && this.questions.every((q) => this.answers[q.key] !== undefined); },
    said(q) { return this.answers[q.key] !== undefined; },
    say(k) {
        const q = this.q;
        if (!q || this.busy) return;
        const first = !this.said(q);
        this.answers[q.key] = k;
        // A first answer opens the next question without one; a changed answer stays where it is.
        const next = this.questions.findIndex((x, i) => i > this.n && !this.said(x)), any = this.questions.findIndex((x) => !this.said(x));
        if (first && any >= 0) setTimeout(() => { this.n = next >= 0 ? next : any; }, 240);
    },
    /** A to D or 1 to 4 answer. */
    keys(e) {
        if (e.target.closest?.('input, textarea, select, dialog, .te-box') || e.ctrlKey || e.metaKey || e.altKey) return;
        const k = 'abcdef'.indexOf(e.key.toLowerCase()), i = k >= 0 ? k : '123456'.indexOf(e.key);
        if (e.key.length === 1 && i >= 0 && this.q?.options?.[i] !== undefined) { e.preventDefault(); this.say(i); }
    },
});
const up = () => scrollTo({ top: 0, behavior: 'smooth' });

/** Getters stay alive when parts are put together (a spread would freeze them at their first value). */
export const join = (...parts) => parts.reduce((o, p) => Object.defineProperties(o, Object.getOwnPropertyDescriptors(p)), {});

export function asks({ post, cheer }) {
    return (cfg) => join(stage(), {
        questions: cfg.questions, result: null,
        async check() {
            this.busy = true; this.error = '';
            try {
                const r = await post(cfg.url, { answers: this.answers });
                if (!r.ok) throw new Error();
                this.result = await r.json();
                this.$nextTick(() => { const el = this.$refs.result; el?.scrollIntoView({ behavior: 'smooth', block: 'start' }); if (this.result.passed && this.result.score === this.result.total || (cfg.kind === 'test' && this.result.passed)) cheer(el?.querySelector('.kick')); });
            } catch { this.error = 'That could not be checked. Look at your connection and try again.'; }
            this.busy = false;
        },
        right(q) { return !!this.result?.results?.[q.key]?.correct; },
        again() { this.answers = {}; this.result = null; this.n = 0; this.error = ''; up(); },
    });
}

export function cards({ post }) {
    return ({ cards: list, steps }) => ({
        cards: list, steps, i: 0, picked: null, result: null, busy: false, error: '', log: [],
        get card() { return this.cards[this.i] ?? null; },
        get over() { return this.i >= this.cards.length; },
        get right() { return this.log.filter(Boolean).length; },
        back(date) { return waits(date, new Date()); },
        pick(k) { if (!this.result && !this.busy) this.picked = k; },
        async check() {
            if (this.picked === null || this.result || this.busy) return;
            this.busy = true; this.error = '';
            try {
                const r = await post(this.card.answer_url, { option: this.picked });
                if (!r.ok) throw new Error();
                this.result = await r.json(); this.log[this.i] = this.result.correct;
            } catch { this.error = 'That answer could not be checked. Look at your connection and try again.'; }
            this.busy = false;
        },
        next() { this.i++; this.result = null; this.picked = null; },
        keys(e) {
            if (this.over || e.target.closest?.('input, textarea, dialog') || e.ctrlKey || e.metaKey || e.altKey) return;
            const k = 'abcdef'.indexOf(e.key.toLowerCase()), i = k >= 0 ? k : '123456'.indexOf(e.key);
            if (e.key.length === 1 && i >= 0 && this.card.options_html[i] !== undefined) { e.preventDefault(); this.pick(i); }
            if (e.key === 'Enter' && !e.target.closest?.('button, a')) { e.preventDefault(); if (this.result) this.next(); else this.check(); }
        },
    });
}

export function skills({ post }) {
    return (cfg) => join(stage(), {
        areas: cfg.areas, step: 'intro', done: [],
        engine: window.TypingEngine(cfg.text), html: '', wpm: 0, acc: 100, secs: 0, timer: null, typed: false,
        init() { this.html = this.engine.html(); },
        get questions() { return this.areas[this.step]?.questions ?? []; },
        begin() { this.step = 'typing'; this.$nextTick(() => this.$refs.box.focus()); },
        go(i) { this.step = i; this.n = 0; up(); },
        press(ev) {
            if (this.typed) return;
            const k = window.typingKeyOf(ev);
            if (!k) return;
            ev.preventDefault();
            this.timer ??= setInterval(() => this.tick(), 200);
            this.engine.press(k); this.html = this.engine.html(); this.tick();
            if (this.engine.done) this.stop();
        },
        tick() { this.secs = this.engine.seconds(); this.wpm = this.engine.wpm(); this.acc = this.engine.accuracy(); if (this.secs >= 60) this.stop(); },
        async stop() {
            if (this.typed) return;
            clearInterval(this.timer); this.typed = true;
            const secs = Math.min(60, this.engine.seconds());
            try {
                await post(cfg.saveTyping, { mode: 'test', wpm: Math.round((this.engine.pos / 5) / (secs / 60) * 10) / 10, accuracy: Math.round(this.engine.accuracy() * 10) / 10, chars: Math.max(1, this.engine.pos), seconds: Math.max(3, Math.round(secs)) });
            } catch { /* the rest of the check still works */ }
        },
        async check() {
            const a = this.areas[this.step], i = this.step;
            this.busy = true; this.error = '';
            try {
                const r = await post(`${cfg.base}/${a.key}/check`, { answers: Object.fromEntries(a.questions.map((q) => [q.key, this.answers[q.key]])) });
                if (!r.ok) throw new Error();
                this.done.push(a.key);
                if (i + 1 < this.areas.length) this.go(i + 1); else { location.href = cfg.done; return; }
            } catch { this.error = 'Your answers could not be saved. Look at your connection and try again.'; }
            this.busy = false;
        },
    });
}
