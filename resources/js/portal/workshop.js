/* A guided workshop: one small change at a time, what it makes live beside the code, a hint that fits the mistake, and a
   short game on the way. The page is fellow/curriculum/workshop.blade.php; the steps are data (WorkshopService). Here is
   what every workshop has in common; what a language does with the code is in workshop/on-html.js, on-sql.js,
   on-python.js and on-policy.js, and a page only loads the one it needs (resources/js/workshop/). */
import { calm } from '../landing/stage.js';
import { rounds, hardIdeas } from './workshop/checks.js';

const small = matchMedia('(max-width: 899px)');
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
const away = ['hello', 'wait']; // screens on which nothing is written yet

/** @param {function(Object, Object): Object} on what this language does with the code */
export function workshop({ keep, token, cheer, on }) {
    return (cfg) => {
        let refs = {}, later = 0, saved = '', undo = [];
        const steps = cfg.steps, key = (n) => steps[n]?.key;
        const mine = newest(cfg.run, (() => { try { return JSON.parse(keep.get(cfg.keep) || 'null'); } catch { return null; } })());

        const core = {
            cfg, steps, screen: 'hello', at: 0, done: mine?.done ?? [], round: mine?.round ?? 1, code: '', begun: '', tries: { ...(mine?.tries ?? {}) }, game: mine?.game ?? null, finished: !!(mine?.finished || cfg.run?.finished),
            goals: [], ok: false, hint: null, same: 0, told: '', shown: false, here: 0, bad: 0, ink: '', typing: false, road: false, help: false, back: [], lost: false, free: false, extra: null,
            play: null, tagged,

            init() {
                refs = this.$refs; // kept here: a button of the game is gone by the time the next step looks for the editor
                this.at = Math.max(0, steps.findIndex((s) => s.key === mine?.at));
                this.ready(refs, mine);
                this.$watch('code', () => this.draw());
                addEventListener('pagehide', () => { if (!away.includes(this.screen)) this.save(true); });
                addEventListener('online', () => this.save());
                // The bar with the button stays above the keyboard of a phone.
                const v = window.visualViewport, root = this.$root;
                const lift = () => root.style.setProperty('--kb', `${Math.max(0, Math.round(innerHeight - v.height - v.offsetTop))}px`);
                v?.addEventListener('resize', lift); v?.addEventListener('scroll', lift);
                // … and never covers the end of the page: a hint makes it higher.
                if (window.ResizeObserver) new ResizeObserver(() => { root.style.setProperty('--foot', `${refs.foot.offsetHeight}px`); this.moved?.(); }).observe(refs.foot);
                document.addEventListener('selectionchange', () => { if (document.activeElement === refs.ed) this.point(); });
            },
            /** Where they were: a step, or the end. A new fellow sees the first page. */
            resume() { if (mine && this.done.length === steps.length) this.finish(false); else if (mine?.code) this.open(this.at, true); this.draw(); },
            get s() { return this.extra ?? steps[this.at]; },
            get parts() { const out = []; steps.forEach((s, n) => { if (out.at(-1)?.name !== s.part) out.push({ name: s.part, steps: [] }); out.at(-1).steps.push({ ...s, n }); }); return out; },
            isDone(n) { return this.done.includes(key(n)); },
            get finishes() { return this.done.length + (this.isDone(this.at) ? 0 : 1) >= steps.length; },
            get last() { return this.done.length === steps.length; },

            /* ---------- going through the steps ---------- */
            begin() { this.open(this.at); this.save(); },
            /** @param {boolean} back the fellow returns: nothing is written into their code */
            open(n, back = false) { this.extra = null; this.at = n; this.step(this.place(n, back)); },
            /** @param {{code: string, begun: string, here: number, sel: ?number[], after: ?function}} p what stands in the editor, the line to write on, and what is marked */
            step(p) {
                Object.assign(this, { screen: 'step', road: false, help: false, hint: null, same: 0, bad: 0, shown: false, here: p.here, begun: p.begun, code: p.code });
                undo = []; this.fresh(); this.draw();
                this.$nextTick(() => {
                    refs.task?.scrollTo({ top: 0 });
                    if (small.matches) { scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' }); return; }
                    if (p.sel) this.caret(...p.sel); else p.after?.();
                });
            },
            caret(at, to = at) { const el = refs.ed; el.focus({ preventScroll: true }); el.setSelectionRange(at, to); this.reveal(this.code.slice(0, at).split('\n').length); },
            reveal(line) {
                const row = refs.ink?.children[line - 1], box = refs.scroll;
                if (!row) return;
                if (small.matches) { row.scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' }); return; }
                const top = row.offsetTop, y = box.scrollTop;
                if (top < y + 20 || top > y + box.clientHeight - 60) box.scrollTo({ top: Math.max(0, top - box.clientHeight / 2), behavior: calm ? 'auto' : 'smooth' });
            },

            /* ---------- while they type ---------- */
            draw() {
                const seen = this.see();
                this.goals = seen.done; this.ok = seen.ok;
                if (this.ok) { this.hint = null; this.bad = 0; }
                this.ink = this.lines(this.code).map((html, i) => `<div class="ln${this.bad === i + 1 ? ' is-bad' : ''}${this.row?.(i + 1) ?? ''}${this.here !== i + 1 ? '' : !html.trim() ? ' is-here' : this.marked(html) ? ' is-here is-old' : ''}">${html}</div>`).join('');
                this.live(seen);
            },
            colour(code) { return this.lines(code).join('\n'); },
            type(text, back = 0) {
                const el = refs.ed;
                el.focus({ preventScroll: true });
                // execCommand keeps Ctrl+Z working; not every phone has it
                if (!document.execCommand?.('insertText', false, text)) { el.setRangeText(text, el.selectionStart, el.selectionEnd, 'end'); el.dispatchEvent(new Event('input')); }
                if (back) el.setSelectionRange(el.selectionStart - back, el.selectionStart - back);
            },
            neat() { const next = this.neatly(this.code); if (next !== this.code) this.code = next; this.told = 'Tidy: every line stands where it belongs.'; this.bad = 0; this.draw(); },
            again() { if (this.code === this.begun) return; undo = [this.code]; this.code = this.begun; this.hint = null; this.bad = 0; this.told = 'This step is as it was when you opened it.'; },
            get changed() { return this.code !== this.begun || undo.length > 0; },
            undo() { if (undo.length) { this.code = undo.pop(); this.told = ''; } },
            get canUndo() { return this.told !== '' && undo.length > 0; },

            /* ---------- the one button ---------- */
            go() {
                if (this.screen !== 'step') return;
                if (!this.ok) { this.check(); return; }
                if (this.sends?.()) return;
                if (this.extra) { this.grown.push(this.extra.key); this.extra = null; this.finish(false); return; }
                const n = this.at, k = key(n), was = this.done.length;
                if (!this.done.includes(k)) this.done.push(k);
                const to = this.onto(n), over = steps.slice(n + 1, to).filter((s) => !this.done.includes(s.key));
                over.forEach((s) => this.done.push(s.key));
                this.away();
                if (was < this.done.length && this.done.length === steps.length) { this.finish(true); return; }
                const stop = steps.slice(n, to).some((s) => s.game) && was < this.done.length && !this.game;
                // back from looking at an old step: on to the first one that is open
                const target = was === this.done.length ? Math.max(steps.findIndex((s) => !this.done.includes(s.key)), 0) : (to < steps.length ? to : steps.findIndex((s) => !this.done.includes(s.key)));
                if (this.last) { this.finish(false); return; }
                this.at = target; this.save();
                const all = over.map((s) => `"${s.name}"`), names = [all.slice(0, -1).join(', '), all.at(-1)].filter(Boolean).join(' and ');
                this.told = over.length ? `You had already written ${over.length === 1 ? `the next step: ${names}` : over.length < 5 ? `the next steps: ${names}` : `the next ${over.length} steps`}. We go on here.` : '';
                if (stop) { this.pause(target); return; }
                this.open(target);
            },
            check() {
                const seen = this.see(), { hint, done } = seen, k = this.s.key;
                if (seen.ok) { this.draw(); return; }
                this.same = this.hint?.key === hint.key ? this.same + 1 : 1;
                this.hint = hint; this.goals = done; this.told = '';
                this.tries[k] = { wrong: (this.tries[k]?.wrong ?? 0) + 1, shown: this.tries[k]?.shown ?? false };
                this.bad = hint.line ?? 0;
                this.draw(); this.checked?.(seen);
                if (hint.line) this.$nextTick(() => this.reveal(hint.line));
                const el = refs.says; el.classList.remove('is-no'); el.getBoundingClientRect(); el.classList.add('is-no');
                if (this.wrong >= 2) this.save();
            },
            get wrong() { return this.tries[this.s.key]?.wrong ?? 0; },
            reveals() { this.shown = true; const k = this.s.key; this.tries[k] = { wrong: this.wrong, shown: true }; this.save(); },
            /** For the mentor: the step, what the fellow has written, and what was said about it. */
            question(ask) {
                const plain = (html) => new DOMParser().parseFromString(html, 'text/html').body.textContent;
                return `I'm in the workshop "${cfg.title}", ${this.extra ? 'at one more question' : `step ${this.at + 1}`}: ${this.s.name}. The task: ${plain(this.s.task)}\n\n${this.context()}\n${this.hint ? `\nThe page says: ${this.hint.say.replaceAll('`', '')}\n` : ''}\n${ask}`;
            },

            /* ---------- keeping it ---------- */
            state() { return { round: this.round, at: key(this.at), done: [...this.done], code: this.pack(), tries: JSON.parse(JSON.stringify(this.tries)), game: this.game ? { ...this.game } : null }; },
            store() { if (!away.includes(this.screen)) keep.set(cfg.keep, JSON.stringify({ ...this.state(), t: Date.now() })); },
            async save(leaving = false) {
                if (away.includes(this.screen)) return null;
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
            /** A round about something that comes later waits until that step is done. */
            deal() { const pool = cfg.game.pool.filter((p) => !p.after || this.done.includes(p.after)); Object.assign(this.play, { state: 'ask', n: 0, list: rounds(pool, hardIdeas(steps, this.tries), cfg.game.rounds), off: [], first: 0, missed: [], from: Date.now() }); },
            /** Two lines that do not fit together: either of them is a right answer. */
            hits(i) { return i === this.piece.bad || (this.piece.also ?? []).includes(i); },
            /** The ideas to look out for, inside a sentence. */
            get lookOut() { return [...new Set(this.play?.missed ?? [])].map((k) => cfg.ideas[k].replace(/^[A-Z](?=[a-z])/, (c) => c.toLowerCase())).join(', '); },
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
                this.screen = 'end'; this.road = false; this.hint = null; this.fresh();
                this.$nextTick(() => { scrollTo({ top: 0 }); if (fresh) setTimeout(() => cheer(refs.done), 300); });
                const r = await this.save();
                if (r?.back?.length) this.back = r.back;
                if (fresh) this.finished = true;
            },
            get hard() { const h = hardIdeas(steps, this.tries, this.game?.missed ?? []); return Object.keys(h).sort((a, b) => h[b] - h[a]).slice(0, 3).map((idea) => ({ idea, name: cfg.ideas[idea], n: steps.findIndex((s) => s.idea === idea) })); },
            keepFile(text, type) {
                const a = document.createElement('a');
                a.href = URL.createObjectURL(new Blob([text], { type })); a.download = cfg.keepAs ?? cfg.file; a.click();
                setTimeout(() => URL.revokeObjectURL(a.href), 4000);
            },
            restart() { this.round++; this.done = []; this.tries = {}; this.at = 0; this.game = null; this.back = []; this.clear(); this.open(0); this.save(); },
        };
        // not spread: a getter has to stay a getter
        return Object.defineProperties(core, Object.getOwnPropertyDescriptors(on(cfg, { small })));
    };
}
