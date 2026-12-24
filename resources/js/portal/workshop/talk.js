/* What a fellow says in a workshop, not what they code: a verdict (what does this mean?) and a message to a person.
   Used by every language that has one of them (on-sql.js, on-policy.js). */

/* ---------- a message to a person ---------- */
/** The text under every heading of a message that has fixed parts. @returns {?(?string)[]} null in it: this heading is gone */
function parts(step, text) {
    const at = (step.parts ?? []).map((p) => { const m = new RegExp(`${p.replace(/['’]/g, "['’]?")}\\s*:?`, 'i').exec(text); return m && { from: m.index, end: m.index + m[0].length }; });
    return step.parts ? at.map((a) => a && text.slice(a.end, Math.min(text.length, ...at.filter((b) => b && b.from > a.from).map((b) => b.from))).trim()) : null;
}
/** Is everything in it? Looks for what has to be said, in any words. */
export function letter(step, text) {
    const plain = text.replace(/(\d)[ ,.\u00a0\u202f](?=\d{3}(?!\d))/g, '$1'), count = (t) => t.split(/\s+/).filter((w) => /[\p{L}\p{N}]/u.test(w)).length, under = parts(step, text), words = count(under ? under.join(' ') : text);
    const thin = under ? under.findIndex((t) => t === null || count(t) < 3) : -1;
    const has = (x, t) => new RegExp(x, 'iu').test(t);
    const why = (g) => {
        if (g.filled) return thin < 0 ? null : `part ${thin}`;
        if (g.words) return words >= g.words ? null : 'few';
        if (g.not) return words < 5 ? 'none' : has(g.not, plain) ? 'not' : null;
        const where = g.part === undefined ? [plain, text] : [under?.[g.part] ?? '']; // an address has dots, and is not a number
        return [].concat(g.find).every((x) => where.some((t) => has(x, t))) ? null : 'none';
    };
    const all = step.goals.map(why), n = all.findIndex(Boolean);
    const got = n < 0 ? '' : all[n] === 'not' ? new RegExp(step.goals[n].not, 'iu').exec(plain)[0] : step.goals[n].filled ? step.parts[thin] : '';
    return { done: all.map((x) => !x), ok: n < 0, hint: n < 0 ? null : { say: words || under ? step.goals[n].hint.replace('{got}', got) : 'Nothing is written yet. Begin with the result.', line: null, key: `${n} ${all[n]}` }, r: null, answer: null, extra: [], missing: [], tip: null };
}

/* ---------- on the page ---------- */
/** @param {Object} page what a language does with the code; a getter has to stay a getter */
export const talks = (cfg, page) => Object.defineProperties(page, Object.getOwnPropertyDescriptors({
    said: null, noes: [], told2: '', sent: false,

    who(k) { return cfg.people[k]; },
    fill(text) { return text.replaceAll('{name}', cfg.name); },
    /** A step opens: nothing is said yet, except in one that was finished before. */
    quiet(over) { this.said = over ? this.s.verdict?.right ?? null : null; this.noes = []; this.told2 = ''; this.sent = false; },

    /** The work is right, and now it has to be said what it shows. */
    get judges() { const v = this.goals.findIndex((x, i) => this.s.goals[i]?.verdict); return v >= 0 && !this.goals[v] && this.goals.every((x, i) => x || i === v); },
    rules(i) {
        const { right, options } = this.s.verdict, k = this.s.key;
        if (i === right) { this.said = i; this.told2 = ''; } else { this.noes.push(i); this.told2 = options[i][1]; this.tries[k] = { wrong: this.wrong + 1, shown: this.tries[k]?.shown ?? false }; }
        this.hint = null; this.draw();
    },

    get writes() { return this.s.kind === 'message'; },
    /** Goals can tick while somebody is still writing a sentence, so a message goes only when they send it. */
    sends() {
        if (!this.writes || this.sent) return false;
        const { letter: field, says } = this.$refs;
        this.sent = true; this.away(); field.blur();
        this.$nextTick(() => says.scrollIntoView({ block: 'nearest' }));
        return true;
    },
}));
