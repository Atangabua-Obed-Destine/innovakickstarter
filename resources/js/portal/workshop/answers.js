/* Is the answer right? What a step of an SQL workshop asks for is checked on the rows that come out, never on the
   letters: every query that gives the right rows is right. What is wrong is said with a row, not with a rule. */
import { read, faultSays, errorSays, meant, tidy, lineOf } from './query.js';
import { ask, fitting } from './base.js';

const code = (t) => `\`${t}\``, some = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`;
const sql = (v, type) => (v === null ? 'NULL' : type === 'number' ? String(v) : `'${v}'`);

/**
 * One look at a query.
 *
 * @param {Object} step
 * @param {string} text
 * @param {{table: Object, today: Object, moved: Object, prices: Object, picked: number[], said: ?number}} world picked: rows that were tapped; said: the verdict that was given
 * @returns {{done: boolean[], ok: boolean, hint: ?{say: string, line: ?number, key: string}, r: Object, answer: ?Object, extra: number[], missing: number[], tip: ?string}}
 */
export function look(step, text, world) {
    if (step.kind === 'message') return letter(step, text);
    const { table, today } = world, r = read(text, table);
    r.name = table.name;
    const out = { done: step.goals.map(() => false), ok: false, hint: null, r, answer: null, extra: [], missing: [], tip: null };
    const f = r.faults[0];
    if (f) { out.hint = { say: faultSays(f, table), line: f.line, key: f.kind }; return out; }
    try { out.answer = ask(today, r); } catch (e) { out.hint = { say: errorSays(e.message ?? e, table), line: lineOfError(e, text), key: 'error' }; return out; }
    const seen = { r, step, answer: out.answer, world, ask: once((name) => ask(world[name], r)) };
    const all = step.goals.map((g) => { try { return judge(g, seen); } catch { return { why: 'luck' }; } });
    out.done = all.map((x) => !x.why);
    const n = all.findIndex((x) => x.why);
    if (n < 0) { out.ok = true; out.tip = step.tip && !new RegExp(step.tip.unless, 'i').test(text) ? step.tip.say : null; return out; }
    const g = step.goals[n], x = all[n];
    out.extra = x.extra ?? []; out.missing = x.missing ?? [];
    const value = x.why !== 'luck' && x.missing?.length ? written(r, world) : null, own = g.hints?.[x.why];
    out.hint = value ? { ...value, key: `value ${n}` } : { say: [x.say, own ?? (x.say ? '' : g.hint)].filter(Boolean).join(' '), line: null, key: `${n} ${x.why}` };
    return out;
}
const once = (fn) => { const kept = {}; return (k) => (kept[k] ??= fn(k)); };
const lineOfError = (e, text) => { const m = /near "([^"]+)"/.exec(String(e.message ?? e)); const at = m ? text.indexOf(m[1]) : -1; return at < 0 ? null : text.slice(0, at).split('\n').length; };

/* ---------- the goals ---------- */
/** @returns {{why: ?string, say?: string, extra?: number[], missing?: number[]}} why: null when the goal is reached */
function judge(g, seen) {
    const { r, answer, world, step } = seen, { today, table } = world, cells = (a) => a.rows.map((x) => x.cells[0]);
    if (g.cols) {
        const have = answer.columns.map((c) => c.toLowerCase()), gone = g.cols.filter((c) => !have.includes(c)), more = have.filter((c) => !g.cols.includes(c));
        if (gone.length) return { why: 'gone', say: gone.length === g.cols.length ? '' : `${gone.length === 1 ? 'The column' : 'The columns'} ${gone.map(code).join(', ')} ${gone.length === 1 ? 'is' : 'are'} missing.` };
        return g.only && (more.length || have.length > g.cols.length) ? { why: 'more', say: more.length ? `${more.slice(0, 3).map(code).join(', ')} ${more.length === 1 ? 'is' : 'are'} not asked for.` : 'One column stands there twice.' } : { why: null };
    }
    if (g.ids) {
        if (!r.plain) return { why: r.distinct ? 'distinct' : 'number', say: r.distinct ? `\`DISTINCT\` takes ${table.many} away that look the same. Here every ${table.one} counts.` : `This gives ${r.clauses.group ? 'groups' : 'one number'}. Show the ${table.many} themselves.` };
        const want = today.know(g.ids).map((x) => x[0]), got = answer.rows.map((x) => x.id), extra = got.filter((id) => !want.includes(id)), missing = want.filter((id) => !got.includes(id));
        if (extra.length || missing.length) return { why: extra.length === today.size - want.length && !r.where && r.limit === null ? 'all' : extra.length ? 'extra' : 'missing', extra, missing, say: rows(extra, missing, want, r, world, g) };
        const other = seen.ask(g.on ?? 'moved'), more = world[g.on ?? 'moved'].know(g.ids).map((x) => x[0]), there = other.rows.map((x) => x.id);
        return there.length === more.length && there.every((id) => more.includes(id)) ? { why: null } : { why: 'luck', say: g.hints?.luck ? '' : `These are the right ${table.many} today. On another day the same query would give wrong ones. Say in \`WHERE\` what you look for, not which rows you see.` };
    }
    if (g.sorted) {
        const { by, desc } = g.sorted, count = by === undefined; // groups are sorted by the number that was counted
        if (count ? !r.clauses.group : !r.plain) return { why: 'none' };
        const run = (a, db) => { const nth = count && a.rows[0]?.cells.findIndex((v) => typeof v === 'number'), v = a.rows.map((x) => (count ? x.cells[nth] : db.row(x.id)[by])), up = v.every((x, i) => !i || before(v[i - 1], x)), down = v.every((x, i) => !i || before(x, v[i - 1])); return v.length < 2 ? 'none' : (desc === undefined ? up || down : desc ? down : up) ? null : up || down ? 'turned' : 'unsorted'; };
        const why = run(answer, today) ?? (run(seen.ask('moved'), world.moved) ? 'unsorted' : null);
        return { why };
    }
    if (g.groups) {
        if (!r.clauses.group) return { why: r.aggregate ? 'one' : 'none' };
        if (!r.aggregate) return { why: 'uncounted' };
        const why = (a, want) => {
            const named = a.columns.findIndex((c) => c.toLowerCase() === g.by), k = named < 0 ? r.items.findIndex((x) => x.col === g.by) : named, keys = a.rows.map((x) => x.cells[k]), all = new Map(want.map(([name, ...n]) => [name, n]));
            if (k < 0) return 'bare';
            if (new Set(keys).size < keys.length) return 'again';
            if (keys.length !== all.size || !keys.every((x) => all.has(x))) return r.where ? 'other' : 'all';
            const used = new Set([k]);
            for (let n = 0; n < want[0].length - 1; n++) { const c = a.columns.findIndex((x, i) => !used.has(i) && a.rows.every((row) => row.cells[i] === all.get(row.cells[k])[n])); if (c < 0) return n && a.columns.length > n + 1 ? 'second' : 'count'; used.add(c); }
            return a.columns.length > used.size ? 'more' : null;
        };
        return { why: why(answer, today.know(g.groups)) ?? (why(seen.ask('moved'), world.moved.know(g.groups)) ? 'luck' : null) };
    }
    if (g.tap) {
        const id = (world.picked ?? []).at(-1), row = id && today.row(id);
        if (!row) return { why: 'none' };
        return today.know(g.tap).some((x) => x[0] === id) ? { why: null } : { why: 'other', say: Object.entries(g.no ?? {}).map(([col, says]) => says[row[col]]).find(Boolean) };
    }
    if (g.verdict) return { why: world.said === step.verdict.right ? null : 'none' };
    if (g.rows) return { why: r.aggregate && !r.clauses.group ? 'number' : r.limit === null ? 'open' : answer.rows.length > g.rows ? 'many' : answer.rows.length < g.rows ? 'few' : null };
    if (g.list) {
        if (answer.columns.length !== 1) return { why: 'cols' };
        const same = (a, b) => a.length === b.length && [...a].sort().join('|') === [...b].sort().join('|'), got = cells(answer);
        if (new Set(got).size < got.length) return { why: 'again' };
        const right = [].concat(g.list).filter((x) => same(got, today.know(x).map((y) => y[0]))); // a question can be understood in two ways
        if (!right.length) return { why: 'other' };
        return { why: right.some((x) => same(cells(seen.ask('moved')), world.moved.know(x).map((y) => y[0]))) ? null : 'luck' };
    }
    if (g.value) {
        if (answer.columns.length > 1) return { why: 'cols' };
        if (answer.rows.length !== 1 || !(r.aggregate || r.deep)) return { why: 'rows' };
        const v = cells(answer)[0], want = today.know(g.value)[0][0];
        if (v !== want) return { why: `is ${v}` in (g.hints ?? {}) ? `is ${v}` : r.items[0]?.agg && g.agg && r.items[0].agg !== g.agg ? 'agg' : !r.where && today.know(g.value.replace(/\sWHERE[\s\S]*$/i, ''))[0][0] === v ? 'all' : 'other' };
        const day = g.on ?? 'moved';
        return { why: cells(seen.ask(day))[0] === world[day].know(g.value)[0][0] ? null : 'luck', say: '' };
    }
    if (g.named) return { why: answer.columns.length === 1 && /^[\p{L}_][\p{L}\p{N}_]*$/u.test(answer.columns[0]) && (r.aggregate || r.deep) ? null : 'none' };
    if (g.pair) {
        const [a, b] = (world.picked ?? []).map((id) => today.row(id));
        return { why: !b ? 'none' : a[g.pair] !== null && a[g.pair] === b[g.pair] ? null : 'other' };
    }
    return { why: null };
}
const before = (a, b) => (a === null ? true : b === null ? false : a <= b);

