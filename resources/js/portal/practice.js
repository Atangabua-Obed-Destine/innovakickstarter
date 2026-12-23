/* The Practice Lab. One desk (terminal, SQL, Python, JavaScript, the IAM simulator) serves a challenge and a weekly case. */
import { gave } from './logic.js';

/** Getters stay alive when parts are put together (a spread would freeze them at their first value). */
const join = (...parts) => parts.reduce((o, p) => Object.defineProperties(o, Object.getOwnPropertyDescriptors(p)), {});
const last = (e) => String(e?.message || e).trim().split('\n').slice(-3).join('\n');
const names = { sql: 'SQL query', python: 'Python code', javascript: 'JavaScript code' };

/** The page of all challenges: filter them, and open the skill named in the address (#skill-sql). */
export const labs = ({ keep }) => ({ picks, key }) => ({
    show: keep.get(key) ?? 'all', n: 0, picks,
    init() { this.$nextTick(() => { const el = location.hash.startsWith('#skill-') && document.getElementById(location.hash.slice(1)); if (el) { el.open = true; el.scrollIntoView({ block: 'start' }); } }); },
    only(what) { this.show = what; keep.set(key, what); },
    has(states) { return this.show === 'all' || states.split(' ').some((s) => (this.show === 'won') === (s === 'won')); },
    other() { this.n = (this.n + 1) % this.picks; },
});

