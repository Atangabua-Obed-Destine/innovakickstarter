/* What a step of a Python workshop asks for, checked against what the program does: what it prints, what Python remembers,
   and where that comes from. And the one hint that helps next. The steps are data (database/data/workshops/*.json). */
import { read, uses, walk } from './python/read.js';
import { run, value, kindOf, repr, text, same, List, Tuple } from './python/run.js';
import { why, near, far } from './python/say.js';

const tick = (t) => `\`${t}\``, quote = (t) => `“${t}”`, plain = (t) => t.replace(/\s+/g, ' ').trim().toLowerCase(), bare = (t) => t.replace(/[\s:.,;!?]/g, '').toLowerCase();
const many = (x) => (x === undefined ? [] : [x].flat()), short = (v) => { const t = repr(v); return t.length > 40 ? `${t.slice(0, 37)}…` : t; };
/** The text of a goal with the values of now: Total: {total:,} FCFA */
export const filled = (t, names) => value(`f"""${t}"""`, names);
/** Every printed line, and the line of code that made it. */
export function printed(r) {
    const out = []; let open = null;
    for (const s of r.steps) {
        if (!s.out) continue;
        s.out.split('\n').forEach((t, i, all) => {
            if (i === all.length - 1 && t === '') { open = null; return; } // the end of a line, not a new one
            if (i === 0 && open) { open.text += t; open.lines.push(s.line); } else { open = { text: t, line: s.line, lines: [s.line], s: s.s }; out.push(open); }
        });
        if (s.out.endsWith('\n')) open = null;
    }
    return out;
}
const values = (r, name) => r.steps.flatMap((s) => s.made.filter((m) => m.name === name).map((m) => ({ v: m.value, s: s.s })));

const named = (s) => [...walk(s.x)].some((y) => y.t === 'name' && y.id !== 'print'), own = (s) => !['num', 'str'].includes(s.x?.t); // is there a name in it? is it worked out at all?
/** "from": the names a value has to come from; "*" is any name, "+" any calculation. */
const comes = (from, s) => many(from).every((n) => (n === '*' ? named(s) : n === '+' ? own(s) : uses(s.t === 'aug' ? s : s.x, n)));