/** Which rows are too many or missing, told with one of them. */
function rows(extra, missing, want, r, { table, today }, g) {
    const type = (c) => table.columns.find((x) => x.name === c)?.type, name = (id) => `the ${table.one} of ${today.row(id)[table.when]}`;
    const why = (id, cols) => cols.map((c) => `${code(c)} is ${sql(today.row(id)[c], type(c))}`).join(', ');
    if (extra.length && !r.where && r.limit === null && extra.length === today.size) return '';
    if (extra.length) {
        // only what does not belong: a sale of 2800 by Mobile Money is wrong because of the 2800
        const row = today.row(extra[0]), fits = (c) => { const v = want.map((id) => today.row(id)[c]); return typeof row[c] === 'number' ? row[c] >= Math.min(...v) && row[c] <= Math.max(...v) : v.includes(row[c]); }, odd = g.see.filter((c) => want.length && !fits(c));
        return `${some(extra.length, `${table.one} is`, `${table.many} are`)} too many. Look at ${name(extra[0])}: ${why(extra[0], odd.length ? odd : g.see)}.`;
    }
    const see = g.see.filter((c) => c !== table.when);
    return `${some(missing.length, `${table.one} is`, `${table.many} are`)} missing, like ${name(missing[0])}${see.length ? `: ${why(missing[0], see)}` : ''}.`;
}

