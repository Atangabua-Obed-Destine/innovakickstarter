/* What a Python workshop does with the code: the program runs while it is typed. Beside it stand what it prints, line by
   line, and what Python remembers; every line can be read in plain words, and walked through one after the other. Python
   itself is in workshop/python/, the goals and hints in program.js. The rest is workshop.js. */
import { calm } from '../../landing/stage.js';
import { run, literal, kindOf, text, value } from './python/run.js';
import { paint, words, why, last, view, kind } from './python/say.js';
import { look, next, place, part, printed, wordsOf, find, filled } from './program.js';

const lineAt = (code, at) => code.slice(0, at).split('\n').length;

export function onPython(cfg, { small }) {
    let refs = {}, r = null, good = null, main = null, waiting = 0, timer = 0;
    const steps = cfg.steps;
    /** The step of a run that a line of code belongs to. */
    const stepAt = (x, code, line) => x.steps.findIndex((s) => s.line <= line && lineAt(code, s.s.to) >= line);

    return {
        paper: [], memory: [], words: '', fault: null, meant: false, half: 0, stale: false, long: false, trace: null, cur: 0, inView: false, grown: [], form: {}, fields: [], look: '',

        ready(x, mine) {
            refs = x;
            this.code = mine?.code ?? '';
            addEventListener('scroll', () => this.moved(), { passive: true });
            this.resume();
        },
        start() { this.begin(); },
        clear() { this.code = ''; this.grown = []; },
        /** Back from "one more question" to the receipt. */
        home() { if (main !== null) { this.code = main; main = null; } },
        fresh() {
            if (!this.extra) this.home();
            this.trace = null; this.fault = null; this.half = 0; this.cur = this.here; good = null;
            if (this.screen === 'end') this.$nextTick(() => this.offer());
        },
        pack() { return main ?? this.code; },
        lines: paint, neatly: (code) => code,
        marked() { return !!this.s.change && this.code === this.begun && !this.isDone(this.at); },
        row(n) { return this.trace !== null && r?.steps[this.trace]?.line === n ? ' is-run' : ''; },
        who(k) { return cfg.people[k]; },
        fill(t) { return t.replaceAll('{name}', cfg.name); },

        /* ---------- while they type ---------- */
        see() { return look(this.s, this.code, this.extra ? [] : steps.slice(0, this.at).filter((s) => this.done.includes(s.key))); },
        live(seen) {
            if (this.screen !== 'step') return;
            r = seen.r; this.meant = seen.ok && !!r.error; // in one step, Python is supposed to stop
            const e = r.error ?? r.beyond, read = !r.error || r.steps.length || r.body.length; // a line it can't read: nothing runs at all
            this.stale = !read || (!!r.beyond && !r.steps.length);
            this.long = !this.stale && r.steps.length > 1;
            if (!this.stale) good = { r, code: this.code };
            // Half a word is not a mistake yet: the message comes when they stop typing, go to another line, or ask.
            clearTimeout(waiting);
            const told = this.fault;
            this.fault = null; this.half = e && !this.meant ? e.line : 0;
            const tell = () => { this.fault = this.trace === null ? { line: e.line, text: last(r), say: why(r, this.code).say } : null; };
            if (e && (this.meant || this.bad || e.line !== this.cur || (told?.line === e.line && told.text === last(r)))) tell();
            else if (e) waiting = setTimeout(tell, read ? 1200 : 2500);
            this.show();
            clearTimeout(timer); timer = setTimeout(() => this.store(), 300);
        },
        /** The receipt and the memory, as they are after the last line, or after the line of the walk. */
        show() {
            const src = this.stale ? good : { r, code: this.code };
            if (!src?.r) { this.paper = []; this.memory = []; this.words = ''; return; }
            const upTo = this.trace === null ? src.r.steps.length : this.trace + 1, now = { ...src.r, steps: src.r.steps.slice(0, upTo) };
            const at = this.trace !== null ? this.trace : this.stale ? -1 : stepAt(now, src.code, this.cur), mark = now.steps[at];
            this.paper = printed(now).map((l) => ({ text: l.text, on: !!mark && l.lines.includes(mark.line) }));
            const names = new Map();
            now.steps.forEach((s, i) => s.made.forEach((m) => {
                const had = names.get(m.name) ?? { name: m.name, was: [] }, html = view(m.value);
                if (had.html && had.html !== html) had.was = [...had.was, had.html].slice(-1);
                names.set(m.name, { ...had, html, kind: kind(m.value), type: kindOf(m.value), on: i === at });
            }));
            this.memory = [...names.values()];
            this.words = this.inWords(now, src, at);
            this.$nextTick(() => { this.moved(); const box = refs.memory, row = box?.querySelector('.is-on'); if (row && !small.matches && (row.offsetTop < box.scrollTop || row.offsetTop + row.offsetHeight > box.scrollTop + box.clientHeight)) box.scrollTop = row.offsetTop - box.clientHeight / 2; });
        },
        inWords(now, src, at) {
            if (this.stale) return '';
            if (at >= 0) { const before = new Map(); now.steps.slice(0, at).forEach((s) => s.made.forEach((m) => before.set(m.name, m.value))); return words(now.steps[at], before, src.code); }
            const row = (src.code.split('\n')[this.cur - 1] ?? '').trim(), e = r.error ?? r.beyond;
            if (row.startsWith('#')) return 'A line that begins with `#` is a note for people. Python skips it.';
            if (!row || !e) return '';
            return e.line === this.cur ? (this.fault ? 'Python stops in this line. You see why below the receipt.' : '') : e.line < this.cur ? `Python stops in line ${e.line}, so it does not come to this line.` : '';
        },
        checked() { this.trace = null; const e = r?.error ?? r?.beyond; if (e) this.fault = { line: e.line, text: last(r), say: why(r, this.code).say }; this.show(); },
        /** The cursor is on another line: show what that line does. */
        point() {
            const n = lineAt(this.code, refs.ed.selectionStart);
            if (n === this.cur || this.trace !== null) return;
            this.cur = n;
            const e = r?.error ?? r?.beyond;
            if (e && !this.fault && e.line !== n && this.screen === 'step') { this.fault = { line: e.line, text: last(r), say: why(r, this.code).say }; }
            this.show();
        },
        away() { this.typing = false; },
        get jump() { return this.fault ? `Stops in line ${this.fault.line}` : this.stale || !this.paper.length ? '' : (this.paper.find((l) => l.on) ?? this.paper.at(-1)).text.trim().slice(0, 34); },
        moved() { if (small.matches && refs.answer) this.inView = refs.answer.getBoundingClientRect().top < refs.foot.getBoundingClientRect().top + (refs.foot.querySelector('.ws__jump')?.offsetHeight ?? 0) - 100; },
        toAnswer() { document.activeElement?.blur(); this.$nextTick(() => refs.answer.scrollIntoView({ block: 'start', behavior: calm ? 'auto' : 'smooth' })); },

        /* ---------- one line after the other ---------- */
        /** @param {number} d one line on, one back; 0 begins */
        walk(d) {
            if (this.trace === null) { document.activeElement?.blur(); this.trace = 0; } else this.trace += d;
            if (this.trace >= r.steps.length || this.trace < 0) { this.halt(); return; }
            this.fault = null; this.draw();
            this.$nextTick(() => this.reveal(r.steps[this.trace]?.line ?? 1));
        },
        halt() { this.trace = null; this.draw(); },
        get walked() { return this.trace === null ? '' : `Line ${r.steps[this.trace]?.line}`; },
        /** On a phone the receipt is further down: what this line prints stands beside the buttons. */
        get now() { return this.paper.filter((l) => l.on).map((l) => l.text).join(' ').trim(); },
        get walkEnds() { return this.trace !== null && this.trace + 1 >= r.steps.length; },

        /* ---------- a step ---------- */
        onto(n) { return next(steps, n, this.code); },
        /** The program goes on: an empty line where the next thing belongs, or the part that changes. */
        place(n, back) {
            if (!this.extra) this.home();
            const s = steps[n], open = !this.isDone(n), begun = this.code;
            if (open && !back && s.put) { const p = place(this.code, s.put); return { code: p.code, begun, here: p.line, sel: [p.at] }; }
            const p = open && s.change ? part(this.code, s.change, s.pick) : null;
            if (p) return { code: this.code, begun, here: p.line, sel: [p.from, p.to] };
            const old = !open && (s.change ?? Object.values(s.put ?? {}).flat().find((x) => typeof x === 'string')), made = old ? find(this.code, old) : null;
            return { code: this.code, begun, here: 0, sel: open ? [this.code.length] : null, after: () => { if (made) this.caret(made.at, made.to); } };
        },
        more(idea) {
            const x = cfg.more.find((m) => m.idea === idea), code = (x.start ?? []).join('\n');
            main ??= this.code;
            this.told = ''; this.extra = { part: 'One more question', text: '', ...x };
            const p = x.change ? part(code, x.change, x.pick) : null, open = p ? null : place(code, { end: true });
            this.step({ code: open?.code ?? code, begun: code, here: open?.line ?? p.line, sel: open ? [open.at] : [p.from, p.to] });
        },
        hasMore(idea) { return cfg.more.some((m) => m.idea === idea); },
        didMore(idea) { return this.grown.includes(`more-${idea}`); },
        /** What the page says when it is right, with the numbers of this program. */
        get fact() { const s = this.s, t = s.right ? this.fill(s.right) : ''; return { found: t && r ? (filled(t, r.names) ?? t.replace(/\{[^}]*\}/g, '…')) : t, reply: s.reply ? { who: s.reply[0], says: this.fill(s.reply[1]) } : null }; },

        wrote(e) {
            const el = e.target, fixed = el.value.replace(/[\u2018\u2019\u201a\u00b4]/g, "'").replace(/[\u201c\u201d\u201e\u00ab\u00bb]/g, '"').replace(/\u00a0/g, ' ');
            if (fixed !== el.value) { const c = el.selectionStart; el.value = fixed; el.setSelectionRange(c, c); }
            this.bad = 0; this.told = ''; this.trace = null; this.cur = lineAt(el.value, el.selectionStart);
            this.code = el.value;
        },
        enter(e) { e.preventDefault(); this.type('\n'); },
        /** A name that Python remembers, tapped: written where the cursor stands, with the space that belongs before it. */
        name(word) {
            const el = refs.ed, row = el.value.slice(el.value.lastIndexOf('\n', el.selectionStart - 1) + 1, el.selectionStart);
            this.type(/(?:[\w\])"',=*+/%<>]|[^{(\s.]-)$/.test(row) ? ` ${word}` : word);
        },
        context() {
            const e = r?.error, out = this.paper.map((l) => l.text).join('\n');
            return `My program:\n${this.code}\n${out && !this.stale ? `\nIt prints:\n${out}\n` : ''}${e ? `\nPython stops in line ${e.line}:\n${last(r)}\n` : ''}`;
        },

        /* ---------- the end: the same program for somebody else ---------- */
        /** What people type can be changed, as long as the fellow's program has it as one text. */
        offer() {
            const first = (name) => run(this.code).body.find((s) => s.t === 'assign' && s.targets[0].id === name);
            this.fields = (cfg.end.form?.fields ?? []).filter((f) => { const s = first(f.name); return s && literal(s.x) && s.x.t === 'str'; });
            this.fields.forEach((f) => { this.form[f.name] ??= f.value; });
            this.trace = null; this.fault = null; this.stale = false; this.meant = false; this.cur = 0;
            this.serve();
        },
        serve() {
            const code = this.code; r = run(code, Object.fromEntries(this.fields.map((f) => [f.name, String(this.form[f.name] ?? '')])));
            const e = r.error ?? r.beyond;
            this.show();
            this.fault = e ? { line: e.line, text: last(r), say: why(r, code).say } : null;
            const tell = cfg.end.form.look?.find((x) => !e && value(x.when, r.names) === true); // what the program can't do yet
            this.look = tell ? filled(tell.says, r.names) : '';
        },
        /** Another customer, already typed. */
        other(n) { Object.assign(this.form, cfg.end.form.others[n]); this.serve(); },
        get rows() { return this.code.split('\n').filter((l) => l.trim() && !l.trim().startsWith('#')).length; },
        get kinds() { return this.screen === 'end' ? wordsOf(this.code) : []; },
        own(name) { return text(value(name, r?.names ?? new Map()) ?? ''); },
        download() { this.keepFile(`${this.code.trimEnd()}\n`, 'text/x-python'); },
    };
}
