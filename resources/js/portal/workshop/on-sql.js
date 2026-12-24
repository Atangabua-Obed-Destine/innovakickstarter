/* What an SQL workshop does with the code: every query is run while it is typed, in a real database on this page. The
   answer stands below it, with how many rows were left out, what the query says in plain words, and what was found so
   far. The rest is workshop.js. */
import { calm } from '../../landing/stage.js';
import { paint, tidy, sentence, tokens } from './query.js';
import { engine, base, otherDay } from './base.js';
import { look, seed, finding, funnel, remark, twins } from './answers.js';
import { bins, strip, hours, tells, spoken } from './strip.js';

const esc = (t) => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const ADDRESS = /^\d+(\.\d+){3}$/;
const money = (n) => Number(n).toLocaleString('en-US');

export function onSql(cfg, { small }) {
    let refs = {}, world = null, codes = {}, mine = null, timer = 0, marks = { extra: [], missing: [] }, last = null, facts = {};
    const steps = cfg.steps, table = cfg.table, num = (c) => table.columns.find((x) => x.name === c)?.type === 'number';
    const line = table.strip ? bins(table) : null, piece = cfg.writing ?? 'message'; // a ticket, or a message

    return {
        loaded: 0, broken: false, words: '', flow: null, peek: false, stale: true, sheet: '', note: '', big: null, tip: null, picked: [], about: false, sent: false, grown: [], flagged: 0, inView: false,
        night: '', nightSays: '', bin: null, only: null, grouped: false, said: null, noes: [], told2: '', hours: line ? hours(table, line) : '',

        /* ---------- the database ---------- */
        ready(r, from) {
            refs = r; mine = from;
            // on a phone the answer stands below the query: a line above the button says what it is until they can see it
            addEventListener('scroll', () => this.moved(), { passive: true });
            try { codes = JSON.parse(from?.code || '{}'); } catch { codes = {}; }
            if (mine) this.screen = 'wait';
            this.load();
        },
        async load() {
            this.broken = false;
            try {
                const SQL = await engine(cfg.engine, (n) => { this.loaded = n; });
                world = { table, today: base(SQL, table, table.rows), moved: base(SQL, table, otherDay(table, 'rows')), prices: base(SQL, table, otherDay(table, 'prices')) };
                steps.forEach((s) => { facts[s.key] = finding(s, world, cfg.name); });
                this.loaded = 100;
                if (this.screen !== 'wait') return;
                if (mine) this.resume();
                if (this.screen === 'wait') this.begin();
            } catch (e) { this.broken = true; console.error(e); }
        },
        /** The first page can be read while the database comes; whoever is faster waits a moment. */
        start() { if (world) this.begin(); else { this.screen = 'wait'; if (this.broken) this.load(); } },

        clear() { codes = {}; this.grown = []; this.sent = false; },
        fresh() {
            const over = this.screen === 'step' && !this.extra && this.isDone(this.at);
            this.said = over ? this.s.verdict?.right ?? null : null; this.noes = []; this.told2 = ''; this.only = this.bin = null; this.night = '';
            this.picked = over ? twins(this.s, world) : []; this.peek = this.about = this.sent = false; this.tip = null; marks = { extra: [], missing: [] }; this.flagged = 0; last = null; this.stale = true; this.sheet = this.note = this.words = ''; this.big = this.flow = null;
        },
        pack() { return JSON.stringify(codes); },
        lines(code) { return this.s.kind === 'message' ? [''] : paint(code); }, neatly: tidy, colour: (code) => paint(code).join('\n'),
        marked() { return this.old && this.code === this.begun; }, old: false,
        onto: (n) => n + 1,
        point() {}, away() { this.typing = false; },
        get writes() { return this.s.kind === 'message'; },
        fill(text) { return text.replaceAll('{name}', cfg.name); },
        who(k) { return cfg.people[k]; },

        see() { return world ? look(this.s, this.code, { ...world, picked: this.picked, said: this.said }) : { done: [], ok: false, hint: null }; },
        live(seen) {
            if (!world || this.screen !== 'step') return;
            if (!this.extra) codes[this.s.key] = this.code;
            this.tip = seen.tip ?? null;
            if (seen.r && seen.answer) {
                last = seen; this.stale = false;
                this.words = sentence(seen.r, table) ?? '';
                this.flow = funnel(seen.r, seen.answer, world); this.grouped = !!seen.r.clauses.group;
                this.note = (seen.ok && this.s.empty) || remark(seen.r, seen.answer, world) || '';
            } else { this.stale = true; this.words = ''; }
            this.table(); this.$nextTick(() => this.moved());
            clearTimeout(timer); timer = setTimeout(() => this.store(), 300);
        },
        checked(seen) {
            marks = { extra: seen.extra ?? [], missing: seen.missing ?? [] }; this.flagged = marks.extra.length + marks.missing.length; this.peek = false; this.table();
            this.$nextTick(() => { const box = refs.sheet, row = box.querySelector('.is-extra') ?? box.querySelector('.is-sep'); if (row) box.scrollTo({ top: Math.max(0, row.offsetTop - 40), behavior: calm ? 'auto' : 'smooth' }); });
        },
        /** The answer in a few words, for the line that leads to it. */
        get jump() {
            if (this.stale || !this.flow) return '';
            const { all, fit, shown } = this.flow, many = (n) => `${n} ${n === 1 ? table.one : table.many}`;
            return this.flagged && !this.ok ? `${many(this.flagged)} marked` : this.big ? this.big.map((b) => b.value).join(', ') : shown !== null ? `${shown} ${this.grouped ? 'group' : 'row'}${shown === 1 ? '' : 's'}` : fit !== null ? `${fit} of ${many(all)} fit` : many(all);
        },
        /** The line itself makes the bar higher, so it does not count: else it would come and go. */
        moved() { if (small.matches) this.inView = refs.answer.getBoundingClientRect().top < refs.foot.getBoundingClientRect().top + (refs.foot.querySelector('.ws__jump')?.offsetHeight ?? 0) - 100; },
        toAnswer() { document.activeElement?.blur(); this.$nextTick(() => refs.answer.scrollIntoView({ block: 'start', behavior: calm ? 'auto' : 'smooth' })); },

        /* ---------- a step ---------- */
        place(n) {
            const s = steps[n], kept = codes[s.key], from = seed(s, steps, codes, world), open = kept === undefined || kept === from.code;
            this.old = open && from.old;
            return { code: open ? from.code : kept, begun: from.code, here: open ? from.here : 0, sel: s.kind === 'message' ? null : open ? [from.at, from.to] : [kept.length], after: () => { const el = refs.letter, end = from.code.indexOf('\n'); el?.focus({ preventScroll: true }); if (open && end > 0) el?.setSelectionRange(end, end); } };
        },
        /** One more question about something that was hard. */
        more(idea) {
            const x = cfg.more.find((m) => m.idea === idea);
            this.told = ''; this.old = false; this.extra = { part: 'One more question', text: '', ...x };
            this.step({ code: '', begun: '', here: 1, sel: [0] });
        },
        hasMore(idea) { return cfg.more.some((m) => m.idea === idea); },
        didMore(idea) { return this.grown.includes(`more-${idea}`); },

        wrote(e) {
            const el = e.target, fixed = this.writes ? el.value : el.value.replace(/[\u2018\u2019\u201a\u00b4]/g, "'").replace(/[\u201c\u201d\u201e]/g, '"');
            if (fixed !== el.value) { const c = el.selectionStart; el.value = fixed; el.setSelectionRange(c, c); }
            this.bad = 0; this.told = ''; this.only = null; marks = { extra: [], missing: [] }; this.flagged = 0;
            this.code = el.value;
        },
        enter(e) {
            const el = e.target, at = el.selectionStart, indent = /^[ \t]*/.exec(el.value.slice(el.value.lastIndexOf('\n', at - 1) + 1, at))[0];
            e.preventDefault(); this.type(`\n${indent}`);
        },
        /** A name of the table, tapped: with the space or the comma that belongs before it. */
        name(word) {
            const el = refs.ed, before = el.value.slice(0, el.selectionStart), all = tokens(before).filter((t) => t.k !== 'gap'), prev = all.at(-1);
            const list = prev && table.columns.some((c) => c.name === prev.low) && !all.some((t) => t.low === 'from'); // SELECT time, …
            if (list) el.setSelectionRange(before.trimEnd().length, el.selectionEnd);
            const lead = list ? ', ' : !prev || prev.v === '(' || /\s$/.test(before) ? '' : ' ';
            this.type(`${lead}${word}`);
        },
        /** A value that was found before, like an address: nobody types that from a screen, not at work either. */
        value(v) {
            const el = refs.ed, before = el.value.slice(0, el.selectionStart), prev = tokens(before).filter((t) => t.k !== 'gap').at(-1);
            const next = ['str', 'num'].includes(prev?.k); // the next one of a list
            if (next) el.setSelectionRange(before.trimEnd().length, el.selectionEnd);
            this.type(`${next ? ', ' : !prev || prev.v === '(' || /\s$/.test(before) ? '' : ' '}'${v}'`);
        },
        context() {
            if (this.writes) return `My ${piece}:\n${this.code}`;
            const a = last?.answer;
            return `The table ${table.name} has the columns ${table.columns.map((c) => c.name).join(', ')}.\n\nMy query:\n${this.code}${a && !this.stale ? `\n\nIt gives ${a.rows.length === 1 ? '1 row' : `${a.rows.length} rows`}.` : ''}`;
        },

        /* ---------- the answer ---------- */
        /** Drawn as one piece of text: a table with 46 rows has to follow every letter, on a small phone too. */
        table() {
            const { r, answer } = last ?? {};
            this.big = null;
            if (!answer) { this.sheet = ''; return; }
            if (line) this.atNight(r, answer);
            if (r.aggregate && !r.clauses.group && answer.rows.length === 1) this.big = answer.columns.map((c, i) => ({ name: c, value: answer.rows[0].cells[i] === null ? 'NULL' : String(answer.rows[0].cells[i]), says: answer.rows[0].cells[i] >= 10000 ? money(answer.rows[0].cells[i]) : '' }));
            if (this.big && !this.flow) { this.sheet = ''; return; }
            const all = !!this.big || (this.peek && this.behind), names = !all ? answer.columns : r.plain ? this.asked(answer) : table.columns.map((c) => c.name);
            const tag = (v, c) => { const x = (table.tags ?? []).find((y) => y.col === c && y.is === v && (!y.after || this.reached(y.after))); return x ? `<small class="ws__tag${x.kind ? ` is-${x.kind}` : ''}">${esc(x.says)}</small>` : ''; };
            const cell = (v, c) => `<td class="${num(c) || typeof v === 'number' ? 'is-num' : ADDRESS.test(v) ? 'is-ip' : ''}">${v === null ? '<i>NULL</i>' : esc(v)}${tag(v, c)}</td>`;
            const sort = r.order[0]?.col, head = names.map((c, i) => { const n = !all && typeof answer.rows[0]?.cells[i] === 'number', low = c.toLowerCase(), used = r.uses.includes(low), by = r.plain && sort === low; return `<th class="${num(low) || n ? 'is-num ' : ''}${used ? 'is-used' : ''}" scope="col">${esc(c)}${by ? `<span aria-label="${r.order[0].desc ? 'largest first' : 'smallest first'}"> ${r.order[0].desc ? '↓' : '↑'}</span>` : ''}</th>`; }).join('');
            const of = (id) => { const row = world.today.row(id); return names.map((c) => cell(row[c.toLowerCase()] ?? null, c.toLowerCase())).join(''); };
            const taps = r.plain && !all && this.s.goals.some((g) => g.pair || g.tap), key = this.groupsBy(r, answer);
            let body;
            if (all) { const fit = new Set(r.plain ? answer.rows.map((x) => x.id) : this.flow.ids), ids = r.plain ? table.rows.map((x) => x[0]) : this.flow.ids; body = ids.map((id) => `<tr class="${fit.has(id) ? '' : 'is-out'}">${of(id)}</tr>`).join(''); }
            else body = answer.rows.map((x) => `<tr${taps ? ` data-id="${x.id}" tabindex="0" role="button" aria-pressed="${this.picked.includes(x.id)}"` : key ? ` data-key="${esc(x.cells[key.i])}" tabindex="0" role="button" aria-pressed="${this.only === String(x.cells[key.i])}"` : ''} class="${marks.extra.includes(x.id) ? 'is-extra' : ''}${this.picked.includes(x.id) || (key && this.only === String(x.cells[key.i])) ? ' is-picked' : ''}">${x.cells.map((v, i) => cell(v, answer.columns[i].toLowerCase())).join('')}</tr>`).join('');
            if (!all && r.plain && marks.missing.length) body += `<tr class="is-sep"><td colspan="${names.length}">${marks.missing.length === 1 ? `This ${table.one} is missing` : `These ${table.many} are missing`}</td></tr>${marks.missing.slice(0, 5).map((id) => `<tr class="is-missing">${of(id)}</tr>`).join('')}${marks.missing.length > 5 ? `<tr class="is-sep"><td colspan="${names.length}">and ${marks.missing.length - 5} more</td></tr>` : ''}`;
            this.sheet = `<table><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table>`;
        },
        asked(answer) { const known = table.columns.map((c) => c.name), has = answer.columns.filter((c) => known.includes(c.toLowerCase())); return has.length ? has : known; },
        look(on) { this.peek = on; this.table(); },
        /** Were sales left out, so that there is something to look at? */
        get behind() { return !this.stale && !!this.flow && !!last?.r.plain && last.answer.rows.length < this.flow.all; },
        /** The line between a number and the rows it was made of. */
        get under() { const n = this.flow?.ids.length; return !n ? `No ${table.one} fits, so there is nothing behind this number.` : n === 1 ? `The one ${table.one} behind this number` : `The ${n} ${table.many} behind this number`; },
        pickRow(e) {
            const tr = e.target.closest?.('tr[data-id], tr[data-key]');
            if (!tr) return;
            if (tr.dataset.key !== undefined) { const k = tr.dataset.key; this.only = this.only === k ? null : k; this.table(); if (e.type === 'keydown') this.$nextTick(() => refs.sheet.querySelector(`[data-key="${CSS.escape(k)}"]`)?.focus()); return; }
            const id = Number(tr.dataset.id), most = this.s.goals.some((g) => g.tap) ? 1 : 2;
            this.picked = this.picked.includes(id) ? this.picked.filter((x) => x !== id) : [...this.picked, id].slice(-most);
            this.draw();
            if (e.type === 'keydown') this.$nextTick(() => refs.sheet.querySelector(`[data-id="${id}"]`)?.focus());
        },
        tells(col) { return table.columns.find((c) => c.name === col)?.says; },

        /** The line of time: a group that is tapped shows when its rows came. */
        groupsBy(r, answer) { const i = line && r.groups.length === 1 ? answer.columns.findIndex((c) => c.toLowerCase() === r.groups[0]) : -1; return i < 0 ? null : { i, col: r.groups[0] }; },
        atNight(r, answer) {
            const key = this.only !== null && this.groupsBy(r, answer), ids = !this.flow ? null : r.plain ? answer.rows.map((x) => x.id) : this.flow.ids.filter((id) => !key || String(world.today.row(id)[key.col]) === this.only);
            const lit = ids && (r.clauses.where || ids.length < table.rows.length) ? new Set(ids) : null;
            this.night = strip(table, line, lit); this.nightSays = spoken(table, line, lit);
        },
        atBin(e) { const i = e.target.closest?.('[data-bin]')?.dataset.bin; this.bin = i === undefined ? null : tells(table, line[i]); },

        /* ---------- the verdict: what the rows mean ---------- */
        /** The query is right, and now it has to be said what it shows. */
        get judges() { const v = this.goals.findIndex((x, i) => this.s.goals[i]?.verdict); return v >= 0 && !this.goals[v] && this.goals.every((x, i) => x || i === v); },
        rules(i) {
            const { right, options } = this.s.verdict, k = this.s.key;
            if (i === right) { this.said = i; this.told2 = ''; } else { this.noes.push(i); this.told2 = options[i][1]; this.tries[k] = { wrong: this.wrong + 1, shown: this.tries[k]?.shown ?? false }; }
            this.hint = null; this.draw();
        },
        reached(k) { return this.done.includes(k) || (this.ok && !this.extra && this.s.key === k); },
        /** The questions of the case, and which of them are answered. */
        get board() { return (cfg.board ?? []).map((b) => ({ ...b, ok: this.reached(b.step), n: steps.findIndex((s) => s.key === b.step) })); },

        /* ---------- what was found, and the message ---------- */
        /** How much of the case is still open: it goes down in the moment a mistake is found. */
        get left() { return steps.reduce((left, s) => s.left !== undefined && this.reached(s.key) ? s.left : left, cfg.case?.sum ?? 0); },
        get fact() { return this.extra ? null : facts[this.s.key]; },
        get known() { return this.loaded < 100 ? [] : steps.map((s, n) => ({ key: s.key, n, text: facts[s.key]?.found })).filter((x) => x.text && this.done.includes(x.key)); },
        /** Goals can tick while somebody is still writing a sentence, so a message goes only when they send it. */
        sends() {
            if (!this.writes || this.sent) return false;
            this.sent = true; this.away(); refs.letter.blur();
            this.$nextTick(() => refs.says.scrollIntoView({ block: 'nearest' }));
            return true;
        },

        /* ---------- the end ---------- */
        get letter() { return this.screen === 'end' ? codes.message ?? '' : ''; },
        first(k) { return this.screen === 'end' && codes[k] ? paint(tidy(codes[k])).join('\n') : ''; },
        download() {
            const parts = steps.filter((s) => s.kind !== 'message' && codes[s.key]).map((s) => `-- ${steps.indexOf(s) + 1}. ${s.name}\n${facts[s.key]?.found ? `-- ${facts[s.key].found}\n` : ''}${tidy(codes[s.key]).trim().replace(/;*$/, ';')}\n`);
            this.keepFile(`-- ${cfg.title}\n\n${parts.join('\n')}${codes.message ? `\n/* The ${piece}\n${codes.message.replaceAll('*/', '* /')}\n*/\n` : ''}`, 'text/plain');
        },
    };
}