/** A text in the WHERE that the table writes in another way, or does not have. */
function written(r, { table, today }) {
    const all = [], walk = (c) => { if (!c) return; if (c.a) c.a.forEach(walk); else if (c.x) walk(c.x); else if (c.l?.k === 'col') { if (c.k === 'cmp' && c.r.k === 'str') all.push([c.l.v, c.r, c.op]); if (c.k === 'in') c.list?.forEach((x) => x.k === 'str' && all.push([c.l.v, x, 'in'])); if (c.k === 'like' && c.r.k === 'str') all.push([c.l.v, c.r, 'like']); } };
    walk(r.where);
    for (const [col, x, op] of all) {
        if (table.columns.find((c) => c.name === col)?.type !== 'text' || !['=', 'in', 'like'].includes(op)) continue;
        const has = today.values(col), line = r.code.slice(0, x.t.at).split('\n').length, v = x.v;
        if (op !== 'like' && has.includes(v)) continue;
        if (op !== 'like' && v.includes('%')) return { line, say: `With \`=\` the sign \`%\` is an ordinary letter. A pattern needs \`LIKE\`: ${code(`${col} LIKE '${v}'`)}` };
        if (op === 'like' && !v.includes('%')) { if (has.some((h) => h.toLowerCase().includes(v.toLowerCase()))) return { line, say: `Without \`%\`, \`LIKE\` fits only exactly this text. Add \`%\` where anything may follow: ${code(`'${v}%'`)}` }; continue; }
        if (op === 'like') continue;
        const same = has.find((h) => h.toLowerCase() === v.toLowerCase()), trim = has.find((h) => h.toLowerCase().replace(/\s+/g, '') === v.toLowerCase().replace(/\s+/g, '')), near = meant(v, has)?.v;
        if (same) return { line, say: `In the table it is written ${code(`'${same}'`)}. Small and capital letters are different for a database.` };
        if (trim) return { line, say: `Look at the spaces: in the table it is written ${code(`'${trim}'`)}.` };
        if (near) return { line, say: `No ${table.one} has ${code(`'${v}'`)} there. Did you mean ${code(`'${near}'`)}?` };
        return { line, say: `No ${table.one} has ${code(`'${v}'`)} in ${code(col)}.${has.length < 6 ? ` The table has: ${has.map((h) => `'${h}'`).join(', ')}.` : ''}` };
    }
    return null;
}