/* ---------- one goal ---------- */
/** @returns {{ok: boolean, why?: string, line?: number, got?: *}} */
export function judge(g, r) {
    if (g.stops) return r.error?.type === g.stops && (!g.at || uses(r.error.s, g.at)) ? { ok: true, line: r.error.line } : g.or && judge(g.or, r).ok ? { ok: true } : { ok: false, why: r.error ? 'other' : 'runs' };
    if (g.var) {
        const all = values(r, g.var), want = g.is === undefined ? undefined : value(g.is, r.names), kinds = many(g.type);
        if (!all.length) return { ok: false, why: 'none' };
        if (g.is !== undefined && want === undefined) return { ok: false, why: 'wait' };
        const fits = (x) => (g.is === undefined || (same(x.v, want) && typeof x.v !== 'object')) && (!kinds.length || kinds.includes(kindOf(x.v))) && (!g.like || new RegExp(g.like, 'iu').test(text(x.v)));
        const last = all.at(-1), good = (g.last ? [last] : all).filter(fits);
        if (good.length) return good.some((x) => comes(g.from, x.s)) ? { ok: true, line: good.at(-1).s.line } : { ok: false, why: 'typed', line: good.at(-1).s.line, got: good.at(-1).v };
        const got = last.v, kind = kindOf(got), at = { ok: false, line: last.s.line, got, s: last.s };
        if (kind === 'builtin_function_or_method') return { ...at, why: 'brackets' };
        if (got instanceof Tuple || got instanceof List) return { ...at, why: 'comma' };
        return { ...at, why: kinds.length && !kinds.includes(kind) ? 'type' : 'value' };
    }
    const want = filled(g.prints, r.names), all = printed(r), fit = [want, g.also && filled(g.also, r.names)].filter((t) => t).map(plain); // "also": already as nice as a later step wants it
    if (want === undefined) return { ok: false, why: 'wait' };
    const good = all.filter((l) => fit.includes(plain(l.text))), said = { want };
    if (good.length) {
        const typed = many(g.uses).find((n) => !good.some((l) => uses(l.s, n)));
        if (typed) return { ok: false, why: good.some((l) => named(l.s)) ? 'other' : 'typed', line: good[0].line, name: typed };
        const rest = g.once ? all.filter((l) => new RegExp(g.once, 'iu').test(l.text) && !good.includes(l)) : [];
        if (rest.length || (g.once && good.length > 1)) return { ok: false, why: 'twice', line: (rest[0] ?? good[1]).line };
        return { ok: true, line: good.at(-1).line };
    }
    const raw = plain(g.prints.replace(/\{([^{}:]+)[^{}]*\}/g, '{$1}')), noF = all.find((l) => plain(l.text.replace(/\{\s*([^{}:]+?)\s*(?::[^{}]*)?\}/g, '{$1}')) === raw || /\{\s*[\p{L}_]\w*\s*(:,)?\s*\}/u.test(l.text));
    if (noF) return { ok: false, why: 'nof', line: noF.line };
    const late = all.find((l) => [...walk(l.s)].some((y) => y.t === 'f' && y.parts.some((p) => p.x?.t === 'tuple')));
    if (late) return { ok: false, why: 'late', line: late.line, name: /\{(\w+)/.exec(g.prints)?.[1] };
    const word = /\{[\p{L}_]\w*[}:]/u.test(g.prints) && all.find((l) => bare(l.text) === bare(g.prints.replace(/\{([^{}:]+)[^{}]*\}/g, '$1')));
    if (word) return { ok: false, why: 'quoted', line: word.line, name: /\{([^{}:]+)/.exec(g.prints)?.[1] };
    const first = /^[^{]*[\p{L}]{3}/u.exec(g.prints)?.[0], close = all.find((l) => bare(l.text) === bare(want)) ?? (first && all.findLast((l) => bare(l.text).startsWith(bare(first.split(' ')[0])))) ?? all.findLast((l) => far(plain(l.text), plain(want)) <= plain(want).length * 0.4);
    if (close) return { ok: false, why: 'near', line: close.line, got: close.text, ...said };
    return { ok: false, why: 'none', ...said };
}

/* ---------- the hint that helps next ---------- */
const WHY = {
    typed(g, x) {
        const from = many(g.from).filter((n) => n !== '*' && n !== '+').map(tick).join(' and ');
        if (!g.var) return `It looks right, but it is typed by hand. Use the name ${tick(x.name)}, then it stays right when the value changes.`;
        if (typeof x.got === 'string') return `${tick(short(x.got))} is right, but you typed it yourself. Let Python make it from ${from}: then it works for every text.`;
        return `The number is right, but you worked it out yourself. Let Python do it${from ? ` with ${from}: then it stays right when ${many(g.from).length > 1 ? 'they change' : 'it changes'}` : many(g.from).includes('*') ? ' with the names: then it stays right when they change' : ''}.`;
    },
    other: (g, x) => `It prints the right thing, but this step needs the name ${tick(x.name)} in it.`,
    late: (g, x) => `In the { }, the colon comes first, then the comma: ${tick(`{${x.name}:,}`)}.`,
    twice: () => 'There are two of these lines now. Change the old one instead of adding another.',
    nof: () => 'The `f` before the quotes is missing, so Python prints the { } as they stand: `f"…"`.',
    quoted: (g, x) => `${tick(x.name)} stands inside the quotes, so Python prints the word. Without quotes, or in { } in an f-text, it prints the value.`,
    near: (g, x) => `Your program prints ${quote(x.got)}. It should print ${quote(x.want)}.`,
    brackets: (g, x) => `After the name of the command the brackets are missing: ${tick(`.${x.got.name}()`)}. Without them it is not carried out.`,
    comma: (g, x) => (kindOf(x.got) === 'tuple' ? `The comma makes several values of it: ${tick(short(x.got))}. Write the number without a comma. For decimals, Python uses a point.` : `${tick(g.var)} has several values now: ${tick(short(x.got))}. It should be one.`),
    value: (g, x) => `${tick(g.var)} is ${tick(short(x.got))} now.${/^[\d."']/.test(g.is ?? '') && !/[*+/-]/.test(g.is) ? ` It should be ${tick(g.is)}.` : ''}`,
    type(g, x) {
        const [want] = many(g.type), got = kindOf(x.got), n = tick(g.var), own = tick(short(x.got)), line = x.s?.x;
        if (got === 'str' && ['int', 'float'].includes(want)) return /^\s*\d+(\.\d+)?\s*$/.test(x.got) ? `${n} is text, because of the quotes: ${own}. Python can't calculate with it. Write the number without quotes.` : line?.t === 'str' ? `${n} is only the text ${own}. What stands in quotes, Python does not work out. Take the quotes away.` : `${n} is still text: ${own}. It should be a number.`;
        if (got === 'str' && want === 'bool') return `${own} in quotes is only a text. Let Python compare the two, without quotes.`;
        if (got === 'float' && want === 'int') return x.typed ? `In Python, a point begins the decimals: ${own}. Write the number without a point.` : `${n} is ${own}, a decimal number. ${line && [...walk(line)].some((y) => y.op === '/') ? `A single ${tick('/')} always gives one. For a whole number, use ${tick('//')}.` : line && [...walk(line)].some((y) => y.id === 'float') ? `${tick('float()')} makes one. For a whole number, use ${tick('int()')}.` : 'As soon as one decimal number is in a calculation, the result is one as well. Use whole numbers only.'}`;
        if (want === 'str') return `${n} is a number here. Put it in quotes, so that it is text.`;
        return `${n} is ${own} now. That is not the right kind of value.`;
    },
};
/** Made, but not kept: customer.strip() without customer = */
function lostWork(g, r) {
    const want = g.is === undefined ? undefined : value(g.is, r.names), loose = r.steps.filter((s) => s.s.t === 'expr' && s.value !== undefined && s.value !== null);
    const root = (x) => (x.t === 'call' && x.f.t === 'attr' ? root(x.f.a) : x.id);
    return loose.find((s) => ['call', 'bin', 'cmp'].includes(s.s.x.t) && want !== undefined && same(s.value, want)) ?? loose.findLast((s) => s.s.x.t === 'call' && s.s.x.f.t === 'attr' && root(s.s.x) === g.var && !same(s.value, r.names.get(g.var) ?? null));
}
function hintFor(g, x, r, code, mine) {
    if (g.var) {
        const lost = x.why === 'value' || x.why === 'none' ? lostWork(g, r) : null;
        if (lost) return { say: `This line makes ${tick(short(lost.value))}, but does not keep it. Write ${tick(`${g.var} =`)} before it.`, line: lost.line };
        if (x.why === 'none') {
            const like = near(g.var, [...r.names.keys()]);
            if (like && !mine.has(like.word)) return { say: `You called it ${tick(like.word)}. This step needs the name ${tick(g.var)}, letter by letter.`, line: values(r, like.word)[0].s.line };
            const note = r.body.find((s) => s.t === 'note' && !s.x && s.target.id === g.var);
            if (note) return { say: 'A name gets its value with `=`, not with `:`.', line: note.line };
        }
        if (x.why === 'type') x.typed = /^\s*[\w ]+=\s*\d+\.\d+\s*$/.test(code.split('\n')[x.line - 1] ?? '');
    }
    return { say: g.hints?.[x.why]?.replace('{v}', x.got === undefined ? '' : short(x.got)) ?? WHY[x.why]?.(g, x) ?? g.hint, line: x.line ?? null };
}

/**
 * One look at the program: what it does, which goals are reached, and the first thing to put right.
 *
 * @param {Object[]} before the steps that were done already: what is meant to stay has to be there still
 * @returns {{done: boolean[], ok: boolean, r: Object, hint: ?{say: string, line: ?number, key: string}}}
 */
export function look(step, code, before = []) {
    const r = run(code), seen = step.goals.map((g) => judge(g, r)), done = seen.map((x) => x.ok), n = seen.findIndex((x) => !x.ok);
    const meant = step.goals.some((g, i) => g.stops && done[i]) && r.error; // here Python is supposed to stop
    let hint = null;
    const almost = r.error && !meant && step.goals[n]?.var && step.goals.some((g) => g.stops === r.error.type); // it stops as it should, but with another name
    if ((r.error || r.beyond) && !meant && !almost) { const w = why(r, code), own = step.stop?.find((x) => new RegExp(x.on).test(code.split('\n')[w.line - 1])); hint = own ? { ...w, say: own.say } : w; }
    else if (n >= 0) hint = { ...hintFor(step.goals[n], seen[n], r, code, new Set(before.flatMap((s) => s.goals.map((g) => g.var)))), key: `${n} ${seen[n].why}` };
    else if (!meant) for (const s of before) {
        const g = s.goals.find((x) => x.stays && !judge(x, r).ok);
        if (g) { hint = { say: `This step is right, but something from before is gone: ${g.say} (${s.name}). Put it back, or press “Start this step again”.`, line: null, key: `lost ${s.key}` }; break; }
    }
    return { done, ok: !hint, r, hint };
}
/** The next step that still has something to do: who writes ahead does not have to do it twice. */
export function next(steps, at, code) {
    let n = at + 1;
    while (n < steps.length && !steps[n].alone && look(steps[n], code).ok) n++;
    return n;
}

/* ---------- where the next line belongs ---------- */
const lineOf = (code, at) => code.slice(0, at).split('\n').length;
/** "total =" is the last line that gives total a value; "print Total" the last one that prints something with this word. */
export function find(code, what) {
    const body = read(code).body, name = /^(\w+) =$/.exec(what)?.[1];
    return body.findLast((s) => (name ? [...(s.targets ?? []), s.target].some((t) => t?.id === name) : s.t === 'expr' && s.x.t === 'call' && s.x.f.id === 'print' && code.slice(s.at, s.to).includes(what.replace(/^print /, '')))) ?? null;
}
/** An empty line where the next thing goes. @returns {{code: string, at: number, line: number}} */
export function place(code, put) {
    const [how, what] = Object.entries(put)[0], s = how === 'end' ? null : many(what).map((w) => find(code, w)).find(Boolean), rows = code.split('\n');
    const from = !s ? rows.findLastIndex((l) => l.trim()) + 1 : how === 'before' ? lineOf(code, s.at) - 1 : lineOf(code, s.to); // so many lines stand above it
    const free = how === 'before' && s ? from > 0 && !rows[from - 1].trim() && rows.slice(0, from).some((l) => l.trim()) : rows[from] !== undefined && !rows[from].trim();
    const line = how === 'before' && s && free ? from - 1 : from;
    if (!free) rows.splice(line, 0, '');
    else rows[line] = '';
    return { code: rows.join('\n'), at: rows.slice(0, line).reduce((n, l) => n + l.length + 1, 0), line: line + 1 };
}
/** The part of a line that this step changes; "$" is its end. @returns {?{from: number, to: number, line: number}} */
export function part(code, what, pick) {
    const s = find(code, what);
    if (!s) return null;
    if (pick === '$') return { from: s.to, to: s.to, line: lineOf(code, s.to) };
    const own = code.slice(s.at, s.to), at = pick ? own.indexOf(pick) : -1, x = s.x, inside = x?.t === 'call' && s.t === 'expr' && x.args.length ? [x.args[0].at, x.args.at(-1).to] : [s.at, s.to];
    return at >= 0 ? { from: s.at + at, to: s.at + at + pick.length, line: s.line } : { from: inside[0], to: inside[1], line: s.line };
}
/** The words of Python in a program, for the end: print(), int(), .strip(), f"…", // */
export function wordsOf(code) {
    const out = new Set();
    for (const x of walk(read(code).body)) {
        if (x.t === 'call') out.add(x.f.t === 'attr' ? `.${x.f.name}()` : `${x.f.id ?? ''}()`);
        if (x.t === 'f') out.add('f"…"');
        if (x.t === 'bin') out.add(x.op);
        if (x.t === 'cmp') x.ops.forEach((o) => out.add(o));
    }
    return [...out];
}
