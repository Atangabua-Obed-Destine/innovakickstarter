/* A guided workshop: one small change at a time, the fellow's own page live beside the code, a hint that fits the mistake,
   and a short game on the way. The page is fellow/curriculum/workshop.blade.php; the steps are data (WorkshopService). */
import { calm } from '../landing/stage.js';
import { read, find, paint, tidy, place, straight, isVoid } from './workshop/html.js';
import { look, next, rounds, hardIdeas } from './workshop/checks.js';
import { frame } from './workshop/frame.js';

const touch = matchMedia('(pointer: coarse)'), small = matchMedia('(max-width: 899px)');
const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
/** Tags and attributes inside a sentence look like code; so does what stands between two ` signs. */
export const tagged = (t) => t.split(/(`[^`]+`|<\/?[a-z][^<>]*>|[a-z]+="[^"]*"|#[a-z]+\b|<(?=\s)|-->)/i).map((x, i) => (i % 2 ? `<code>${esc(x.replaceAll('`', ''))}</code>` : esc(x))).join('');
/** Where a fellow goes on: what is on this device, unless the server knows more (another device). */
export function newest(server, here) {
    if (!here) return server;
    if (!server || here.round > server.round) return here;
    if (here.round < server.round || here.done.length < server.done.length) return server;
    return here.done.length > server.done.length || here.t + 5000 >= server.t ? { ...here, finished: server.finished } : server;
}

export function workshop({ keep, token, cheer }) {
    return (cfg) => {
        let refs = {}, send = null, timer = 0, later = 0, saved = '', begun = '', undo = [];
        const steps = cfg.steps, key = (n) => steps[n]?.key;
        const mine = newest(cfg.run, (() => { try { return JSON.parse(keep.get(cfg.keep) || 'null'); } catch { return null; } })());

        return {
            cfg, steps, screen: 'hello', at: 0, done: mine?.done ?? [], round: mine?.round ?? 1, code: mine?.code ?? cfg.start, tries: { ...(mine?.tries ?? {}) }, game: mine?.game ?? null, finished: !!(mine?.finished || cfg.run?.finished),
            goals: [], ok: false, hint: null, same: 0, told: '', shown: false, here: 0, bad: 0, ink: '', tab: '', pageSays: '', pane: 'code', typing: false, road: false, help: false, styled: false, back: [], lost: false, free: false,
            play: null, colour: (code) => paint(code).join('\n'), tagged,

            init() {
                refs = this.$refs; // kept here: a button of the game is gone by the time the next step looks for the editor
                send = frame(refs.page, cfg.files, (d) => this.heard(d));
                this.at = Math.max(0, steps.findIndex((s) => s.key === mine?.at));
                if (mine && this.done.length === steps.length) this.finish(false);
                else if (mine?.code) this.open(this.at, true);
                this.draw();
                this.$watch('code', () => this.draw());
                addEventListener('pagehide', () => { if (this.screen !== 'hello') this.save(true); });
                addEventListener('online', () => this.save());
                // The bar with the button stays above the keyboard of a phone.
                const v = window.visualViewport, root = this.$root;
                const lift = () => root.style.setProperty('--kb', `${Math.max(0, Math.round(innerHeight - v.height - v.offsetTop))}px`);
                v?.addEventListener('resize', lift); v?.addEventListener('scroll', lift);
                document.addEventListener('selectionchange', () => { if (document.activeElement === refs.ed) this.point(); });
            },
            get s() { return steps[this.at]; },
            get parts() { const out = []; steps.forEach((s, n) => { if (out.at(-1)?.name !== s.part) out.push({ name: s.part, steps: [] }); out.at(-1).steps.push({ ...s, n }); }); return out; },
            isDone(n) { return this.done.includes(key(n)); },
            get finishes() { return this.done.length + (this.isDone(this.at) ? 0 : 1) >= steps.length; },
            get last() { return this.done.length === steps.length; },

            /* ---------- going through the steps ---------- */
            begin() { this.screen = 'step'; this.open(this.at); this.save(); },
            /** @param {boolean} back the fellow returns: nothing is written into their code */
            open(n, back = false) {
                this.screen = 'step'; this.at = n; this.road = this.help = false; this.hint = null; this.same = 0; this.bad = 0; this.shown = false; this.pageSays = ''; this.pane = 'code';
                begun = this.code; undo = [];
                const spot = !this.isDone(n) && this.s.put ? place(this.code, this.s.put) : null;
                const mark = !this.isDone(n) && this.s.mark ? this.code.indexOf(this.s.mark) : -1, from = !this.isDone(n) && this.s.from ? this.code.indexOf(this.s.from) : -1;
                this.here = spot ? read(spot.code).line(spot.caret) : mark >= 0 ? read(this.code).line(mark) : 0;
                if (spot && !back) this.code = spot.code;
                this.draw();
                this.$nextTick(() => {
                    refs.task?.scrollTo({ top: 0 });
                    if (small.matches) { scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' }); return; }
                    if (spot) this.caret(spot.caret); else if (mark >= 0) this.caret(mark, mark + this.s.mark.length); else if (from >= 0) this.caret(from + this.s.from.length);
                    else if (!this.isDone(n)) refs.ed.focus({ preventScroll: true });
                    else { const made = find(read(this.code), this.s.goals[0].el)[0]; if (made) { this.reveal(made.line); send({ on: { tag: made.tag, n: made.n } }); } } // an old step: here is what it made
                });
            },
            caret(at, to = at) { const el = refs.ed; el.focus({ preventScroll: true }); el.setSelectionRange(at, to); this.reveal(read(this.code).line(at)); },
            reveal(line) {
                const row = refs.ink.children[line - 1], box = refs.scroll;
                if (!row) return;
                if (small.matches) { row.scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' }); return; }
                const top = row.offsetTop, y = box.scrollTop;
                if (top < y + 20 || top > y + box.clientHeight - 60) box.scrollTo({ top: Math.max(0, top - box.clientHeight / 2), behavior: calm ? 'auto' : 'smooth' });
            },

            /* ---------- while they type ---------- */
            draw() {
                const seen = look(this.s, this.code, steps.slice(0, this.at).filter((s) => this.done.includes(s.key)));
                this.goals = seen.done; this.ok = seen.ok; this.tab = seen.doc.title;
                if (this.ok) { this.hint = null; this.bad = 0; }
                this.ink = paint(this.code).map((html, i) => `<div class="ln${this.bad === i + 1 ? ' is-bad' : ''}${this.here !== i + 1 ? '' : !html.trim() ? ' is-here' : this.s.mark && html.includes(this.s.mark) ? ' is-here is-old' : ''}">${html}</div>`).join('');
                clearTimeout(timer);
                timer = setTimeout(() => { send({ html: this.code }); this.store(); }, 140);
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
            type(text, back = 0) {
                const el = refs.ed;
                el.focus({ preventScroll: true });
                // execCommand keeps Ctrl+Z working; not every phone has it
                if (!document.execCommand?.('insertText', false, text)) { el.setRangeText(text, el.selectionStart, el.selectionEnd, 'end'); el.dispatchEvent(new Event('input')); }
                if (back) el.setSelectionRange(el.selectionStart - back, el.selectionStart - back);
            },
            /** Which thing on the page does this line make? */
            point() {
                const at = refs.ed.selectionStart, el = read(this.code).els.filter((x) => x.start <= at && x.end >= at && !['html', 'head', 'body', 'title', 'meta', 'main'].includes(x.tag)).pop();
                send({ on: el ? { tag: el.tag, n: el.n } : null });
            },
            away() { this.typing = false; send({ on: null }); },
            neat() { const next = tidy(this.code); if (next !== this.code) this.code = next; this.told = 'Tidy: every line stands where it belongs.'; this.bad = 0; this.draw(); },
            again() { if (this.code === begun) return; undo = [this.code]; this.code = begun; this.hint = null; this.bad = 0; this.told = 'This step is as it was when you opened it.'; },
            get changed() { return this.code !== begun || undo.length > 0; },
            undo() { if (undo.length) { this.code = undo.pop(); this.told = ''; } },
            get canUndo() { return this.told !== '' && undo.length > 0; },

            /* ---------- the one button ---------- */
            go() {
                if (this.screen !== 'step') return;
                if (!this.ok) { this.check(); return; }
                const n = this.at, k = key(n), was = this.done.length;
                if (!this.done.includes(k)) this.done.push(k);
                const to = next(steps, n, this.code), over = steps.slice(n + 1, to).filter((s) => !this.done.includes(s.key));
                over.forEach((s) => this.done.push(s.key));
                this.away();
                if (was < this.done.length && this.done.length === steps.length) { this.finish(true); return; }
                const stop = steps.slice(n, to).some((s) => s.game) && was < this.done.length && !this.game;
                // back from looking at an old step: on to the first one that is open
                const target = was === this.done.length ? Math.max(steps.findIndex((s) => !this.done.includes(s.key)), 0) : (to < steps.length ? to : steps.findIndex((s) => !this.done.includes(s.key)));
                if (this.last) { this.finish(false); return; }
                this.at = target; this.save();
                const names = over.map((s) => s.name.toLowerCase()).join(', ');
                this.told = over.length ? `You had already written ${over.length === 1 ? `the next step: ${names}` : over.length < 5 ? `the next steps: ${names}` : `the next ${over.length} steps`}. We go on here.` : '';
                if (stop) { this.pause(target); return; }
                this.open(target);
            },
            check() {
                const { hint, done } = look(this.s, this.code, steps.slice(0, this.at).filter((s) => this.done.includes(s.key))), k = this.s.key;
                this.same = this.hint?.key === hint.key ? this.same + 1 : 1;
                this.hint = hint; this.goals = done; this.told = '';
                this.tries[k] = { wrong: (this.tries[k]?.wrong ?? 0) + 1, shown: this.tries[k]?.shown ?? false };
                this.bad = hint.line ?? 0;
                this.draw();
                if (hint.line) this.$nextTick(() => this.reveal(hint.line));
                const el = refs.says; el.classList.remove('is-no'); el.getBoundingClientRect(); el.classList.add('is-no');
                if (this.wrong >= 2) this.save();
            },
            get wrong() { return this.tries[this.s.key]?.wrong ?? 0; },
            reveals() { this.shown = true; const k = this.s.key; this.tries[k] = { wrong: this.wrong, shown: true }; this.save(); },
            /** For the mentor: the step, the lines the fellow is at, and what was said about them. */
            question(ask) {
                const rows = this.code.split('\n'), at = this.hint?.line || this.here || read(this.code).line(refs.ed.selectionStart), from = Math.max(0, at - 7);
                const plain = (html) => new DOMParser().parseFromString(html, 'text/html').body.textContent;
                return `I'm in the workshop "${cfg.title}", step ${this.at + 1}: ${this.s.name}. The task: ${plain(this.s.task)}\n\nMy code there:\n${rows.slice(from, at + 6).join('\n')}\n${this.hint ? `\nThe page says: ${this.hint.say.replaceAll('`', '')}\n` : ''}\n${ask}`;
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

            /* ---------- keeping it ---------- */
            state() { return { round: this.round, at: key(this.at), done: [...this.done], code: this.code, tries: JSON.parse(JSON.stringify(this.tries)), game: this.game ? { ...this.game } : null }; },
            store() { if (this.screen !== 'hello') keep.set(cfg.keep, JSON.stringify({ ...this.state(), t: Date.now() })); },
            async save(leaving = false) {
                this.store();
                clearTimeout(later);
                const body = JSON.stringify(this.state());
                if (!cfg.save || body === saved) return null;
                try {
                    const r = await fetch(cfg.save, { method: 'POST', quiet: true, keepalive: leaving, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body });
                    if (!r.ok) throw new Error();
                    saved = body; this.lost = false;
                    return await r.json();
                } catch {
                    this.lost = !leaving; // it stays on this device, and goes along with the next one
                    clearTimeout(later); if (!leaving) later = setTimeout(() => this.save(), 15000);
                    return null;
                }
            },

            /* ---------- the game ---------- */
            pause(to) {
                this.at = to; this.screen = 'game'; this.road = false; scrollTo({ top: 0 });
                this.play = { state: 'hello', n: 0, list: [], off: [], first: 0, missed: [], from: 0, seconds: 0, best: this.game?.found ?? null };
            },
            deal() { Object.assign(this.play, { state: 'ask', n: 0, list: rounds(cfg.game.pool, hardIdeas(steps, this.tries), cfg.game.rounds), off: [], first: 0, missed: [], from: Date.now() }); },
            /** Two lines that do not fit together: either of them is a right answer. */
            hits(i) { return i === this.piece.bad || (this.piece.also ?? []).includes(i); },
            get piece() { return this.play?.list[this.play.n]; },
            tap(i, el) {
                const p = this.play;
                if (p.state !== 'ask' || p.off.includes(i)) return;
                if (!this.hits(i)) { p.off.push(i); el.classList.remove('is-no'); el.getBoundingClientRect(); el.classList.add('is-no'); return; }
                if (p.off.length) p.missed.push(this.piece.idea); else p.first++;
                p.state = 'right';
                this.$nextTick(() => refs.onward?.focus({ preventScroll: true }));
            },
            onward() {
                const p = this.play;
                if (p.n + 1 < p.list.length) { p.n++; p.off = []; p.state = 'ask'; return; }
                p.seconds = Math.round((Date.now() - p.from) / 1000); p.state = 'end';
                if (!this.game || p.first >= this.game.found) this.game = { found: p.first, of: p.list.length, seconds: p.seconds, missed: [...new Set(p.missed)] };
                this.save();
                if (p.first === p.list.length) this.$nextTick(() => cheer(refs.score));
            },
            leave() { this.play = null; if (this.last) this.finish(false); else this.open(this.at); },

            /* ---------- the end ---------- */
            async finish(fresh) {
                this.screen = 'end'; this.road = false; this.hint = null; this.pane = 'code';
                this.$nextTick(() => { scrollTo({ top: 0 }); if (fresh) setTimeout(() => cheer(refs.done), 300); });
                const r = await this.save();
                if (r?.back?.length) this.back = r.back;
                if (fresh) this.finished = true;
            },
            get kinds() { return [...new Set(read(this.code).els.map((e) => e.tag))].filter((t) => !['html', 'head', 'meta', 'body'].includes(t)); },
            get rows() { return this.code.split('\n').filter((l) => l.trim()).length; },
            get hard() { const h = hardIdeas(steps, this.tries, this.game?.missed ?? []); return Object.keys(h).sort((a, b) => h[b] - h[a]).slice(0, 3).map((idea) => ({ name: cfg.ideas[idea], n: steps.findIndex((s) => s.idea === idea) })); },
            dress(on) { this.styled = on; send({ look: on ? cfg.look : null }); },
            download() {
                const a = document.createElement('a');
                a.href = URL.createObjectURL(new Blob([this.code], { type: 'text/html' })); a.download = cfg.file; a.click();
                setTimeout(() => URL.revokeObjectURL(a.href), 4000);
            },
            restart() { this.dress(false); this.round++; this.done = []; this.code = cfg.start; this.tries = {}; this.at = 0; this.game = null; this.back = []; this.open(0); this.save(); },
        };
    };
}