/** What the page says under an answer that surprises. @returns {?string} */
export function remark(r, answer, world) {
    if (!answer || r.faults.length) return null;
    const { table } = world, lone = r.groups.length ? r.items.find((x) => x.col && !r.groups.includes(x.col)) : null;
    if (r.aggregate && lone) return `${code(lone.text)} comes from just one ${table.one} of every group, so it says nothing here.`;
    if (r.aggregate && r.items.length > 1 && r.items.some((x) => !x.agg) && !r.clauses.group) return `The number is about all these ${table.many}. ${code(r.items.find((x) => !x.agg).text)} beside it comes from just one of them, so it says nothing here.`;
    const turned = []; const walk = (c) => { if (c?.a) c.a.forEach(walk); else if (c?.x) walk(c.x); else if (c?.k === 'between' && c.lo.v > c.hi.v) turned.push(c); }; walk(r.where);
    if (turned.length && !answer.rows.length) return `\`BETWEEN\` begins with the smaller value. ${code(turned[0].lo.v)} comes after ${code(turned[0].hi.v)}, so nothing fits.`;
    if (!answer.rows.length) return written(r, world)?.say ?? null;
    return null;
}

/** 46 sales, 16 fit, 5 shown; or 57 events, 35 fit, in 5 groups. */
export function funnel(r, answer, world) {
    if (!answer || r.deep) return null;
    const all = world.today.size, fit = fitting(world.today, r);
    return { all, fit: r.clauses.where ? fit.length : null, shown: r.clauses.group ? answer.rows.length : r.aggregate ? null : r.distinct || answer.rows.length !== fit.length ? answer.rows.length : null, ids: fit };
}

/* ---------- a message to a person ---------- */
/** The text under every heading of a message that has fixed parts. @returns {?(?string)[]} null in it: this heading is gone */
function parts(step, text) {
    const at = (step.parts ?? []).map((p) => { const m = new RegExp(`${p.replace(/['’]/g, "['’]?")}\\s*:?`, 'i').exec(text); return m && { from: m.index, end: m.index + m[0].length }; });
    return step.parts ? at.map((a) => a && text.slice(a.end, Math.min(text.length, ...at.filter((b) => b && b.from > a.from).map((b) => b.from))).trim()) : null;
}
function letter(step, text) {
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

/* ---------- what stands in the editor when a step opens ---------- */
/**
 * A step goes on from the fellow's own query of an earlier step, when that one is right.
 * @param {Object<string, string>} codes the fellow's queries, by step key
 * @returns {{code: string, at: number, to: number, here: number, old: boolean}} at/to: caret or what is marked; here: the line to write on
 */
export function seed(step, steps, codes, world) {
    if (!step.carry) { const text = step.start ?? ''; return { code: text, at: 0, to: 0, here: 1, old: false }; }
    const from = steps.find((s) => s.key === step.carry), own = codes[step.carry];
    const text = tidy((own && look(from, own, world).ok ? own : shown(from)).trim().replace(/\s*;+$/, ''));
    if (step.line) return { code: `${text}\n`, at: text.length + 1, to: text.length + 1, here: text.split('\n').length + 1, old: false };
    if (step.mark === 'list') { const [at, to] = read(text, world.table).list; return { code: text, at, to, here: lineOf(text, at), old: true }; }
    return { code: text, at: text.length, to: text.length, here: 0, old: false };
}
/** The query that a step shows. The page has it as one text already, the file line by line. */
const shown = (step) => [].concat(step.show).join('\n');
/** What a finished step found out, with the numbers of its own answer. */
export function finding(step, world, name = '') {
    const fill = (t, a) => t.replaceAll('{name}', name).replaceAll('{n}', a?.length).replaceAll('{v}', Number(a?.[0]?.[0]).toLocaleString('en-US'));
    const a = step.kind === 'message' ? null : world.today.run(shown(step)).rows;
    return { found: step.found ? fill(step.found, a) : '', reply: step.reply ? { who: step.reply[0], says: fill(step.reply[1], a) } : null };
}
/** The rows a step asks to tap: two that have the same value in one column, or the one to find. @returns {number[]} */
export function twins(step, { table, today }) {
    const one = step.goals.find((x) => x.tap), g = step.goals.find((x) => x.pair), i = g && table.columns.findIndex((c) => c.name === g.pair), seen = new Map();
    if (one) return [today.know(one.tap)[0][0]];
    if (!g) return [];
    for (const row of today.rows) { if (row[i] !== null && seen.has(row[i])) return [seen.get(row[i]), row[0]]; seen.set(row[i], row[0]); }
    return [];
}