const desk = (cfg, keep) => ({
    tab: cfg.tab, code: { ...cfg.start, ...JSON.parse(keep.get(cfg.keep) ?? '{}') }, busy: false, status: '', error: '', note: '', out: null, term: null,
    /** Put the desk up: the terminal or the simulator is only built when it is looked at. */
    lay() {
        const show = (t) => this.$nextTick(() => {
            const el = this.$refs[t]?.firstElementChild;
            if (t === 'terminal' && cfg.terminal && window.IksTerminal && el && !this.term) this.term = window.IksTerminal.mount(el, cfg.terminal);
            if (t === 'iam' && cfg.iam && window.IksIam && el && !this.$refs.iam._iks) this.$refs.iam._iks = window.IksIam.mount(el, cfg.iam);
        });
        show(this.tab);
        this.$watch('tab', (t) => { this.out = null; this.error = this.note = ''; show(t); });
        // Code in the story or the task goes to the desk with one click.
        this.$root.querySelectorAll('.lesson-md pre > code').forEach((el) => {
            const lang = { js: 'javascript', javascript: 'javascript', sql: 'sql', python: 'python', py: 'python' }[/language-(\w+)/.exec(el.className)?.[1]];
            if (!lang || !cfg.start || !(lang in cfg.start)) return;
            const b = document.createElement('button');
            b.type = 'button'; b.className = 'b b--s to-desk'; b.textContent = 'Put this code on the desk';
            b.addEventListener('click', () => { this.tab = lang; this.code[lang] = `${el.textContent.trimEnd()}\n`; this.$nextTick(() => { const box = this.$refs[`edit_${lang}`]; box.closest('.desk').scrollIntoView({ behavior: 'smooth', block: 'start' }); box.focus({ preventScroll: true }); }); });
            (el.closest('.codebox') ?? el.parentElement).after(b);
        });
        let later = 0; // what was written is still there tomorrow
        this.$watch('code', (c) => { clearTimeout(later); later = setTimeout(() => keep.set(cfg.keep, JSON.stringify(c)), 400); });
    },
    get changed() { return (this.code[this.tab] ?? '') !== (cfg.start?.[this.tab] ?? ''); },
    fresh() { this.code[this.tab] = cfg.start?.[this.tab] ?? ''; this.out = null; this.error = this.note = ''; },
    /** A name from the list of tables goes where the cursor is. */
    put(text) {
        const el = this.$refs[`edit_${this.tab}`], s = el.selectionStart, before = this.code[this.tab].slice(0, s);
        const add = `${before && !/[\s(.,]$/.test(before) ? ' ' : ''}${/^[A-Za-z_]\w*$/.test(text) ? text : `"${text}"`}`;
        this.code[this.tab] = before + add + this.code[this.tab].slice(el.selectionEnd);
        this.$nextTick(() => { el.focus(); el.selectionStart = el.selectionEnd = s + add.length; });
    },
    indent(e) { const el = e.target, s = el.selectionStart; el.setRangeText('    ', s, el.selectionEnd, 'end'); el.dispatchEvent(new Event('input')); },
    /** Runs what is in the editor and shows what came out. Returns the result in the form the server compares. */
    async run() {
        const lang = this.tab, code = this.code[lang] ?? '';
        if (this.busy || !code.trim()) return null;
        this.busy = true; this.error = this.note = ''; this.out = null;
        let canonical = null;
        const onStatus = (s) => { this.status = s; };
        try {
            if (lang === 'sql') {
                const r = await window.PracticeLab.runSql(code, { tables: cfg.tables, types: cfg.types, ordered: cfg.ordered, onStatus });
                this.out = { columns: r.columns, rows: r.rows.slice(0, 100), total: r.rows.length };
                canonical = r.canonical;
                if (!r.rows.length) this.note = 'It ran, but no row fits. Check the words in WHERE: capitals and spaces count.';
            } else {
                const r = lang === 'javascript'
                    ? await window.PracticeLab.runJs(code, { setup: cfg.setup, canonUrl: cfg.canon.javascript, timeoutMs: cfg.free ? 120000 : 5000 })
                    : await window.PracticeLab.runPython(code + (cfg.free ? '\nanswer = None' : ''), { setup: cfg.setup, needsPandas: cfg.pandas, files: cfg.files, canonUrl: cfg.canon.python, onStatus });
                this.out = { text: (r.output || '').trimEnd(), value: cfg.free ? '' : r.preview || '' };
                if (/variable named answer/.test(r.error ?? '')) this.note = cfg.free ? '' : 'Your code runs. Now put your result in a variable called answer, so it can be checked.';
                else if (r.error) this.error = r.error;
                else canonical = r.canonical;
                if (!this.error && cfg.free && !this.out.text) this.note = `It ran without printing anything. Use ${lang === 'python' ? 'print()' : 'console.log()'} to see a value.`;
            }
        } catch (e) { this.error = /fetch|load|network/i.test(e?.message ?? '') ? 'That could not be loaded. Look at your connection and run it again.' : last(e); }
        this.busy = false; this.status = '';
        return this.error ? null : canonical;
    },
    explain() { this.$dispatch('mentor-ask', { message: `I ran this ${names[this.tab]} in the Practice Lab:\n${this.code[this.tab].slice(0, 700)}\n\nand got this error:\n${this.error.slice(0, 400)}\n\nWhat does it mean, and what should I check? Please give me a hint, not the fixed code.` }); },
});

