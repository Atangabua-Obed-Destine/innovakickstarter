/* Reads the SQL a beginner writes. A database answers a mistake with 'near "FORM": syntax error'; this reader names the
   mistake and its line, and says in plain words what a query asks for. It knows one table and one SELECT, which is what
   the workshops teach. It never runs anything (that is base.js), so it is tested in Node. */
import { apart } from './html.js';

const set = (words) => new Set(words.split(' '));
const KEYS = set('select distinct from where and or not between in like is null as order by asc desc limit offset group having join on left inner union all case when then else end exists');
const FNS = set('count sum avg min max round upper lower length abs coalesce substr strftime');
const AGG = set('count sum avg min max');
const CLAUSES = ['select', 'from', 'where', 'group', 'having', 'order', 'limit'];
const COMPARE = set('= <> != == < > <= >=');
const CURLY = /[\u201c\u201d\u201e\u2018\u2019\u201a\u00b4]/;
const KINDS = [['gap', /\s+/y], ['note', /--[^\n]*|\/\*[\s\S]*?(?:\*\/|$)/y], ['str', /'(?:[^'\n]|'')*'?/y], ['name', /"(?:[^"\n]|"")*"?/y], ['ip', /\d+(?:\.\d+){3}/y], ['num', /\d+(?:\.\d+)?/y], ['word', /[\p{L}_][\p{L}\p{N}_]*/uy],
    ['op', /<=|>=|<>|!=|==|=>|=<|[=<>+\-*/%]/y], ['sign', /[(),;.:]/y], ['odd', /./uy]];

/** @returns {{k: string, v: string, low: string, at: number, end: number}[]} every letter of the code belongs to one of them */
export function tokens(code) {
    const out = [];
    for (let at = 0; at < code.length;) {
        for (const [k, re] of KINDS) {
            re.lastIndex = at;
            const m = re.exec(code);
            if (m) { out.push({ k, v: m[0], low: m[0].toLowerCase(), at, end: at + m[0].length }); at += m[0].length; break; }
        }
    }
    return out;
}
export const lineOf = (code, at) => code.slice(0, at).split('\n').length;
const inside = (t) => t.v.slice(1, t.v.length > 1 && t.v.at(-1) === t.v[0] ? -1 : undefined).replaceAll("''", "'");
const shut = (t) => t.v.length > 1 && t.v.at(-1) === t.v[0];

/** The word that was meant. The same letters in another order ('form') are the commonest typing mistake. */
export function meant(word, list) {
    const w = word.toLowerCase();
    if (w.length < 3) return null;
    let best = null, near = w.length < 5 ? 1.5 : 2.5;
    for (const x of list) { const l = x.toLowerCase(), d = [...l].sort().join('') === [...w].sort().join('') ? 0.5 : apart(w, l); if (d < near) { near = d; best = x; } }
    return best && { v: best, d: near };
}

/**
 * @param {string} code
 * @param {{name: string, columns: {name: string, type: string}[]}} table
 * @returns {{faults: Object[], clauses: Object<string, Object>, items: Object[], where: ?Object, order: Object[], limit: ?number, plain: boolean, aggregate: boolean, distinct: boolean, from: ?Object, list: ?number[], uses: string[], aliases: string[]}}
 *   plain: every row of the answer is one row of the table
 */
