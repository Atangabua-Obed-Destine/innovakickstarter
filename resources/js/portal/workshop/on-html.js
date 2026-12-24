/* What an HTML workshop does with the code: the page it makes, live in a frame. The rest is workshop.js. */
import { read, find, paint, tidy, place, straight, isVoid } from './html.js';
import { look, next } from './checks.js';
import { frame } from './frame.js';

export function onHtml(cfg, { small }) {
    let refs = {}, send = null, timer = 0;
    const steps = cfg.steps;

    return {
        tab: '', pageSays: '', pane: 'code', styled: false,

        ready(r, mine) {
            refs = r;
            this.code = mine?.code ?? cfg.start;
            send = frame(refs.page, cfg.files, (d) => this.heard(d));
            this.resume();
        },
        start() { this.begin(); },
        clear() { this.dress(false); this.code = cfg.start; },
        fresh() { this.pageSays = ''; this.pane = 'code'; },
        pack() { return this.code; },
        lines: paint, neatly: tidy,
        marked(html) { return !!this.s.mark && html.includes(this.s.mark); },
        before() { return steps.slice(0, this.at).filter((s) => this.done.includes(s.key)); },
        see() { return look(this.s, this.code, this.before()); },
        live(seen) { this.tab = seen.doc.title; clearTimeout(timer); timer = setTimeout(() => { send({ html: this.code }); this.store(); }, 140); },
        onto(n) { return next(steps, n, this.code); },

        /** The step goes on in the same page: an empty line where the next thing belongs, or a word to change. */
        place(n, back) {
            const s = steps[n], open = !this.isDone(n), begun = this.code;
            const spot = open && s.put ? place(this.code, s.put) : null, mark = open && s.mark ? this.code.indexOf(s.mark) : -1, from = open && s.from ? this.code.indexOf(s.from) : -1;
            return {
                begun, code: spot && !back ? spot.code : this.code, here: spot ? read(spot.code).line(spot.caret) : mark >= 0 ? read(this.code).line(mark) : 0,
                sel: spot ? [spot.caret] : mark >= 0 ? [mark, mark + s.mark.length] : from >= 0 ? [from + s.from.length] : null,
                after: () => {
                    if (open) { refs.ed.focus({ preventScroll: true }); return; }
                    const made = find(read(this.code), s.goals[0].el)[0]; // an old step: here is what it made
                    if (made) { this.reveal(made.line); send({ on: { tag: made.tag, n: made.n } }); }
                },
            };
        },
        wrote(e) {
            const el = e.target, fixed = straight(el.value);
            if (fixed !== el.value) { const c = el.selectionStart; el.value = fixed; el.setSelectionRange(c, c); }
            this.closes(el);
            this.bad = 0; this.told = '';
            this.code = el.value;
        },
        /** A closing tag that begins a line stands under the tag it closes. */
        closes(el) {
            const at = el.selectionStart, from = el.value.lastIndexOf('\n', at - 1) + 1, row = el.value.slice(from, at);
            if (el.value.length !== this.code.length + 1 || !/^\s+<\/$/.test(row)) return;
            const open = [];
            for (const [, shut, tag] of el.value.slice(0, from).matchAll(/<(\/?)([a-z][a-z0-9]*)\b[^<>]*>/gi)) { if (shut) open.splice(open.lastIndexOf(tag), 1); else if (!isVoid(tag)) open.push(tag); }
            const lines = el.value.slice(0, from).split('\n'), home = lines.findLast((l) => new RegExp(`^\\s*<${open.at(-1)}\\b`, 'i').test(l));
            const width = /^\s*/.exec(home ?? '')[0].length, extra = row.length - 2 - width;
            if (!open.length || home === undefined || extra <= 0) return;
            el.value = el.value.slice(0, from) + row.slice(extra) + el.value.slice(at); el.setSelectionRange(at - extra, at - extra);
        },
        /** Enter keeps the line where the one above begins; inside a new pair it goes one step further in. */
        enter(e) {
            const el = e.target, at = el.selectionStart, row = el.value.slice(el.value.lastIndexOf('\n', at - 1) + 1, at), indent = /^[ \t]*/.exec(row)[0];
            const opens = /<([a-z][a-z0-9]*)[^<>]*>\s*$/i.exec(row), deeper = opens && !isVoid(opens[1].toLowerCase()) ? '  ' : '';
            e.preventDefault();
            const shuts = deeper && el.value.slice(at).startsWith('</');
            this.type(`\n${indent}${deeper}${shuts ? `\n${indent}` : ''}`, shuts ? indent.length + 1 : 0);
        },
        /** Which thing on the page does this line make? */
        point() {
            const at = refs.ed.selectionStart, el = read(this.code).els.filter((x) => x.start <= at && x.end >= at && !['html', 'head', 'body', 'title', 'meta', 'main'].includes(x.tag)).pop();
            send({ on: el ? { tag: el.tag, n: el.n } : null });
        },
        away() { this.typing = false; send({ on: null }); },
        /** For the mentor: the lines the fellow is at. */
        context() {
            const rows = this.code.split('\n'), at = this.hint?.line || this.here || read(this.code).line(refs.ed.selectionStart), from = Math.max(0, at - 7);
            return `My code there:\n${rows.slice(from, at + 6).join('\n')}`;
        },

        /* ---------- what happens on the page ---------- */
        heard(d) {
            if (d.did === 'pick') {
                const el = read(this.code).els.find((x) => x.tag === d.tag && x.n === d.n);
                if (!el) return;
                this.pageSays = `Line ${el.line} makes this.`; send({ on: { tag: d.tag, n: d.n } });
                if (!small.matches) { refs.ed.focus({ preventScroll: true }); refs.ed.setSelectionRange(el.start, el.end); this.reveal(el.line); }
                return;
            }
            this.pageSays = { jump: `The link works. It jumped to ${d.to}.`, lost: `This link goes to "${d.to}". Nothing on this page has that name.`, nowhere: 'This link has no href yet, so it goes nowhere.', send: 'On the real website, the number would be sent now.', field: '' }[d.did] ?? '';
        },

        /* ---------- the end ---------- */
        get kinds() { return [...new Set(read(this.code).els.map((e) => e.tag))].filter((t) => !['html', 'head', 'meta', 'body'].includes(t)); },
        get rows() { return this.code.split('\n').filter((l) => l.trim()).length; },
        dress(on) { this.styled = on; send({ look: on ? cfg.look : null }); },
        download() { this.keepFile(this.code, 'text/html'); },
    };
}
