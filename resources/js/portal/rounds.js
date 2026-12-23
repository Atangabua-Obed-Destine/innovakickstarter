/* Kickstart Rounds: waiting for the start, every input with its own clock, and a look at the output before it is
   judged. The markup is in fellow/rounds. */
import { clock, parted, sampleSays, outputSays } from './logic.js';

const GRACE = 12000; // the server still takes an upload 15 seconds late (KickstartAttempt::GRACE_SECONDS)
const again = () => setTimeout(() => location.reload(), 600 + Math.random() * 3000); // not everybody in the same second

/** The time until the start: it loads the page again when the round opens. */
export const until = () => ({ left, reload = true }) => {
    const end = Date.now() + left * 1000;
    return {
        now: Date.now(),
        init() { const t = setInterval(() => { this.now = Date.now(); if (this.now >= end) { clearInterval(t); if (reload) again(); } }, 1000); },
        get left() { return Math.max(0, Math.round((end - this.now) / 1000)); },
        get parts() { return parted(this.left); },
    };
};

export const round = ({ keep, cheer }) => (cfg) => ({
    at: '', now: Date.now(), ends: cfg.left === null ? null : Date.now() + cfg.left * 1000,
    sets: Object.fromEntries(cfg.sets.map((s) => [s.id, { ...s, asked: false, busy: false, error: '', out: '', outName: '', srcName: '', over: '', paste: false, input: '', sure: false, sending: false, open: s.open && { ...s.open, until: Date.now() + s.open.left * 1000 } }])),
    mine: {}, div: 'all', seen: Date.now(), title: document.title,

    init() {
        const want = location.hash.slice(1);
        this.at = cfg.tabs.includes(want) ? want : cfg.first;
        cfg.problems.forEach((p) => { this.mine[p.letter] = keep.get(`${cfg.key}-${p.letter}`) ?? ''; this.$watch(`mine.${p.letter}`, (v) => keep.set(`${cfg.key}-${p.letter}`, v)); });
        Object.values(this.sets).forEach((s) => s.open && this.read(s));
        setInterval(() => this.tick(), 500);
        addEventListener('hashchange', () => { const h = location.hash.slice(1); if (cfg.tabs.includes(h)) this.at = h; });
        this.$watch('at', (t) => { history.replaceState(null, '', `#${t}`); if (t === 'board') this.fresh(15000); });
        // Just judged: the answer is in view, also on a phone, where the inputs come after the task.
        if (cfg.judged) this.$nextTick(() => { const el = document.getElementById(`set-${cfg.judged}`); el?.scrollIntoView({ block: 'center' }); if (cfg.won) cheer(el?.querySelector('.kick')); });
    },
    tick() {
        this.now = Date.now();
        if (this.ends && this.now >= this.ends) { this.ends = null; this.over = true; again(); }
        const s = Object.values(this.sets).find((x) => x.open && !this.late(x));
        // The fellow is in their editor while the clock runs: the browser tab shows it too.
        document.title = s ? `${this.time(s)} left for ${s.letter} ${s.kind}` : this.title;
        Object.values(this.sets).forEach((x) => { if (x.open && this.late(x) && !x.sending) this.close(x); });
        if (this.at === 'board' && cfg.live) this.fresh(60000);
    },
    over: false,
    get left() { return this.ends ? Math.round((this.ends - this.now) / 1000) : 0; },
    clock,

    /* ---------- the sample, before anything counts ---------- */
    sample(letter) { const p = cfg.problems.find((x) => x.letter === letter); return sampleSays(this.mine[letter], p.sample, p.tolerance); },
    ready(letter) { return !!this.sample(letter)?.ok; },

    /* ---------- one input ---------- */
    seconds(s) { return s.open ? Math.max(0, Math.ceil((s.open.until - this.now) / 1000)) : 0; },
    time(s) { return clock(this.seconds(s)); },
    part(s) { return s.open ? Math.min(1, this.seconds(s) / (s.minutes * 60)) : 0; },
    late(s) { return !!s.open && this.now > s.open.until + GRACE; },
    running(letter) { const s = Object.values(this.sets).find((x) => x.letter === letter && x.open); return s ? this.time(s) : ''; },
    async start(s) {
        if (s.busy) return;
        s.busy = true; s.error = '';
        try {
            const r = await fetch(s.start, { method: 'POST', headers: { 'X-CSRF-TOKEN': cfg.csrf, Accept: 'application/json' } }), d = await r.json().catch(() => ({}));
            if (!r.ok) s.error = d.message || 'That did not start. Load the page again and try once more.';
            else {
                s.open = { until: Date.now() + d.seconds_left * 1000, download: d.download_url, submit: d.submit_url, file: d.file, sent: false };
                s.asked = false; s.ended = false; this.now = Date.now();
                const a = document.createElement('a');
                a.href = d.download_url; a.download = d.file; document.body.append(a); a.click(); a.remove();
                this.read(s);
            }
        } catch { s.error = 'No connection. The clock has not started: look at your internet, then try again.'; }
        s.busy = false;
    },
    /** The input is read here too, so an upload of the wrong file is noticed before it costs anything. */
    async read(s) { try { const r = await fetch(s.open.download); if (r.ok) s.input = await r.text(); } catch { /* only a help */ } },
    close(s) { if (!s.open.sent && s.kind === 'small') s.wrong++; s.ended = !s.open.sent; s.used = s.once; s.open = null; s.out = s.outName = s.srcName = ''; s.sure = false; },

    /* ---------- what the fellow gives back ---------- */
    async take(s, what, input) {
        const f = input.files[0];
        s.error = ''; s.sure = false; s.over = '';
        if (what === 'source') { s.srcName = f?.name ?? ''; if (f && (await f.slice(0, 4000).text()).includes('\0')) { input.value = ''; s.srcName = ''; s.error = 'That is not a text file. Choose the code itself: your .js, .py, .sql or .ipynb file.'; } return; }
        s.outName = f?.name ?? ''; s.out = f ? await f.text() : '';
    },
    put(s, what, e) { s.over = ''; const f = e.dataTransfer.files; if (!f.length) return; const input = e.currentTarget.querySelector('input'); input.files = f; this.take(s, what, input); },
    odd(s) { return s.out.trim() ? outputSays(s.out, cfg.problems.find((p) => p.letter === s.letter).sample, s.input) : ''; },
    send(s, e) {
        if (s.sending) { e.preventDefault(); return; }
        const stop = (text) => { e.preventDefault(); s.error = text; };
        if (!s.out.trim()) { stop('Your output is missing: the file your code wrote, or the lines it printed.'); return; }
        if (!s.srcName) { stop('Your code is missing: the file you ran.'); return; }
        if (this.odd(s) && !s.sure) { e.preventDefault(); s.sure = true; return; }
        s.sending = true;
    },

    /* ---------- the scoreboard ---------- */
    async fresh(age) {
        if (!cfg.live || document.hidden || Date.now() - this.seen < age) return;
        this.seen = Date.now();
        try {
            const r = await fetch(location.pathname, { headers: { Accept: 'text/html' } });
            const next = r.ok && new DOMParser().parseFromString(await r.text(), 'text/html').getElementById('board-in');
            if (next) document.getElementById('board-in').innerHTML = next.innerHTML;
        } catch { /* the old one stays */ }
    },
});

/** The guide: its parts in tabs, opened from the address, and two small questions. */
export const guide = () => ({ tabs }) => ({
    at: tabs[0], tabs, said: {},
    init() { const go = () => { const h = location.hash.slice(1); if (this.tabs.includes(h)) this.at = h; }; go(); addEventListener('hashchange', go); },
    go(t) { this.at = t; history.replaceState(null, '', `#${t}`); },
    get next() { return this.tabs[this.tabs.indexOf(this.at) + 1] ?? null; },
});

/** A list to tick off; the ticks stay on this device. */
export const ticks = ({ keep }) => ({ key, total }) => ({
    done: JSON.parse(keep.get(key) ?? '[]'),
    has(n) { return this.done.includes(n); },
    set(n) { this.done = this.has(n) ? this.done.filter((x) => x !== n) : [...this.done, n]; keep.set(key, JSON.stringify(this.done)); },
    get all() { return this.done.length >= total; },
});