export function read(code, table) {
    const all = tokens(code), ts = all.filter((t) => t.k !== 'gap' && t.k !== 'note'), cols = table.columns.map((c) => c.name), low = cols.map((c) => c.toLowerCase());
    const out = { code, faults: [], clauses: {}, items: [], where: null, order: [], groups: [], limit: null, plain: false, aggregate: false, distinct: false, from: null, list: null, uses: [], aliases: [] };
    const fault = (kind, t, more = {}) => { out.faults.push({ kind, at: t?.at ?? 0, line: lineOf(code, t?.at ?? 0), ...more }); };
    const isCol = (t) => t && ((t.k === 'word' && low.includes(t.low)) || (t.k === 'name' && low.includes(inside(t).toLowerCase())));
    const isTable = (t) => t?.k === 'word' && t.low === table.name;
    if (!ts.length) { fault('empty'); return out; }

    /* ---------- signs ---------- */
    const curly = ts.find((t) => CURLY.test(t.v) && t.k !== 'str');
    if (curly) fault('curly', curly);
    for (const t of ts) if (!curly && (t.k === 'str' || t.k === 'name') && !shut(t)) fault('open', t, { text: inside(t).replace(/\s+(and|or|order|limit)\b.*$/i, '').replace(/[\s;)]+$/, '') });
    if (out.faults.length) return out;
    const open = [];
    for (const t of ts) { if (t.v === '(') open.push(t); else if (t.v === ')' && !open.pop()) fault('close', t); }
    if (open.length) fault('bracket', open.at(-1));
    const semi = ts.findIndex((t) => t.v === ';');
    if (semi >= 0 && ts.slice(semi).some((t) => t.v !== ';')) fault('two', ts[semi + 1]);
    if (semi >= 0) ts.splice(semi);
    if (!ts.length) { fault('empty'); return out; }

    /* ---------- the first word ---------- */
    const first = ts[0];
    if (first.low !== 'select') {
        if (/^(insert|update|delete|drop|alter|create|replace|truncate)$/.test(first.low)) fault('look', first, { got: first.v.toUpperCase() });
        else { const m = first.k === 'word' && !KEYS.has(first.low) ? meant(first.v, ['SELECT']) : null; fault(m ? 'word' : 'begin', first, { got: first.v, like: m?.v }); }
        if (first.k !== 'word' || KEYS.has(first.low)) return out;
        first.low = 'select';
    }

    /* ---------- every word is one that the table or SQL knows ---------- */
    ts.forEach((t, i) => { if (t.low === 'as' && ['word', 'name', 'str'].includes(ts[i + 1]?.k)) out.aliases.push((ts[i + 1].k === 'word' ? ts[i + 1].v : inside(ts[i + 1])).toLowerCase()); });
    const depth = []; { let d = 0; const kinds = []; ts.forEach((t, i) => { if (t.v === ')') { d--; kinds.pop(); } depth.push({ d, in: kinds.at(-1) === 'in' }); if (t.v === '(') { d++; kinds.push(ts[i - 1]?.low); } }); }
    const known = (t) => KEYS.has(t.low) || FNS.has(t.low) || isCol(t) || isTable(t) || out.aliases.includes(t.low);
    const from = ts.findIndex((t, i) => t.low === 'from' && depth[i].d === 0);
    for (let i = 1; i < ts.length; i++) {
        const t = ts[i], prev = ts[i - 1], next = ts[i + 1];
        if (t.k !== 'word') continue;
        if (prev.low === 'as') {
            if (KEYS.has(t.low)) fault('askey', t, { got: t.v });
            else if (next?.k === 'word' && !KEYS.has(next.low) && !meant(next.v, ['FROM'])) { let j = i + 1; while (ts[j]?.k === 'word' && !KEYS.has(ts[j].low) && !meant(ts[j].v, ['FROM'])) j++; fault('asgap', t, { text: code.slice(t.at, ts[j - 1].end), one: code.slice(t.at, ts[j - 1].end).trim().replace(/\s+/g, '_').toLowerCase() }); i = j - 1; }
            continue;
        }
        const pct = prev.v === '%' && ts[i - 2]?.low === 'like', begin = pct ? prev : t;
        const value = pct || COMPARE.has(prev.v) || ['=>', '=<'].includes(prev.v) || prev.low === 'like' || prev.low === 'between' || (depth[i].in && ['(', ','].includes(prev.v)) || (prev.low === 'and' && ts[i - 3]?.low === 'between');
        if (value && (!known(t) || (next?.k === 'word' && !KEYS.has(next.low)))) {
            let j = i; while ((ts[j + 1]?.k === 'word' && !KEYS.has(ts[j + 1].low)) || ts[j + 1]?.k === 'num' || ts[j + 1]?.v === '%' || (ts[j + 1]?.v === '.' && ts[j + 2]?.k === 'word')) j++; // p.enow is one name
            const like = j === i ? meant(t.v, cols) : null;
            if (like?.d < 1.1 && table.columns.find((c) => c.name === like.v)?.type === 'number') { fault('column', t, { got: t.v, like: like.v }); continue; }
            fault('bare', begin, { text: code.slice(begin.at, ts[j].end) }); i = j; continue;
        }
        if (known(t) || next?.v === '.' || prev.low === 'limit') continue;
        if (prev.low === 'from') { fault('table', t, { got: t.v }); continue; }
        const key = meant(t.v, [...KEYS].map((k) => k.toUpperCase())), col = meant(t.v, cols), fn = next?.v === '(' ? meant(t.v, [...FNS].map((k) => k.toUpperCase())) : null;
        const ended = isCol(prev) || [')', '*'].includes(prev.v) || isTable(prev) || out.aliases.includes(prev.low) || prev.k === 'str' || prev.k === 'num' || KEYS.has(prev.low);
        if (fn) fault('word', t, { got: t.v, like: fn.v });
        else if (next?.v === '(' && !KEYS.has(t.low) && !(key && key.v === 'IN')) fault('function', t, { got: t.v });
        else if (key && ended && (!col || key.d <= col.d)) { fault('word', t, { got: t.v, like: key.v }); t.low = key.v.toLowerCase(); if (t.low === 'from') return out; }
        else if (col) fault('column', t, { got: t.v, like: col.v });
        else if ((isCol(prev) || prev.v === ')') && i < from && (next?.v === ',' || next?.low === 'from')) out.aliases.push(t.low); // a name without AS
        else if (isTable(prev) && (!next || KEYS.has(next.low)) && t.v.length < 4) out.aliases.push(t.low); // a short name for the table
        else fault(isTable(prev) ? 'after' : 'column', t, { got: t.v, like: null });
    }
    if (out.faults.length) return out;

    /* ---------- the parts, in their order ---------- */
    let last = null;
    ts.forEach((t, i) => {
        if (depth[i].d === 0 && CLAUSES.includes(t.low)) {
            if (out.clauses[t.low]) { fault(t.low === 'where' ? 'where' : 'again', t, { name: t.low.toUpperCase() }); }
            else if (last && CLAUSES.indexOf(t.low) < CLAUSES.indexOf(last.name)) fault('order', t, { name: NAMES[t.low] ?? t.v, other: NAMES[last.name] });
            last = out.clauses[t.low] ??= { name: t.low, t, body: [] };
        } else last?.body.push(t);
    });
    if (out.faults.length) return out;
    const { select, from: f, where: w, order: o, limit: l, group: g, having: h } = out.clauses;

    /* ---------- SELECT ---------- */
    let list = select.body;
    if (list[0]?.low === 'distinct') { out.distinct = true; list = list.slice(1); }
    if (!list.length) fault('nothing', select.t);
    if (list.length && list.at(-1).v === ',') fault(f ? 'commafrom' : 'commaend', list.at(-1));
    let part = [];
    const items = [part]; { let d = 0; for (const t of list) { if (t.v === '(') d++; if (t.v === ')') d--; if (t.v === ',' && !d) { items.push(part = []); } else part.push(t); } }
    for (const p of items) {
        if (!p.length) { if (list.at(-1)?.v !== ',') fault('commatwo', list.find((t) => t.v === ',')); continue; }
        const as = p.findIndex((t) => t.low === 'as'), body = as >= 0 ? p.slice(0, as) : p, agg = body.find((t) => AGG.has(t.low) && t.k === 'word');
        if (as >= 0 && !p[as + 1]) fault('asend', p[as]);
        const two = body.findIndex((t, i) => i > 0 && isCol(t) && (isCol(body[i - 1]) || body[i - 1].v === ')' || (body[0].v === '*' && i === 1)));
        if (two > 0) fault('comma', body[two], { a: body[two - 1].v, b: body[two].v });
        const call = body.findIndex((t, i) => i > 0 && FNS.has(t.low) && body[i + 1]?.v === '(' && (isCol(body[i - 1]) || body[i - 1].v === ')'));
        if (call > 0) fault('comma', body[call], { a: code.slice(body[0].at, body[call - 1].end), b: code.slice(body[call].at, body.find((t, i) => i > call && t.v === ')').end) });
        if (p !== items[0] && p[0].low === 'distinct') fault('distinctin', p[0], { col: p[1]?.v ?? '…' });
        const str = body.findIndex((t) => t.k === 'str');
        if (str === 0 && body.length === 1) fault('strcol', body[0], { text: inside(body[0]), col: low.includes(inside(body[0]).toLowerCase()) });
        out.items.push({ text: code.slice(p[0].at, body.at(-1)?.end ?? p[0].end), as: as >= 0 ? p[as + 1]?.v : null, agg: agg?.low ?? null, col: body.length === 1 && isCol(body[0]) ? body[0].low : null, inner: agg ? body.filter((t) => isCol(t)).map((t) => t.low)[0] ?? '*' : null, once: agg ? body.some((t) => t.low === 'distinct') : false, all: body.length === 1 && body[0].v === '*' });
        const bare = body.findIndex((t, i) => FNS.has(t.low) && t.k === 'word' && !low.includes(t.low) && body[i + 1]?.v !== '(');
        if (bare >= 0) fault('fn', body[bare], { got: body[bare].v.toUpperCase(), rest: body.slice(bare + 1, body[bare + 1]?.low === 'distinct' ? bare + 3 : bare + 2).map((t) => t.v).join(' ') || '…' });
        const star = body.findIndex((t, i) => t.low !== 'count' && AGG.has(t.low) && body[i + 1]?.v === '(' && (body[i + 2]?.v === '*' || body[i + 2]?.v === ')'));
        if (star >= 0) fault('star', body[star], { got: body[star].v.toUpperCase() });
    }
    out.aggregate = out.items.some((x) => x.agg);
    if (!f) { if (!out.faults.length) fault('nofrom', list.at(-1) ?? select.t); return out; }
    out.from = { at: f.t.at, end: f.t.end }; if (list.length) out.list = [list[0].at, list.at(-1).end];

    /* ---------- FROM ---------- */
    const deep = out.deep = f.body[0]?.v === '(';
    if (!f.body.length) fault('fromwhat', f.t);
    else if (!deep) {
        if (f.body.some((t) => t.v === ',' || t.low === 'join')) fault('one', f.body.find((t) => t.v === ',' || t.low === 'join'));
        else if (['str', 'name'].includes(f.body[0].k) && inside(f.body[0]).toLowerCase() === table.name) { if (f.body[0].k === 'str') fault('tabquote', f.body[0]); }
        else if (!isTable(f.body[0])) fault('table', f.body[0], { got: f.body[0].k === 'str' || f.body[0].k === 'name' ? inside(f.body[0]) : f.body[0].v });
        else if (f.body[1] && !['word', 'op', 'str', 'num'].includes(f.body[1].k)) fault('after', f.body[1], { got: f.body[1].v });
        else if (f.body[1] && (isCol(f.body[1]) || f.body[1].k !== 'word' || KEYS.has(f.body[1].low))) fault(isCol(f.body[1]) ? 'nowhere' : 'after', f.body[1], { got: f.body[1].v });
    }

    /* ---------- WHERE, ORDER BY, LIMIT ---------- */
    if (w) out.where = conditions(w, code, { fault, isCol, deep });
    if (h) conditions(h, code, { fault, isCol, deep: true });
    if (g) {
        const by = g.body.slice(1);
        if (g.body[0]?.low !== 'by') fault('by', g.t, { name: 'GROUP' });
        else if (!by.length) fault('bywhat', g.t, { name: 'GROUP' });
        else if (by.at(-1).v === ',') fault('commaend', by.at(-1));
        else if (by[0].k === 'str') fault('strcol', by[0], { text: inside(by[0]), col: low.includes(inside(by[0]).toLowerCase()) });
        else if (by.some((t, i) => AGG.has(t.low) && by[i + 1]?.v === '(')) fault('groupagg', by[0], { got: code.slice(by[0].at, by.at(-1).end) });
        else out.groups = by.filter(isCol).map((t) => (t.k === 'name' ? inside(t) : t.v).toLowerCase());
    }
    if (o) {
        if (o.body[0]?.low !== 'by') fault('by', o.t, { name: 'ORDER' });
        else if (o.body.length === 1) fault('bywhat', o.t, { name: 'ORDER' });
        else {
            let p = [];
            const parts = [p]; { let d = 0; for (const t of o.body.slice(1)) { if (t.v === '(') d++; if (t.v === ')') d--; if (t.v === ',' && !d) parts.push(p = []); else p.push(t); } }
            for (const x of parts) {
                const turn = x.find((t) => t.low === 'desc' || t.low === 'asc');
                if (!x.length) { fault('commaend', o.body.at(-1)); continue; }
                if (turn && turn !== x.at(-1)) { fault('turn', turn, { got: turn.v.toUpperCase() }); continue; }
                if (turn && x.length === 1) { fault('turn', turn, { got: turn.v.toUpperCase() }); continue; }
                const body = turn ? x.slice(0, -1) : x;
                if (body.length === 1 && body[0].k === 'str') { fault('strcol', body[0], { text: inside(body[0]), col: low.includes(inside(body[0]).toLowerCase()) }); continue; }
                if (body.length > 1 && isCol(body[0]) && isCol(body[1])) { fault('comma', body[1], { a: body[0].v, b: body[1].v }); continue; }
                out.order.push({ text: code.slice(body[0].at, body.at(-1).end), col: body.length === 1 && isCol(body[0]) ? body[0].low : null, desc: turn?.low === 'desc' });
            }
        }
    }
    if (l) {
        if (l.body[0]?.k !== 'num' || !/^\d+$/.test(l.body[0].v) || (l.body[1] && l.body[1].low !== 'offset' && l.body[1].v !== ',')) fault('limit', l.body[0] ?? l.t);
        else out.limit = Number(l.body[0].v);
    }
    out.uses = [...new Set((w?.body ?? []).filter(isCol).map((t) => (t.k === 'name' ? inside(t) : t.v).toLowerCase()))];
    out.plain = !out.distinct && !out.aggregate && !g && !h && !deep;
    return out;
}
const NAMES = { select: 'SELECT', from: 'FROM', where: 'WHERE', group: 'GROUP BY', having: 'HAVING', order: 'ORDER BY', limit: 'LIMIT' };

