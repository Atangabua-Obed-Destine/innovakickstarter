/* What a workshop with permissions does with the code. Beside the policy stands every file with its doors, for the person
   it is about: they open and shut while it is typed. A door that is tapped sends the request, and shows what AWS answers
   and how every statement was compared. The reasons are in doors.js. The rest is workshop.js. */
import { calm } from '../../landing/stage.js';
import { read, paint, tidy, tokens, inside, append, faultSays } from './policy.js';
import { look, next, plan, grid, asker, request, answer, compare, because, spelled, allowed, named, tells, part, home } from './doors.js';
import { talks } from './talk.js';

const lineAt = (code, at) => code.slice(0, at).split('\n').length;
const text = (lines) => [].concat(lines).join('\n');
/** What is only missing because somebody is still writing. */
const LATER = ['open', 'missing', 'blank', 'empty', 'condition', 'nokeyin'];
const writing = (f, cur) => LATER.includes(f.kind) || (f.kind === 'trailing' && f.line >= cur - 1 && f.line <= cur);
const VERB = { open: 'opens', save: 'saves', delete: 'deletes', list: 'asks for the list of files' };

export function onPolicy(cfg, { small }) {
    let refs = {}, texts = {}, side = null, seen = null, good = null, waiting = 0, timer = 0, tried = [];
    const { world: w, steps } = cfg, first = () => ({ policy: cfg.docs.policy });
    const docs = () => { const t = side ?? texts; return { policy: t.policy === undefined ? null : read(t.policy, 'person'), bucket: t.bucket === undefined ? null : read(t.bucket, 'bucket') }; };

    return talks(cfg, {
        doors: [], reply: null, picked: null, person: w.person, signed: false, words: '', also: '', fault: null, half: 0, stale: false, cur: 1, inView: false, grown: [], quick: false, old: false, touch: matchMedia('(pointer: coarse)').matches,

        ready(r, mine) {
            refs = r;
            try { texts = { ...first(), ...JSON.parse(mine?.code || '{}') }; } catch { texts = first(); }
            addEventListener('scroll', () => this.moved(), { passive: true });
            this.resume();
        },
        start() { this.begin(); },
        clear() { texts = first(); this.grown = []; },
        fresh() {
            this.old = this.screen === 'step' && !this.extra && this.isDone(this.at);
            this.quiet(this.old); if (!this.extra) side = null;
            tried = []; good = null; this.picked = this.s.pick ?? null; this.reply = null; this.person = this.screen === 'step' ? this.s.who ?? w.person : w.person; this.signed = this.quick = false;
            this.fault = null; this.half = 0; this.cur = this.here || 1;
            if (this.screen === 'end') { seen = { docs: docs(), done: [] }; this.stale = false; this.show(); }
        },
        pack() { return JSON.stringify(texts); },
        lines(code) { return this.writes ? [''] : paint(code); }, neatly(code) { return tidy(code, this.s.doc); }, colour: (code) => paint(code).join('\n'),
        marked() { return !this.old && this.code === this.begun; },
        row(n) { return this.s.kind === 'line' && this.cur === n ? ' is-run' : this.s.go && this.here === n && this.code === this.begun ? ' is-go' : ''; },

        /* ---------- while they type ---------- */
        see() {
            return look(this.s, this.code, { w, docs: docs(), steps, before: this.extra || this.writes ? [] : steps.slice(0, this.at).filter((s) => this.done.includes(s.key)), tried, line: this.cur, said: this.said, over: this.old });
        },
        live(now) {
            if (this.screen !== 'step') return;
            seen = now;
            if (this.writes) texts.message = this.code; else if (!this.old || !now.mine.fault) (side ?? texts)[this.s.doc ?? 'policy'] = this.code; // looking back, only what is complete is kept
            const f = now.mine?.fault ?? null, told = this.fault;
            this.stale = !!f;
            if (!f) good = now.docs;
            // Half a line is not a mistake yet: the message comes when they stop typing, go to another line, or ask.
            clearTimeout(waiting);
            this.fault = null; this.half = f?.line ?? 0;
            const tell = () => { this.fault = { line: f.line, say: faultSays(f) }; };
            if (f && (this.bad || (f.line < this.cur - 1 && !writing(f, this.cur)) || (told && told.line === f.line && told.say === faultSays(f)))) tell();
            else if (f && f.kind !== 'trailing') waiting = setTimeout(tell, writing(f, this.cur) ? 6000 : 2500);
            this.show();
            clearTimeout(timer); timer = setTimeout(() => this.store(), 300);
        },
        /** The doors, the answer to the request, and the policy in words. */
        show() {
            const now = this.stale ? good : seen?.docs;
            if (!now) { this.doors = []; this.reply = null; this.words = this.also = ''; return; }
            const all = this.quick ? { bucket: null, policy: read(append(now.policy.text, text(cfg.end.quick)).code, 'person') } : now, at = this.screen === 'end' ? steps.length : this.at;
            this.doors = grid(this.person, this.signed, all, w, plan(this.s, steps, w), w.files.filter((f) => !f.from || this.extra || at >= steps.findIndex((s) => s.key === f.from)));
            // what the step asks for is asked at once, so that the reasons change while it is typed
            if (!this.picked && !this.s.kind && this.screen === 'step') this.picked = this.wanted[0] ?? null;
            this.reply = this.picked ? this.asks(this.picked, all) : null;
            const mine = seen?.mine, x = mine?.doc && mine.all.find((s) => s.line <= this.cur && s.end >= this.cur);
            this.words = x ? tells(x.s, w, this.s.doc ?? 'policy', asker(this.s, w)) : ''; this.also = mine?.doc ? part(mine, this.cur, w) : '';
            this.$nextTick(() => this.moved());
        },
        /** One request, and what became of it. */
        asks(text, all) {
            const q = request(text, w, w.person), a = answer(q, all, w), short = ({ x: { s } }) => [s.Action ?? s.NotAction, s.Resource ?? s.NotResource].map((v) => [].concat(v).map((p) => String(p).replace(`${home(w)}/`, '').replace(/^arn:aws:s3:::/, '')).join(', ')), rows = compare(q, all, w).map((r, i) => ({ ...r, x: null, i, says: short(r) }));
            return { text, q, open: a.decision === 'allowed', stop: a.decision === 'explicit_deny', says: a.text, who: named(q, w), does: VERB[q.what] ?? q.action, why: because(q, all, w), rows, asked: { who: this.s.doc === 'bucket' || rows.some((r) => r.on === 'bucket' && r.all), action: true, resource: true, condition: rows.some((r) => r.condition !== null) } };
        },
        /** The doors this step is about, and that are not right yet. */
        get wanted() { return this.s.goals.flatMap((g, i) => (this.goals[i] ? [] : [].concat(g.open ?? g.deny ?? []))).map((t) => spelled(request(t, w, asker(this.s, w)), w.person)); },
        isWanted(text) { return !this.s.kind && !this.old && this.screen === 'step' && this.wanted.includes(text); },
        /** From here on, the page shows how AWS compares. Before, the fellow does it by hand. */
        get compares() { return !!this.extra || this.screen === 'end' || this.done.includes(w.compare) || (this.ok && this.s.key === w.compare); },

        /* ---------- the doors ---------- */
        knock(door, el) {
            this.picked = door;
            if (!tried.includes(door)) tried.push(door);
            if (this.screen === 'step') this.draw(); else this.show();
            if (el) this.$nextTick(() => {
                const now = refs.reply, box = now?.closest('.ws__roll'), behavior = calm ? 'auto' : 'smooth';
                if (!now) return;
                if (small.matches) { now.scrollIntoView({ block: 'nearest', behavior }); return; }
                // the answer comes into view, as far as the door that was tapped stays there too
                const y = (e) => e.getBoundingClientRect().top - box.getBoundingClientRect().top + box.scrollTop, top = Math.min(y(now) + now.offsetHeight + 14 - box.clientHeight, y(el.closest('tr')) - 6);
                if (top > box.scrollTop) box.scrollTo({ top, behavior });
            });
        },
        /** Another person asks, or signs in in another way: the same door again. */
        be(person, signed = this.signed) {
            this.person = person; this.signed = signed;
            if (this.picked && this.s.kind !== 'doors') { const q = request(this.picked, w, w.person); this.picked = spelled({ ...q, who: person, code: signed }, w.person); } else if (this.s.kind === 'doors') this.picked = null;
            this.show();
        },
        get persons() { return (this.screen === 'end' ? [w.person, w.admin] : this.s.persons ?? [this.s.who ?? w.person]).map((k) => ({ key: k, name: w.persons[k].name })); },
        /** Whose policy stands in the editor, and through whose eyes the doors are seen. */
        get owner() { return w.persons[asker(this.s, w)].name; },
        get seenAs() { return w.persons[this.person].name; },
        get signs() { return this.screen === 'end' || !!this.s.sign; },
        get count() { const all = this.doors.flatMap((r) => r.cells); return { all: all.length, open: all.filter((c) => c.state === 'open').length, much: all.filter((c) => c.much).length }; },
        says: (c) => ({ open: 'open', shut: 'shut', stop: 'shut by a Deny' })[c.state] + (c.much ? ', and it should not be' : ''),
        /** What the check found is shown with the request it is about. */
        checked({ q, hint }) {
            const f = seen.mine?.fault;
            if (f) this.fault = { line: f.line, say: faultSays(f) };
            if (q && hint) { this.person = q.who; this.signed = q.code; this.picked = spelled(q, w.person); this.show(); }
        },
        get jump() { return this.writes ? '' : this.fault ? `Line ${this.fault.line} is not right yet` : this.count.much ? `${this.count.much} ${this.count.much === 1 ? 'door' : 'doors'} too many` : `${this.count.open} of ${this.count.all} doors open`; },
        moved() { if (small.matches && refs.answer) this.inView = refs.answer.getBoundingClientRect().top < refs.foot.getBoundingClientRect().top + (refs.foot.querySelector('.ws__jump')?.offsetHeight ?? 0) - 100; },
        toAnswer() { document.activeElement?.blur(); this.$nextTick(() => refs.answer.scrollIntoView({ block: 'start', behavior: calm ? 'auto' : 'smooth' })); },

        /* ---------- the editor ---------- */
        point() {
            const n = lineAt(this.code, refs.ed.selectionStart);
            if (n === this.cur) return;
            this.cur = n;
            if (this.s.kind === 'line') { this.hint = null; this.bad = 0; this.draw(); return; }
            const f = seen?.mine?.fault;
            if (f && !this.fault && f.line !== n && f.line !== n - 1 && !writing(f, n)) this.fault = { line: f.line, say: faultSays(f) };
            this.show();
        },
        away() { this.typing = false; },
        wrote(e) {
            const el = e.target;
            if (this.s.kind && !this.writes) { const c = Math.min(el.selectionStart, this.code.length); el.value = this.code; el.setSelectionRange(c, c); return; } // a step to read, not to write
            const fixed = this.writes ? el.value : el.value.replace(/[\u201c\u201d\u201e\u00ab\u00bb]/g, '"').replace(/[\u2018\u2019\u201a]/g, "'").replace(/\u00a0/g, ' ');
            if (fixed !== el.value) { const c = el.selectionStart; el.value = fixed; el.setSelectionRange(c, c); }
            this.bad = 0; this.told = '';
            if (!this.writes) {
                // a closing bracket on a line of its own goes back to where it belongs
                const at = el.selectionStart, from = el.value.lastIndexOf('\n', at - 1) + 1;
                if (e.inputType === 'insertText' && /^\s+[}\]]$/.test(el.value.slice(from, at))) {
                    const row = tidy(el.value.slice(0, at)).split('\n').at(-1);
                    if (row.length !== at - from) { el.value = el.value.slice(0, from) + row + el.value.slice(at); el.setSelectionRange(from + row.length, from + row.length); }
                }
                this.cur = lineAt(el.value, el.selectionStart);
            }
            this.code = el.value;
        },
        /** A new line stands as far in as the one before. After an open bracket the closing one is written too, when it is missing. */
        enter(e) {
            const el = e.target, at = el.selectionStart, row = el.value.slice(el.value.lastIndexOf('\n', at - 1) + 1, at), indent = /^\s*/.exec(row)[0], opened = /([{[])\s*$/.exec(row)?.[1];
            e.preventDefault();
            if (!opened) { this.type(`\n${indent}`); return; }
            const shut = { '{': '}', '[': ']' }[opened];
            if (new RegExp(`^[^\\S\\n]*\\${shut}`).test(el.value.slice(el.selectionEnd))) this.type(`\n${indent}  \n${indent}`, indent.length + 1);
            else if (this.lacks(el.value)) this.type(`\n${indent}  \n${indent}${shut}`, indent.length + 2);
            else this.type(`\n${indent}  `);
        },
        lacks: (text) => { const ts = tokens(text), n = (a) => ts.filter((t) => t.t === a).length; return n('{') > n('}') || n('[') > n(']'); },
        /** A part of a statement, or a value nobody types from a screen, tapped: with the quotes and the comma that belong to it. */
        put(word, key) {
            const el = refs.ed, all = el.value, at = el.selectionStart, end = el.selectionEnd, { quote } = inside(all, at);
            if (!key && quote) { this.type(word); return; }
            const before = tokens(all.slice(0, at)).at(-1), after = tokens(all.slice(end))[0], comma = before && !['{', '[', ',', ':'].includes(before.t), more = after && !['}', ']', ',', ':'].includes(after.t);
            const body = !key ? `"${word}"` : word === 'Condition' ? `"${word}": {}` : `"${word}": ""`, gap = comma ? all.slice(before.to, at) : '';
            if (comma) el.setSelectionRange(before.to, end);
            this.type(`${comma ? `,${gap || ' '}` : ''}${body}${more ? ',' : ''}`, (key ? 1 : 0) + (more ? 1 : 0));
        },
        /** Marks the whole statement of the cursor, with its comma: on a phone that is hard with a finger. */
        whole() {
            const x = seen?.mine?.all.find((s) => s.line <= this.cur && s.end >= this.cur);
            if (!x) return;
            const comma = /,\s*$/.exec(this.code.slice(0, x.from)), next = /^\s*,/.exec(this.code.slice(x.to));
            refs.ed.focus({ preventScroll: true });
            refs.ed.setSelectionRange(comma ? x.from - comma[0].length : x.from, !comma && next ? x.to + next[0].length : x.to);
        },
        get inOne() { return !this.stale && !!this.words; },

        /* ---------- a step ---------- */
        onto(n) { return this.writes || this.extra ? n + 1 : next(steps, n, { w, docs: docs(), steps, tried: [], line: 0, said: null }); },
        place(n, back) {
            const s = steps[n], on = s.doc ?? 'policy', open = !this.isDone(n);
            side = null;
            if (s.kind === 'message') { const own = texts.message ?? ''; return { code: own, begun: '', here: 0, sel: null, after: () => refs.letter?.focus({ preventScroll: true }) }; }
            texts[on] ??= cfg.docs[on];
            const [key, kept] = texts.from ?? [];
            // They look back while a statement is half written: the old step shows the policy as it was, and the half one waits.
            if (!open && read(texts[on], on).fault && kept) { texts.half = [key, on, texts[on]]; texts[on] = kept; }
            if (open && texts.half) { const [k, doc, half] = texts.half; delete texts.half; if (k === s.key) { if (texts[doc] === kept) texts[doc] = half; else this.told = 'You changed the policy in an old step, so we go on with that one.'; } }
            if (open && key === s.key) return { code: texts[on], begun: kept, here: 0, sel: s.kind ? null : [texts[on].length] };
            let p = { code: texts[on], at: 0, line: 0 }, sel = null;
            if (open) {
                const has = (sid) => read(p.code, on).all.find((x) => x.sid === sid);
                if (s.add && !has(JSON.parse(text(s.add)).Sid)) p = append(p.code, text(s.add)) ?? p;
                if (s.put) { p = append(p.code) ?? p; sel = [p.at]; }
                if (s.go) { const x = has(s.go[0]), k = x?.keys[s.go[1]]; if (k) { p = { code: p.code, line: k.end }; sel = [k.to]; } }
                const mark = [].concat(s.mark ?? []).find((m) => p.code.includes(m));
                if (mark) { const at = p.code.indexOf(mark); p = { code: p.code, line: lineAt(p.code, at) }; sel = [at, at + mark.length]; }
                if (s.cut) { const x = has(s.cut); if (x) { p = { code: p.code, line: 0 }; sel = [x.from]; } }
                if (s.kind === 'line') sel = [0];
                texts.from = [s.key, p.code];
            }
            return { code: p.code, begun: p.code, here: open && (s.put || s.go || s.mark) ? p.line : 0, sel };
        },
        more(idea) {
            const x = cfg.more.find((m) => m.idea === idea), on = x.doc ?? 'policy', code = text(x.start), mark = x.mark && code.includes(x.mark) ? code.indexOf(x.mark) : -1;
            side = { [on]: code };
            this.told = ''; this.extra = { part: 'One more question', text: '', ...x };
            this.step({ code, begun: code, here: mark < 0 ? 0 : lineAt(code, mark), sel: mark < 0 ? [code.length] : [mark, mark + x.mark.length] });
        },
        hasMore(idea) { return cfg.more.some((m) => m.idea === idea); },
        didMore(idea) { return this.grown.includes(`more-${idea}`); },
        /** What the page says when it is right. What the people of the story say can depend on what is open now. */
        get fact() {
            const s = this.s, all = s.replies ?? (s.reply ? [[null, ...s.reply]] : []), r = all.find(([shut]) => !shut || (seen?.docs && !allowed(request(shut, w, w.person), seen.docs, w)));
            return { found: s.right ? this.fill(s.right) : '', tip: seen?.tip ?? null, reply: r ? { who: r[1], says: this.fill(r[2]) } : null };
        },
        context() {
            const policy = (k) => (k === 'bucket' ? 'The policy of the bucket' : `The policy of ${w.persons[this.s.who ?? w.person].name}`), t = side ?? texts;
            return `${this.writes ? `My message:\n${this.code}\n\n` : ''}${['policy', 'bucket'].filter((k) => t[k] !== undefined && !(k === 'policy' && this.s.who && w.persons[this.s.who].admin && this.extra)).map((k) => `${policy(k)}:\n${t[k]}`).join('\n\n')}${this.reply && !this.reply.open ? `\n\nAWS answers: ${this.reply.says}` : ''}\n`;
        },

        /* ---------- the end ---------- */
        mine(k) { return this.screen === 'end' && texts[k] ? paint(tidy(texts[k], k)).join('\n') : ''; },
        get letter() { return this.screen === 'end' ? texts.message ?? '' : ''; },
        /** Doors that are open for the person of the ticket: with the fellow's policy, and with the quick fix. */
        get totals() {
            const now = this.screen === 'end' && seen?.docs, n = (d) => grid(w.person, false, d, w, plan(this.s, steps, w)).flatMap((r) => r.cells), open = (all) => all.filter((c) => c.state === 'open').length;
            return now?.policy?.doc ? { all: n(now).length, mine: open(n(now)), quick: open(n({ ...now, bucket: null, policy: read(append(now.policy.text, text(cfg.end.quick)).code) })) } : { all: 0, mine: 0, quick: 0 };
        },
        compareQuick(on) { this.quick = on; this.person = w.person; this.picked = null; this.show(); },
        download() {
            const d = docs(), tests = steps.flatMap((s) => (s.kind === 'doors' ? s.goals : [])).map((g) => [].concat(g.try)[0]).filter((t, i, all) => all.indexOf(t) === i).map((t) => { const q = request(t, w, w.person), a = answer(q, d, w); return `- ${named(q, w)} ${VERB[q.what]} ${q.file ?? ''}${q.code ? ', with the code from the phone' : ''}: ${a.decision === 'allowed' ? 'works' : 'refused'}`; });
            this.keepFile(`${cfg.title}\n\nThe policy of ${w.persons[w.person].name}\n${tidy(texts.policy)}\n\n${texts.bucket ? `The policy of the bucket ${w.bucket}\n${tidy(texts.bucket, 'bucket')}\n\n` : ''}Tests\n${tests.join('\n')}\n${texts.message ? `\nThe message\n${texts.message}\n` : ''}`, 'text/plain');
        },
    });
}