export const challenge = ({ keep, post, cheer }) => (cfg) => join(cfg.desk ? desk(cfg.desk, keep) : { busy: false, error: '' }, {
    option: null, off: [], answer: '', won: cfg.won, says: null, tries: cfg.tries, hint: '', xp: 0, why: '', can: cfg.tries >= cfg.enough, lost: '',
    init() { if (cfg.desk) this.lay(); },
    pick(i) { if (!this.busy && this.says !== 'right' && !this.off.includes(i)) { this.option = i; this.says = null; } },
    async check() {
        this.lost = ''; this.says = null;
        let body, came = null;
        if (cfg.kind === 'quiz') { if (this.option === null) return; body = { option: this.option }; }
        else if (cfg.kind === 'flag') { if (!this.answer.trim()) return; body = { answer: this.answer }; }
        else { const canonical = await this.run(); if (canonical === null) return; body = { canonical }; came = gave(this.out); }
        this.busy = true;
        try {
            const r = await post(cfg.check, body);
            if (!r.ok) throw new Error(r.status === 429 ? 'Many tries in one minute. Take a breath, then look at the task again.' : '');
            const d = await r.json();
            this.says = d.correct ? 'right' : 'wrong'; this.hint = d.hint || ''; this.xp = d.xp || 0; this.can = d.can_reveal; this.came = came;
            if (d.correct) { this.won = true; this.why = d.explanation_html || this.why; } else { this.tries = d.attempts; if (cfg.kind === 'quiz') { this.off.push(this.option); this.option = null; } }
            this.$nextTick(() => { const el = this.$refs.says; el?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); if (d.correct && this.xp) cheer(el?.querySelector('.kick')); });
        } catch (e) { this.lost = e.message && !/fetch|JSON/i.test(e.message) ? e.message : 'That could not be checked. Look at your connection and try again.'; }
        this.busy = false;
    },
    came: null, enough: cfg.enough,
    get left() { return Math.max(1, cfg.enough - this.tries); },
    async reveal() { const r = await post(cfg.reveal); if (r.ok) { this.why = (await r.json()).explanation_html; this.$nextTick(() => this.$refs.why?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })); } },
    askHint() {
        const mine = cfg.desk && this.code?.[this.tab] ? `\n\nThis is my ${names[this.tab]}:\n${this.code[this.tab].slice(0, 700)}` : '';
        this.$dispatch('mentor-ask', { message: `I tried "${cfg.title}" ${this.tries || 'a few'} ${this.tries === 1 ? 'time' : 'times'} and it is not right yet.${mine}\n\nPlease give me one hint about what to look at next, not the answer.` });
    },
    /** A to F or 1 to 6 choose an option, Enter checks it. */
    keys(e) {
        if (cfg.kind !== 'quiz' || this.won || e.target.closest?.('input, textarea, dialog, .mc-panel') || e.ctrlKey || e.metaKey || e.altKey) return;
        const k = 'abcdef'.indexOf(e.key.toLowerCase()), i = k >= 0 ? k : '123456'.indexOf(e.key);
        if (e.key.length === 1 && i >= 0 && i < cfg.options) { e.preventDefault(); this.pick(i); }
        if (e.key === 'Enter' && !e.target.closest?.('button, a')) { e.preventDefault(); this.check(); }
    },
});

export const detective = ({ keep, post, cheer }) => (cfg) => join(desk(cfg.desk, keep), {
    found: cfg.found, val: {}, no: {}, clue: 0, xp: 0, closed: cfg.closed, solution: cfg.solution, lost: '',
    init() { this.lay(); },
    has(k) { return this.found.includes(k); },
    async check(k) {
        const value = String(this.val[k] ?? '').trim();
        if (!value || this.busy) return;
        this.busy = true; this.lost = '';
        try {
            const r = await post(cfg.answer, { key: k, value });
            if (!r.ok) throw new Error(r.status === 429 ? 'Many tries in one minute. Look at the evidence again, then answer.' : '');
            const d = await r.json();
            this.no[k] = !d.correct;
            if (d.correct && !this.has(k)) this.found.push(k);
            if (d.solved && !this.closed) {
                this.closed = true; this.xp = d.xp; this.solution = d.solution_html || this.solution;
                this.$nextTick(() => { this.$refs.closed.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(() => cheer(this.$refs.closed.querySelector('.kick')), 500); });
            }
        } catch (e) { this.lost = e.message && !/fetch|JSON/i.test(e.message) ? e.message : 'That could not be checked. Look at your connection and try again.'; }
        this.busy = false;
    },
    async reveal() {
        const r = await post(cfg.reveal);
        if (r.ok) { this.solution = (await r.json()).solution_html; this.$nextTick(() => this.$refs.solution?.scrollIntoView({ behavior: 'smooth', block: 'start' })); } else this.lost = 'Answer at least one question first. Then the solution opens.';
    },
});