/** The conditions of a WHERE as a tree; the first mistake in them becomes a fault. */
function conditions({ t: word, body: ts }, code, { fault, isCol, deep }) {
    let i = 0;
    const STOP = {}, low = () => ts[i]?.low, eat = (v) => low() === v && !!ts[i++];
    const stop = (kind, t, more) => { fault(kind, t ?? ts.at(-1) ?? word, more); throw STOP; };
    const thousands = (t, rest = '') => stop('thousands', t, { got: code.slice(t.at, rest.end ?? t.end), num: `${t.v}${rest.v ?? ''}`.replace(/\D/g, '') });

    const value = () => {
        const t = ts[i];
        if (!t) return null;
        if (t.v === '(') { let d = 0; const from = i; do { if (ts[i].v === '(') d++; if (ts[i].v === ')') d--; i++; } while (d && ts[i]); return { k: 'expr', text: code.slice(ts[from].at, ts[i - 1].end) }; }
        if (t.k === 'str') { i++; return { k: 'str', v: inside(t), t }; }
        if (t.k === 'ip') stop('address', t, { text: t.v });
        if (t.k === 'num') {
            i++;
            const next = ts[i], more = ts[i + 1];
            if (/^\d{1,3}\.\d{3}$/.test(t.v)) thousands(t);
            if (next?.v === ',' && more?.k === 'num' && more.v.length === 3 && !listed) thousands(t, more);
            if (next?.k === 'num' && /^\d{3}/.test(next.v)) thousands(t, next);
            if (next?.v === ':') { while (ts[i]?.v === ':' || (ts[i]?.k === 'num' && ts[i - 1].v === ':')) i++; stop('time', t, { text: code.slice(t.at, ts[i - 1].end) }); }
            return { k: 'num', v: Number(t.v), t };
        }
        if (t.v === '-' && ts[i + 1]?.k === 'num') { i += 2; return { k: 'num', v: -Number(ts[i - 1].v), t }; }
        if (t.k === 'name') { i++; if (isCol(t)) return { k: 'col', v: inside(t).toLowerCase(), t }; stop('double', t, { text: inside(t) }); }
        if (t.low === 'null') { i++; return { k: 'null', t }; }
        if (isCol(t)) { i++; return { k: 'col', v: t.low, t }; }
        if (t.k === 'word' && ts[i + 1]?.v === '(') { if (AGG.has(t.low) && !deep) stop('agg', t, { got: t.v.toUpperCase() }); i++; const x = value(); return { k: 'expr', text: `${t.v}${x.text}` }; }
        return null;
    };
    let listed = false;
    const operand = () => {
        const from = ts[i], a = value();
        if (!a) return null;
        let b = a;
        while (ts[i]?.k === 'op' && '+-*/%'.includes(ts[i].v)) { i++; if (!value()) stop('half', ts[i - 1], { word: ts[i - 1].v }); b = { k: 'expr', text: code.slice(from.at, ts[i - 1].end) }; }
        return b;
    };
    const group = () => { let d = 0, j = i; do { if (ts[j].v === '(') d++; if (ts[j].v === ')') d--; j++; } while (d && ts[j]); const next = ts[j]; return ts[i + 1]?.low !== 'select' && (!next || ['and', 'or', ')'].includes(next.low)); };
    const one = () => {
        if (!ts[i]) stop(i ? 'half' : 'nocond', ts[i - 1] ?? word, { word: ts[i - 1]?.v.toUpperCase() });
        if (eat('not')) return { k: 'not', x: one() };
        if (low() === '(' && group()) { i++; const x = either(); if (!eat(')')) stop('more', ts[i], { got: ts[i]?.v ?? '' }); return { k: 'group', x }; }
        const start = ts[i], l = operand();
        if (!l) { if (COMPARE.has(start.v)) stop('nocol', start, { sign: start.v }); if (['and', 'or'].includes(start.low)) stop(i ? 'twice' : 'half', start, { word: start.v.toUpperCase() }); stop('more', start, { got: start.v }); }
        const not = eat('not'), t = ts[i], v = t?.low;
        const end = !t || ['and', 'or', ')'].includes(v);
        if (end && l.k !== 'col') stop(before && (l.k === 'str' || l.k === 'num') ? 'alone' : 'nosign', start, { text: code.slice(start.at, start.end), col: before, word: ts[i - 2]?.v.toUpperCase() });
        if (end) stop('nosign', start, { col: l.v });
        if (t.v === '=>' || t.v === '=<') stop('sign', t, { got: t.v, sign: t.v === '=>' ? '>=' : '<=' });
        if (l.k === 'col') before = l.v;
        if (COMPARE.has(t.v)) {
            i++;
            const r = operand();
            if (!r) stop('halfsign', t, { sign: t.v });
            if (r.k === 'null') stop('null', r.t, { not: ['<>', '!='].includes(t.v), col: l.v });
            return { k: 'cmp', l, op: t.v === '==' ? '=' : t.v === '!=' ? '<>' : t.v, r, double: t.v === '==' ? t : null };
        }
        i++;
        if (v === 'between') {
            const lo = operand();
            if (!lo) stop('between', t);
            if (!eat('and')) stop('between', ts[i] ?? t);
            const hi = operand();
            if (!hi) stop('between', t);
            return { k: 'between', l, lo, hi, not };
        }
        if (v === 'in') {
            if (!eat('(')) stop('inlist', t, {});
            if (low() === 'select') { let d = 1; while (d && ts[i]) { if (ts[i].v === '(') d++; if (ts[i].v === ')') d--; i++; } return { k: 'in', l, list: null, not }; }
            const vals = []; listed = true;
            for (;;) {
                const x = operand();
                if (!x) stop(vals.length ? 'incomma' : 'inlist', ts[i] ?? t, {});
                vals.push(x);
                if (eat(')')) break;
                if (!eat(',')) stop('incomma', ts[i] ?? t, {});
            }
            listed = false;
            return { k: 'in', l, list: vals, not };
        }
        if (v === 'like') { const r = operand(); if (!r) stop('halfsign', t, { sign: 'LIKE' }); return { k: 'like', l, r, not }; }
        if (v === 'is') { const no = eat('not'); if (!eat('null')) stop('is', t); return { k: 'null', l, not: no }; }
        if (t.k === 'str' || t.k === 'num') stop('nosignin', t, { col: l.k === 'col' ? l.v : 'the column', text: t.v });
        stop('more', t, { got: t.v });
    };
    let before = null;
    const both = () => { const a = [one()]; while (eat('and')) a.push(one()); return a.length > 1 ? { k: 'and', a } : a[0]; };
    const either = () => { const a = [both()]; while (eat('or')) a.push(both()); return a.length > 1 ? { k: 'or', a } : a[0]; };
    try {
        const tree = either(), t = ts[i];
        if (t) stop(t.v === ',' ? 'andcomma' : isCol(t) || t.v === '(' ? 'andmissing' : 'more', t, { got: t.v });
        return tree;
    } catch (e) { if (e !== STOP) throw e; return null; }
}

/* ---------- What a mistake is called ---------- */
const q = (t) => `\`${t}\``;
const SAYS = {
    empty: () => 'Nothing is written yet. A query begins with `SELECT`.',
    curly: () => "These are curly quotes. SQL needs the straight one: `'`",
    open: (f) => `The quote is opened here but never closed. Write ${q(`'${f.text}'`)}.`,
    bracket: () => 'This bracket is opened but never closed. Write `)` where it ends.',
    close: () => 'This bracket `)` closes something that was never opened.',
    two: () => 'A `;` ends the query, and here something follows. Write one query at a time.',
    look: (f) => `${q(f.got)} changes a table. Here we only look, so the query begins with \`SELECT\`.`,
    begin: () => 'A query begins with `SELECT`, then the columns, then `FROM` and the table.',
    word: (f) => `${q(f.got)} is not a word of SQL. Did you mean ${q(f.like)}?`,
    function: (f, t) => `There is no function called ${q(f.got)}. You know ${t.sum ? '`COUNT` and `SUM`' : '`COUNT`'}.`,
    column: (f, t) => (f.like ? `There is no column called ${q(f.got)}. Did you mean ${q(f.like)}?` : `The table has no column called ${q(f.got)}. It has: ${t.columns.map((c) => c.name).join(', ')}.`),
    table: (f, t) => `There is no table called ${q(f.got)}. This one is called ${q(t.name)}.`,
    tabquote: (f, t) => `The name of a table has no quotes: ${q(`FROM ${t.name}`)}.`,
    after: (f) => `${q(f.got)} does not fit after the name of the table. Is a word like \`WHERE\` missing before it?`,
    nowhere: (f) => `Before the condition with ${q(f.got)}, the word \`WHERE\` is missing.`,
    bare: (f) => `Text needs single quotes: ${q(`'${f.text}'`)}. Without them, the database looks for a column with that name.`,
    double: (f) => `Text goes in single quotes: ${q(`'${f.text}'`)}. Double quotes are for the names of columns.`,
    time: (f) => `A time is text in this table, so it needs quotes: ${q(`'${f.text}'`)}.`,
    address: (f) => `An address is text, so it needs quotes: ${q(`'${f.text}'`)}.`,
    asgap: (f) => `A name is one word. Write it with a _ : ${q(`AS ${f.one}`)}`,
    askey: (f) => `${q(f.got)} is a word of SQL itself. Take another name after \`AS\`.`,
    asend: () => 'After `AS` the new name is missing.',
    where: () => 'A query has only one `WHERE`. Join the conditions with `AND`.',
    again: (f) => `${q(f.name)} stands here twice. Keep one of them.`,
    order: (f) => `The order is fixed: ${q(f.name)} stands before ${q(f.other)}.`,
    nothing: () => 'After `SELECT` it has to say which columns: their names, or `*` for all.',
    commafrom: () => 'The comma after the last column is too much. A comma stands only between two columns.',
    commaend: () => 'After this comma something is missing. Or the comma is too much.',
    commatwo: () => 'Two commas follow each other. One is enough.',
    comma: (f) => `Between ${q(f.a)} and ${q(f.b)} a comma is missing.`,
    strcol: (f) => (f.col ? `The name of a column has no quotes: write ${q(f.text)}.` : `${q(`'${f.text}'`)} in quotes is a text, not a column.`),
    fn: (f) => `${q(f.got)} needs brackets: ${q(`${f.got}(${f.rest})`)}`,
    distinctin: (f) => `Here \`DISTINCT\` belongs into the brackets: ${q(`COUNT(DISTINCT ${f.col})`)}`,
    star: (f, t) => `${q(f.got)} has to know which column. Write its name in the brackets: ${q(`${f.got}(${t.sum ?? t.when})`)}`,
    nofrom: (f, t) => `The query does not say which table. Add ${q(`FROM ${t.name}`)}.`,
    fromwhat: (f, t) => `After \`FROM\` the name of the table is missing: ${q(t.name)}.`,
    one: (f, t) => `One table is enough here: ${q(`FROM ${t.name}`)}. How to join two tables comes later.`,
    by: (f) => `The words belong together: ${q(`${f.name} BY`)}.`,
    bywhat: (f) => `After ${q(`${f.name} BY`)} the column is missing.`,
    groupagg: () => 'You group by a column. The counting stands after `SELECT`.',
    turn: (f, t) => `${q(f.got)} stands after the column, without a comma: ${q(`ORDER BY ${t.sum ?? t.when} ${f.got}`)}`,
    limit: () => 'After `LIMIT` stands one whole number, like `LIMIT 10`.',
    nocond: () => 'After `WHERE` the condition is missing: a column, a sign and a value.',
    half: (f) => `After ${q(f.word)} something is missing.`,
    twice: (f) => `${q(f.word)} joins two conditions. Before it, or after it, one is missing.`,
    halfsign: (f) => `After ${q(f.sign)} the value is missing.`,
    nocol: (f) => `Before ${q(f.sign)} the name of the column is missing.`,
    nosign: (f) => (f.col ? `What about ${q(f.col)}? Here a sign and a value are missing, like ${q(`${f.col} = …`)}` : 'A condition needs a column, a sign and a value.'),
    nosignin: (f) => `Between ${q(f.col)} and ${q(f.text)} the sign is missing: \`=\``,
    alone: (f) => f.word === 'AND' ? `After \`AND\` stands a whole condition: a column, a sign, and then ${q(f.text)}.` : `After ${q(f.word ?? 'OR')} the column has to be named again: ${q(`${f.col ?? 'column'} = ${f.text}`)}`,
    sign: (f) => `Turn the two signs round: ${q(f.sign)}, not ${q(f.got)}.`,
    thousands: (f) => `Write the number without anything between its digits: ${q(f.num)}, not ${q(f.got)}.`,
    null: (f) => `Nothing can be equal to \`NULL\`, so this fits no row at all. Write ${q(`${f.col ?? 'column'} IS ${f.not ? 'NOT ' : ''}NULL`)}.`,
    is: () => 'After `IS` comes `NULL` or `NOT NULL`. For a value, write `=`.',
    between: () => '`BETWEEN` needs two values with `AND` in the middle: `BETWEEN 100 AND 200`',
    inlist: () => "After `IN` comes a list in brackets: `IN ('…', '…')`",
    incomma: () => 'In the list after `IN`, a comma stands between two values.',
    andcomma: () => 'Conditions are not joined with a comma. Write `AND`, or `OR`.',
    andmissing: () => 'Between two conditions `AND` or `OR` is missing.',
    agg: (f) => `${q(f.got)} can't stand in \`WHERE\`: there, every row is looked at alone.`,
    more: (f) => `The query stops making sense at ${q(f.got)}. Look at what stands just before it.`,
};
/** @param {Object} f a fault */
export const faultSays = (f, table) => SAYS[f.kind](f, table);
/** The words of the database itself, for a mistake that this reader does not know. */
export function errorSays(message, table) {
    const m = String(message), near = /near "([^"]*)"/.exec(m), col = /no such column: (\S+)/.exec(m), tab = /no such table: (\S+)/.exec(m);
    if (col) return SAYS.column({ got: col[1], like: meant(col[1], table.columns.map((c) => c.name))?.v }, table);
    if (tab) return SAYS.table({ got: tab[1] }, table);
    if (/incomplete input/.test(m)) return 'The query is not finished yet: something is missing at its end.';
    if (near) return `The database stops at ${q(near[1])}. Look at what stands just before it.`;
    return `The database says: ${m}`;
}

/* ---------- What a query asks for, in plain words ---------- */
const money = (n) => Number(n).toLocaleString('en-US');
const list = (a, word = 'and') => (a.length < 2 ? a.join('') : `${a.slice(0, -1).join(', ')} ${word} ${a.at(-1)}`);

/** @returns {?string} null when there is a mistake, or something this workshop does not teach */
export function sentence(r, table) {
    if (r.faults.length || !r.from || r.deep || r.clauses.having || (r.clauses.group && !r.groups.length)) return null;
    const type = (c) => table.columns.find((x) => x.name === c)?.type ?? 'text', S = table.many;
    const val = (x) => (x.k === 'str' ? `'${x.v}'` : x.k === 'num' ? money(x.v) : x.k === 'col' ? x.v : x.text);
    const bare = (x) => (x.k === 'str' ? x.v : val(x));
    const SIGN = { number: { '=': 'is', '<>': 'is not', '>': 'is more than', '<': 'is less than' }, time: { '=': 'is', '<>': 'is not', '>': 'is after', '<': 'is before' }, text: { '=': 'is', '<>': 'is not', '>': 'comes after', '<': 'comes before', '>=': 'does not come before', '<=': 'does not come after' } };
    const cond = (c, outer) => {
        if (!c) return null;
        const l = c.l && (c.l.k === 'col' ? c.l.v : c.l.text), ty = c.l?.k === 'col' ? type(c.l.v) : 'number', no = c.not ? 'not ' : '';
        switch (c.k) {
            case 'and': return list(c.a.map((x) => cond(x, 'and')));
            case 'or': { const t = c.a.map((x) => cond(x, 'or')).join(', or '); return outer === 'and' ? `(${t})` : t; }
            case 'group': return `(${cond(c.x)})`;
            case 'not': return `it is not true that ${cond(c.x)}`;
            case 'cmp': if (['>=', '<='].includes(c.op) && ty !== 'text') return `${l} is ${ty === 'time' ? bare(c.r) : val(c.r)} or ${ty === 'time' ? (c.op === '>=' ? 'later' : 'earlier') : c.op === '>=' ? 'more' : 'less'}`;
                return `${l} ${SIGN[ty][c.op]} ${ty === 'time' ? bare(c.r) : val(c.r)}`;
            case 'between': return `${l} is ${no}from ${ty === 'time' ? bare(c.lo) : val(c.lo)} to ${ty === 'time' ? bare(c.hi) : val(c.hi)}, both included`;
            case 'in': return c.list ? `${l} is ${c.not ? 'not one of' : c.list.length > 1 ? 'one of' : ''} ${list(c.list.map(val), 'or')}`.replace('  ', ' ') : null;
            case 'like': {
                if (c.r.k !== 'str') return null;
                const p = c.r.v, core = p.replace(/^%|%$/g, ''), a = p.startsWith('%'), b = p.endsWith('%') && p.length > 1;
                if (core.includes('%') || core.includes('_') || !core) return `${l} ${c.not ? 'does not fit' : 'fits'} the pattern '${p}'`;
                const verb = a && b ? ['has', 'has no'] : a ? ['ends with', 'does not end with'] : b ? ['begins with', 'does not begin with'] : ['is', 'is not'];
                return `${l} ${verb[c.not ? 1 : 0]} '${core}'${a && b ? ' in it' : ''}`;
            }
            case 'null': return `${l} is ${c.not ? 'filled in' : 'empty'}`;
        }
        return null;
    };
    const w = r.where ? cond(r.where) : null;
    if (r.clauses.where && !w) return null;
    const which = w ? `the ${S} where ${w}` : `all ${S}`;
    let head;
    if (r.clauses.group && !r.aggregate) head = `Show every different ${list(r.groups)} once, from ${which}.`;
    else if (r.aggregate) {
        const say = r.items.map((x) => {
            if (!x.agg) return `one ${x.text}`;
            if (x.agg === 'count' && r.clauses.group && x.once) return `the number of different ${x.inner}s`.replace(/ss$/, 's');
            if (x.agg === 'count') return x.once ? `the number of different values of ${x.inner}` : x.inner === '*' ? `the number of ${S}` : `the number of ${S} that have a ${x.inner}`;
            return { sum: `the sum of ${x.inner}`, total: `the sum of ${x.inner}`, avg: `the average of ${x.inner}`, min: `the smallest ${x.inner}`, max: `the largest ${x.inner}` }[x.agg];
        });
        const only = r.items.length === 1 ? r.items[0] : null, plainly = only && !only.once && { count: only.inner === '*' ? 'Count' : `Count the ${only.inner} values that are filled in, in`, sum: `Add up the ${only.inner} of`, avg: `Give me the average ${only.inner} of`, min: `Give me the smallest ${only.inner} of`, max: `Give me the largest ${only.inner} of` }[only.agg];
        if (r.clauses.group) { // the column of the group needs no word of its own: it is what "for every" says
            const rest = r.items.map((x, i) => (r.groups.includes(x.col) ? null : say[i])).filter(Boolean);
            head = `For every ${list(r.groups)}, ${rest.length === 1 && r.items.find((x) => x.agg)?.agg === 'count' && r.items.find((x) => x.agg).inner === '*' ? `count ${which}` : `give me ${list(rest)}, from ${which}`}.`;
        } else head = plainly ? `${plainly} ${which}.` : `Give me ${list(say)}, for ${which}.`;
        if (only?.as) head += ` Call the number ${only.as}.`;
    } else {
        const names = r.items.some((x) => x.all) ? 'every column' : list(r.items.map((x) => (x.as ? `${x.text} (called ${x.as})` : x.text)));
        head = r.distinct ? `Show every different ${names} once, from ${which}.` : `Show ${names} of ${which}.`;
    }
    const sorts = r.order.map((o) => {
        const ty = o.col ? type(o.col) : 'number', n = o.col ?? (/^count\s*\(/i.test(o.text) ? 'number' : o.text);
        return ty === 'number' ? `the ${o.desc ? 'largest' : 'smallest'} ${n} first` : ty === 'time' ? `the ${o.desc ? 'latest' : 'earliest'} ${n} first` : `sorted by ${n}, ${o.desc ? 'Z to A' : 'A to Z'}`;
    });
    if (sorts.length) head += ` ${(sorts.join(', then ')).replace(/^./, (c) => c.toUpperCase())}.`;
    if (r.limit !== null) head += ` Only the first ${r.limit === 1 ? 'one' : r.limit}.`;
    return head;
}

/* ---------- How it looks ---------- */
const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
/** The code with colours, one string for every line. */
export function paint(code) {
    const css = (t, next) => (t.k === 'str' || t.k === 'name' ? 'k-v' : t.k === 'num' || t.k === 'ip' ? 'k-n' : t.k === 'note' ? 'k-c' : t.k === 'op' || t.k === 'sign' ? 'k-p' : t.k !== 'word' ? '' : KEYS.has(t.low) ? 'k-t' : FNS.has(t.low) && next?.v === '(' ? 'k-a' : '');
    const all = tokens(code);
    return all.map((t, i) => { const c = css(t, all[i + 1]); return t.v.split('\n').map((x) => (c && x ? `<i class="${c}">${esc(x)}</i>` : esc(x))).join('\n'); }).join('').split('\n');
}
/** Every part on a line of its own, the words of SQL in capitals. Nothing else changes. */
export function tidy(code) {
    const all = tokens(code), up = (t) => (t.k === 'word' && (KEYS.has(t.low) || (FNS.has(t.low) && t.fn)) ? t.v.toUpperCase() : t.v);
    const ts = all.filter((t) => t.k !== 'gap');
    ts.forEach((t, i) => { t.fn = ts[i + 1]?.v === '('; });
    if (ts.some((t) => t.k === 'note' || t.k === 'odd' || ((t.k === 'str' || t.k === 'name') && !shut(t)))) return all.map((t) => (t.k === 'gap' ? t.v : up(t))).join('');
    let out = '', depth = 0, held = false, part = '';
    ts.forEach((t, i) => {
        const prev = ts[i - 1], word = t.k === 'word';
        if (t.v === ')') depth--;
        const starts = !depth && word && CLAUSES.includes(t.low) && i > 0, joins = !depth && part === 'where' && word && (t.low === 'and' || t.low === 'or') && !(t.low === 'and' && held);
        if (word && t.low === 'between') held = true; else if (t.low === 'and') held = false;
        if (!depth && word && CLAUSES.includes(t.low)) part = t.low;
        const tight = !prev || [',', ')', ';', '.'].includes(t.v) || ['(', '.'].includes(prev.v) || (t.v === '(' && prev.k === 'word' && FNS.has(prev.low));
        out += starts ? '\n' : joins ? '\n  ' : tight ? '' : ' ';
        out += up(t);
        if (t.v === '(') depth++;
    });
    return out;
}
