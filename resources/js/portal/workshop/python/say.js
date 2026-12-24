/* Python in plain words: what a line does, with the values it works with, and why Python stops at a line. Code in a
   sentence stands between two ` signs. */
import { walk, Beyond } from './read.js';
import { kindOf, repr, text, known, methods, List, Tuple } from './run.js';

const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const tick = (t) => `\`${t}\``, list = (xs) => (xs.length < 2 ? xs.join('') : `${xs.slice(0, -1).join(', ')} and ${xs.at(-1)}`);

/* ---------- colours: the same letters as in the editor, line by line ---------- */
const PIECE = /#[^\n]*|([rRfFbB]{0,2})("""[\s\S]*?(?:"""|$)|'''[\s\S]*?(?:'''|$)|"(?:\\.|[^"\\\n])*"?|'(?:\\.|[^'\\\n])*'?)|\d[\d_]*(?:\.\d*)?|\.\d+|[\p{L}_][\p{L}\p{N}_]*|[^\s\p{L}\d]/gu;
const KEY = new Set(['True', 'False', 'None', 'and', 'or', 'not', 'in', 'is', 'if', 'else', 'pass', 'import', 'from', 'def', 'return', 'for', 'while']);
/** @returns {string[]} one piece of HTML for every line */
export function paint(code) {
    const out = [''];
    const put = (cls, t) => t.split('\n').forEach((x, n) => { if (n) out.push(''); if (x) out[out.length - 1] += cls ? `<i class="${cls}">${esc(x)}</i>` : esc(x); });
    const go = (part) => {
        let last = 0;
        for (const m of part.matchAll(PIECE)) {
            const t = m[0], after = part.slice(m.index + t.length);
            put('', part.slice(last, m.index)); last = m.index + t.length;
            if (t[0] === '#') put('k-c', t);
            else if (m[2] !== undefined) {
                if (!/f/i.test(m[1])) { put('k-v', t); continue; }
                put('k-t', m[1]);
                for (const [x, , inner, rest] of m[2].matchAll(/(\{(?!\{)([^{}:!\n]*)([^{}\n]*)\})|\{\{|\}\}|[^{}]+|[{}]/g)) if (inner === undefined) put('k-v', x); else { put('k-p', '{'); go(inner); put('k-p', `${rest}}`); }
            } else if (/^[\d.]/.test(t) && t !== '.') put('k-n', t);
            else if (/^[\p{L}_]/u.test(t)) put(KEY.has(t) ? 'k-t' : /^\s*\(/.test(after) ? 'k-a' : '', t);
            else put('k-p', t);
        }
        put('', part.slice(last));
    };
    go(code);
    return out;
}
const KINDS = { int: 'whole number', float: 'decimal number', str: 'text', bool: 'True or False', NoneType: 'nothing', tuple: 'several values', list: 'list', type: 'kind of value' };
export const kind = (v) => KINDS[kindOf(v)] ?? 'a command, not a value';
/** The same for a sentence: a whole number, text */
const aKind = (v) => (typeof v === 'string' ? 'text' : typeof v === 'boolean' ? 'an answer, True or False' : v === null ? 'nothing' : v instanceof Tuple || v instanceof List ? 'several values' : KINDS[kindOf(v)] ? `a ${kind(v)}` : 'a command');
/** A value with its spaces at the ends made visible. */
export function view(v) {
    const t = repr(v), cut = t.length > 60 ? `${t.slice(0, 57)}…` : t;
    if (typeof v !== 'string') return paint(cut).join(' ');
    const q = cut[0], inner = cut.slice(1, cut.at(-1) === q ? -1 : undefined), dots = (s) => (s ? `<u>${'·'.repeat(s.length)}</u>` : ''), [, a, b, c] = /^( *)(.*?)( *)$/s.exec(inner);
    return `<i class="k-v">${q}${dots(a)}${esc(b)}${dots(c)}${cut.at(-1) === q ? q : ''}</i>`;
}
const short = (v) => { const t = repr(v); return t.length > 40 ? `${t.slice(0, 37)}…` : t; };

/* ---------- what a line does ---------- */
const DOES = {
    strip: 'takes the spaces at both ends away', lstrip: 'takes the spaces at the beginning away', rstrip: 'takes the spaces at the end away',
    lower: 'makes every letter small', upper: 'makes every letter a capital', title: 'gives every word a capital letter', capitalize: 'gives the first word a capital letter',
};
const OPS = { '+': 'adds', '-': 'takes away', '*': 'multiplies by', '/': 'divides by', '//': 'divides by', '%': 'divides and keeps the rest of', '**': 'raises to the power' };
/** A calculation with the values in place of the names: price * bags becomes 32000 * 2 */
function filled(x, code, names) {
    let t = code.slice(x.at, x.to);
    for (const n of [...walk(x)].filter((y) => y.t === 'name' && names.has(y.id)).sort((a, b) => b.at - a.at)) t = t.slice(0, n.at - x.at) + short(names.get(n.id)) + t.slice(n.to - x.at);
    return t.length > 70 ? '' : t;
}
/** customer.strip().title() → what it begins with, and what is done to it one after the other */
function chain(x) {
    const does = []; let y = x;
    while (y.t === 'call' && y.f.t === 'attr') {
        const name = y.f.name, [a, b] = y.args;
        does.unshift(DOES[name] && !y.args.length ? DOES[name] : name === 'replace' && a?.t === 'str' && b?.t === 'str' ? (b.v === '' ? (a.v === ' ' ? 'takes out every space' : `takes out every ${repr(a.v)}`) : `puts ${repr(b.v)} in place of every ${repr(a.v)}`) : `does ${tick(`.${name}()`)} with it`);
        y = y.f.a;
    }
    return does.length ? { from: y, does } : null;
}
function work(x, v, names, code) {
    if (['num', 'str', 'const'].includes(x.t) || (x.t === 'un' && x.a.t === 'num')) return null;
    const c = chain(x), value = (y) => (y.t === 'name' && names.has(y.id) ? tick(short(names.get(y.id))) : tick(code.slice(y.at, y.to)));
    if (c) return `Python ${list([`reads ${value(c.from)}`, ...c.does])}`;
    if (x.t === 'call' && x.f.t === 'name' && x.args.length === 1) {
        const a = x.args[0], inner = a.t === 'name' && names.has(a.id) ? names.get(a.id) : a.v;
        if (x.f.id === 'int' && typeof inner === 'string') return `Python makes a whole number of the text ${tick(repr(inner))}`;
        if (x.f.id === 'float' && typeof inner === 'string') return `Python makes a decimal number of the text ${tick(repr(inner))}`;
        if (x.f.id === 'int') return `Python works out ${tick(filled(a, code, names))} and cuts off what stands after the point`;
        if (x.f.id === 'str') return `Python makes a text of ${value(a)}`;
        if (x.f.id === 'type') return `Python looks at what kind of value ${value(a)} is`;
    }
    const f = filled(x, code, names), own = code.slice(x.at, x.to);
    if (x.t === 'cmp') return `Python asks: ${tick(f || own)}? The answer is ${tick(short(v))}`;
    if (x.t === 'name') return `Python looks up ${tick(x.id)}`;
    if (x.t === 'f') return 'Python puts the values into the text';
    return f && f !== own ? `Python works out ${tick(own)}, here ${tick(f)}` : `Python works out ${tick(own)}`;
}
/** @param {Object} step of a run  @param {Map} names what Python remembered before this line */
export function words({ s, made, value }, names, code) {
    if (s.t === 'assign' || (s.t === 'note' && s.x)) {
        if (made.length !== 1) return `Python remembers ${list(made.map((m) => `${tick(m.name)} = ${tick(short(m.value))}`))}.`;
        const { name, value: v } = made[0], w = work(s.x, v, names, code), old = names.has(name) && repr(names.get(name)) !== repr(v) ? names.get(name) : undefined;
        if (v instanceof Tuple && s.x.bare) return `${tick(name)} gets several values, because of the comma: ${tick(short(v))}.`;
        if (!w) return `Python remembers ${tick(short(v))} under the name ${tick(name)}. It is ${aKind(v)}.${old !== undefined ? ` Before, it was ${tick(short(old))}.` : ''}`;
        return `${w}${s.x.t === 'cmp' ? `, and ${tick(name)} remembers it` : `. ${tick(name)} is now ${tick(short(v))}`}.${old !== undefined ? ` The old value ${tick(short(old))} is gone.` : ''}`;
    }
    if (s.t === 'note') return `This line gives ${tick(s.target.id ?? 'the name')} no value. Did you mean ${tick('=')} instead of ${tick(':')}?`;
    if (s.t === 'aug') { const name = made[0].name, by = filled(s.x, code, names); return `${tick(name)} was ${tick(short(names.get(name)))}. Python ${s.op === '-' ? `takes ${tick(by)} away` : `${OPS[s.op]} ${tick(by)}`}. Now it is ${tick(short(value))}.`; }
    if (s.t !== 'expr') return '';
    const x = s.x;
    if (x.t === 'call' && x.f.t === 'name' && x.f.id === 'print') {
        if (!x.args.length) return 'Python prints an empty line.';
        const f = x.args.find((a) => a.t === 'f'), parts = f ? f.parts.filter((p) => typeof p !== 'string') : [];
        if (f && x.args.length === 1) {
            if (!parts.length) return 'Python prints the text. There is nothing in { } yet that it could put in.';
            const seen = parts.filter((p) => p.x.t === 'name' && names.has(p.x.id)).map((p) => `${tick(p.x.id)} is ${tick(short(names.get(p.x.id)))}`);
            return `Python puts the values into the text${seen.length ? `: ${list([...new Set(seen)])}` : ''}.${parts.some((p) => p.spec?.[0] === ',') ? ' `:,` writes a comma between the thousands.' : ''}`;
        }
        if (x.args.length === 1) return x.args[0].t === 'str' ? 'Python prints the text as it stands, without its quotes.' : x.args[0].t === 'name' ? `Python prints the value of ${tick(x.args[0].id)}, not its name.` : `Python works out ${tick(code.slice(x.args[0].at, x.args[0].to))} first, then prints the result.`;
        return `Python prints ${list(x.args.map((a) => (a.t === 'str' ? 'the text' : a.t === 'name' ? `the value of ${tick(a.id)}` : 'the result of the calculation')))}, with a space between them.`;
    }
    if (x.t === 'call' && x.f.t === 'attr' && typeof value === 'string') return `Python makes ${tick(short(value))} here, but does not keep it. ${x.f.a.t === 'name' ? `To keep it, write ${tick(`${x.f.a.id} = `)} before it.` : 'Give it a name with `=`.'}`;
    if (x.t === 'name') return `This line changes nothing. To see the value of ${tick(x.id)}, print it.`;
    if (x.t === 'cmp') return `Python compares the two. The answer, ${tick(short(value))}, is not kept.${x.ops[0] === '==' ? ' To give a name a value, one `=` is enough.' : ''}`;
    return 'Python works this out, but keeps nothing and prints nothing.';
}

/* ---------- why Python stops ---------- */
export function far(a, b) { // how many letters are different; two that changed places count once
    const d = Array.from({ length: a.length + 1 }, (_, i) => [i, ...Array(b.length).fill(0)]);
    for (let j = 0; j <= b.length; j++) d[0][j] = j;
    for (let i = 1; i <= a.length; i++) for (let j = 1; j <= b.length; j++) {
        d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) d[i][j] = Math.min(d[i][j], d[i - 2][j - 2] + 1);
    }
    return d[a.length][b.length];
}
/** The word that was probably meant. @returns {?{word: string, same: boolean}} same: only capitals are different */
export function near(word, all) {
    const same = all.find((w) => w !== word && w.toLowerCase() === word.toLowerCase());
    if (same) return { word: same, same: true };
    const best = all.map((w) => ({ w, d: far(word.toLowerCase(), w.toLowerCase()) })).filter((x) => x.w !== word && x.d <= (Math.min(word.length, x.w.length) < 6 && word[0] !== x.w[0] ? 1 : Math.min(word.length, x.w.length) < 4 ? 1 : 2) && x.d < x.w.length - 1).sort((a, b) => a.d - b.d)[0];
    return best ? { word: best.w, same: false } : null;
}
const given = (body) => body.flatMap((s) => (s.t === 'assign' ? s.targets : s.target ? [s.target] : []).flatMap((x) => (x.t === 'name' ? [{ name: x.id, line: s.line }] : (x.xs ?? []).filter((y) => y.t === 'name').map((y) => ({ name: y.id, line: s.line })))));
const row = (code, line) => code.split('\n')[line - 1] ?? '';
const PUT = '`"', END = '"`';

function name(e, r) {
    const n = e.name, tool = methods.includes(n) && [...walk(e.s)].find((x) => x.t === 'call' && x.f.id === n);
    if (tool) return `${tick(`.${n}()`)} stands behind the value, with a dot: ${tick(`${tool.args[0]?.id ?? ''}.${n}()`)}.`;
    const all = given(r.body), later = all.find((x) => x.name === n && x.line > e.line), like = near(n, [...r.names.keys(), ...known, 'True', 'False', 'None']);
    if (later) return `${tick(n)} gets its value in line ${later.line}, but line ${e.line} already needs it. Python works from top to bottom, so the line with the value has to stand first.`;
    if (all.some((x) => x.name === n && x.line === e.line)) return `${tick(n)} has no value yet, so Python can't work with it here. It needs one in a line above.`;
    if (like?.same) return `Python sees capitals and small letters as different. Write ${tick(like.word)}, not ${tick(n)}.`;
    if (like) return `Python does not know ${tick(n)}. Did you mean ${tick(like.word)}?`;
    const x = e.s.x, alone = e.s.t === 'assign' ? x.t === 'name' && x.id === n : x?.t === 'call' && x.args.some((a) => a.t === 'name' && a.id === n);
    return alone ? `Python does not know the name ${tick(n)}. If it is a text, put it in quotes: ${PUT}${n}${END}.` : `Nothing is called ${tick(n)} yet. A name gets its value with ${tick('=')}, in a line above this one.`;
}
function mixed(e, r, code) {
    const { op, a, b } = e, node = [...walk(e.s)].reverse().find((x) => (x.t === 'bin' && x.op === op) || (x.t === 'cmp' && x.ops.includes(op)) || (x.t === 'un' && x.op === op)) ?? e.s;
    const sides = node.t === 'bin' ? [node.a, node.b] : node.t === 'cmp' ? [node.a, node.bs[0]] : node.t === 'aug' ? [node.target, node.x] : [node.a, null];
    const call = (x, v) => (!x ? 'this' : x.t === 'name' ? tick(x.id) : tick(code.slice(x.at, x.to).slice(0, 40) || repr(v)));
    if ([a, b].some((v) => v !== null && kindOf(v) === 'builtin_function_or_method')) return `After the name of the command the brackets are missing. Without ${tick('()')} it is not carried out.`;
    if (b === null && node.t === 'un') return `${call(sides[0], a)} is ${aKind(a)}, so it can't have a minus sign.`;
    if (a === null || b === null) return 'One side of this calculation has no value. `print()` shows something, but gives nothing back.';
    const words = typeof a === 'string' ? [sides[0], a, sides[1], b] : typeof b === 'string' ? [sides[1], b, sides[0], a] : null;
    const many = [[sides[0], a], [sides[1], b]].find(([x, v]) => v instanceof Tuple && x?.t === 'name'), from = many && r.steps.findLast((s) => s.s.x?.bare && s.made.some((m) => m.name === many[0].id));
    if (from) return { say: `The comma makes several values of ${tick(many[0].id)}: ${tick(short(many[1]))}. Decimals are written with a point, and between thousands stands nothing.`, line: from.line };
    if (!words) return `${call(sides[0], a)} is ${aKind(a)} and ${call(sides[1], b)} is ${aKind(b)}. Python can't put the two together with ${tick(op)}.`;
    const [t, tv, n, nv] = words, spare = t?.t === 'name' && r.steps.find((s) => s.s.t === 'expr' && s.s.x.t === 'call' && s.s.x.f.id === 'int' && s.s.x.args[0]?.id === t.id);
    if (spare) return { say: `This line makes a whole number of ${tick(t.id)}, but does not keep it. Write ${tick(`${t.id} =`)} before it.`, line: spare.line };
    if (t?.t === 'str' && r.names.has(tv)) return `In quotes, ${tick(tv)} is only a word. Take the quotes away, then Python uses its value.`;
    if (typeof nv === 'string') return `Both sides are text. With text, Python can't do ${tick(op)}.`;
    if (op === '+' && t?.t === 'str' && !/^\s*[\d.]+\s*$/.test(tv)) return `${tick('+')} joins text only with text, and ${call(n, nv)} is a number. In ${tick('print()')}, put a comma between them instead of ${tick('+')}.`;
    const clean = /^\s*[-+]?\d+\s*$/.test(tv), fix = t?.t === 'name' ? (clean ? ` Make a number of it with ${tick(`int(${t.id})`)}.` : ' First it has to become a number.') : clean ? ' Without the quotes it is a number.' : '';
    return `${call(t, tv)} is text${t?.t === 'name' ? ` (${tick(short(tv))})` : ''}, and ${call(n, nv)} is a number. Python does not mix the two by itself.${fix}`;
}
const CRASH = {
    name, mixed,
    zero: () => 'Python can\'t divide by 0.',
    int: (e, r) => { const t = e.v.trim(); return r.names.has(t) ? `In quotes, ${tick(t)} is only a word. Take the quotes away, then Python uses its value.` : t === '' ? '`int()` has nothing to read: the text is empty.' : /^[-+]?\d*\.\d+$/.test(t) ? `${tick(repr(e.v))} has a point in it, and ${tick('int()')} reads whole numbers only. ${tick('float()')} reads numbers with a point.` : !/\d/.test(t) ? `${tick('int()')} reads only digits, and in ${tick(repr(e.v))} there are none.` : `${tick('int()')} reads only digits, and ${tick(repr(e.v))} has something else in it${/\s/.test(t) ? ': spaces' : ''}${/[^\d\s]/.test(t) ? `${/\s/.test(t) ? ' and' : ':'} ${tick([...new Set(t.replace(/[\d\s]/g, ''))].join(' '))}` : ''}. Take that out first.`; },
    float: (e) => `${tick('float()')} reads only a number, and ${tick(repr(e.v))} has something else in it.`,
    format: (e, r, code) => (e.kind === 'str' ? `${tick(':,')} writes commas into a number, but this value is still text. Make a number of it first, with ${tick('int()')}.` : 'What stands after the `:` in the { } does not fit. For commas between the thousands, write a colon and a comma, with no space between them: `:,`.'),
    attribute: (e) => {
        const like = e.kind === 'str' ? near(e.name, methods) : null, before = [...walk(e.s)].find((x) => x.t === 'attr' && x.name === e.name)?.a;
        if (e.kind.startsWith('builtin') && before) return `After ${tick(before.name ? `.${before.name}` : before.id)} the brackets are missing: ${tick(before.name ? `.${before.name}()` : `${before.id}()`)}.`;
        if (known.includes(e.name)) return `${tick(`${e.name}()`)} does not stand behind the value, but around it: ${tick(`${e.name}(${before?.id ?? '…'})`)}.`;
        if (like) return like.same ? `Write it with small letters: ${tick(`.${like.word}()`)}.` : `Text has no ${tick(`.${e.name}`)}. Did you mean ${tick(`.${like.word}()`)}?`;
        return methods.includes(e.name) ? `${tick(`.${e.name}()`)} works with text, and here it stands after ${aKind({ int: 0n, float: 0, bool: true, NoneType: null }[e.kind] ?? new List([]))}.` : `There is no ${tick(`.${e.name}`)} for this value.`;
    },
    count: (e) => (e.name === 'replace' ? `${tick('.replace()')} needs two things: what it looks for, and what comes in its place. To take something out, the second one is an empty text: ${tick('.replace("F", "")')}.` : /takes no arguments/.test(e.text) ? `Nothing belongs in the brackets of ${tick(`.${e.name.split('.').pop()}()`)}.` : `The number of things in the brackets of ${tick(`${e.name.split('.').pop()}()`)} is not right.`),
    call: (e, r) => { const own = e.name && given(r.body).find((x) => x.name === e.name); return own && known.includes(e.name) ? `In line ${own.line} you gave the name ${tick(e.name)} to a value. Now Python no longer finds the command ${tick(`${e.name}()`)}. Choose another name there.` : 'Before the bracket `(` something is missing: a comma, or a sign like `*`.'; },
    argument: (e) => (e.v !== undefined ? `${tick(`${e.name}()`)} can't work with ${aKind(e.v)}.` : 'What stands in these brackets is not what this command needs.'),
    keyword: (e) => `${tick('print()')} does not know ${tick(`${e.name}=`)}. To give a name a value, write a line of its own.`,
    unpack: () => 'Left and right of the `=` there have to be equally many things.',
    item: (e) => (kindOf(e.v) === 'builtin_function_or_method' ? 'After the name of a command come round brackets: `print(…)`.' : 'There is nothing at this place. Python begins to count at 0.'),
};
const TIMES = { '\u00d7': '*', '\u2715': '*', '\u00f7': '/', '\u2013': '-', '\u2014': '-', '\u2212': '-' };
const SLIP = {
    unquoted(e, code) {
        const line = code.slice(e.at).split('\n')[0], q = /["']/.exec(line)[0], other = q === '"' ? "'" : '"';
        if (e.name.startsWith('triple')) return 'This text begins with three quotes. It needs three at its end, too.';
        if (/\\$/.test(line.slice(0, line.lastIndexOf(q)))) return `A ${tick('\\')} before the quote makes it part of the text. Take the ${tick('\\')} away.`;
        const before = code.slice(code.lastIndexOf('\n', e.at - 1) + 1, e.at);
        if ((before.match(new RegExp(q, 'g')) ?? []).length % 2 === 0 && before.includes(q) && /^['"]\s*[),]*\s*$/.test(line)) return q === "'" ? 'The `\'` inside the word already ends the text. Put double quotes around it: `"…"`.' : 'Here is one quote too many, or the one at the beginning of the text is missing.';
        if (/^['"]\s*[),]*\s*$/.test(line)) return 'The quote at the beginning of this text is missing.';
        return line.slice(1).includes(other) ? `This text begins with ${tick(q)} and ends with ${tick(other)}. Both have to be the same.` : `The quote at the end of the text is missing. A text begins and ends with ${tick(q)}.`;
    },
    unclosed: (e) => `The bracket ${tick(e.got)} is opened here and never closed. Put ${tick({ '(': ')', '[': ']', '{': '}' }[e.got])} where it ends.`,
    unmatched: (e) => `Here is one ${tick(e.got)} too many, or its ${tick({ ')': '(', ']': '[', '}': '{' }[e.got])} is missing.`,
    mismatch: (e) => (e.want === '{' ? `In the text, a ${tick('{')} is not closed. Put ${tick('}')} right after the name.` : `${tick(e.want)} is closed with ${tick(e.got)}. The two have to fit together: ${tick('( )')} or ${tick('{ }')}.`),
    comma(e, code) { return beside(e, code, true); },
    print: (e, code) => `${tick('print')} needs round brackets: ${tick(`print(${row(code, e.line).trim().replace(/^\w+\s*/, '').replace(/^\{(.*)\}$/, '$1') || '…'})`)}.`,
    stuck(e, code) {
        const [, digits, rest] = /^([\d._]+)(.*)$/.exec(e.got), t = row(code, e.line);
        if (new RegExp(`^\\s*${e.got}[\\w ]*=`).test(t)) return `A name can't begin with a digit. Put the word first: ${tick(rest.replace(/^_/, '') + digits)}.`;
        return /^x[\d(]?/i.test(rest) && /^x/i.test(rest) && !/^x[a-z]/i.test(rest) ? 'For “times”, Python uses `*`, not `x`.' : `Only digits belong to a number. Take ${tick(rest)} away.`;
    },
    gapnumber: (e, code) => { const t = /\d+(?: +\d+)+/.exec(row(code, e.line))?.[0]; return `A number has no spaces in it${t ? `: ${tick(t.replaceAll(' ', ''))}, not ${tick(t)}` : ''}.`; },
    zeros: () => 'A whole number does not begin with 0.',
    number: () => 'This number is not complete.',
    char: (e) => (TIMES[e.got] ? `Python does not know the sign ${tick(e.got)}. Write ${tick(TIMES[e.got])}.` : /[\p{C}\p{Z}]/u.test(e.got) ? 'There is a sign here that you can\'t see. Delete the space before the mark and type it again.' : `Python does not know the sign ${tick(e.got)}. In a text it needs quotes around it.`),
    backslash: () => 'The sign `\\` does not belong here. Take it away.',
    target(e, code) {
        const t = row(code, e.line).trim(), m = /^([^=]+)=([^=]+)$/.exec(t), [left, right] = m ? [m[1].trim(), m[2].trim()] : [];
        if (e.sign) return 'Here a `:` does not fit. A name gets its value with `=`.';
        if (m && /^[\p{L}_][\w\p{L}]*(-[\p{L}_][\w\p{L}]*)+$/u.test(left)) return `Python reads ${tick('-')} as minus. In a name, use ${tick('_')}: ${tick(left.replaceAll('-', '_'))}.`;
        if (m && /^[\p{L}_][\w\p{L}]*$/u.test(right)) return `Turn it around. The name stands left of the ${tick('=')}, the value right: ${tick(`${right} = ${left}`)}.`;
        return 'Left of the `=` stands one name, nothing else. The value or the calculation comes after the `=`.';
    },
    argument: (e) => (/follows keyword/.test(e.text) ? 'What gets a name in the brackets, like `sep="-"`, comes last.' : 'In these brackets stands what the command works with. To give a name a value, write a line of its own.'),
    else: () => 'A line with `if` needs an `else`, too. You don\'t need it here.',
    indent: () => 'This line begins with a space. Here, every line begins at the very left.',
    brace: (e, code) => (/unmatched '\)'/.test(e.text) ? `In the text, a ${tick('{')} is closed with ${tick(')')}. It needs ${tick('}')}.` : !/\{[^}]*["']/.test(row(code, e.line)) ? 'Something in the { } is not right. Between them stands a name, and after it `:,` at most.' : `In the text, a ${tick('{')} is not closed. Put ${tick('}')} right after the name.`),
    nofield: () => 'Between `{` and `}` the name is missing.',
    lonebrace: () => 'In the text stands a `}` without its `{`.',
    conversion: () => 'After the name in the { } comes a `:`, not a `!`.',
    odd: (e, code) => beside(e, code, false),
};
/** Two things stand beside each other that don't go together. */
function beside(e, code, inside) {
    const t = row(code, e.line), a = e.before, b = { v: e.got, k: e.tok }, more = code.slice(e.at), next = more.slice(b.v.length).trim();
    const raw = (x) => (x ? code.slice(x.at, x.to) : ''), one = /^(?:[\p{L}_][\w\p{L}]*|"[^"\n]*"|'[^'\n]*'|[\d.]+)/u.exec(more)?.[0] ?? '';
    const words = ['name', 'key'], own = new Set([...code.matchAll(/^\s*([\p{L}_][\w\p{L}]*)\s*=/gmu)].map((m) => m[1])), rest = t.slice(e.at - code.lastIndexOf('\n', e.at - 1) - 1).trim();
    if (a?.v === '%' || (b.v === '%' && a?.k === 'num')) return 'In Python, `%` does not mean percent. For 5 %, multiply by 5 and divide by 100.';
    if (b.k === 'name' && methods.includes(b.v) && /^\s*\(/.test(more.slice(b.v.length)) && (a?.v === ')' || own.has(a?.v))) return `Before ${tick(`${b.v}()`)} the dot is missing: ${tick(`${a.v === ')' ? '' : a.v}.${b.v}()`)}.`;
    if (a?.k === 'name' && a.v !== 'print' && known.includes(a.v) && !own.has(a.v) && ['name', 'num', 'str', 'f'].includes(b.k)) return `${tick(a.v)} needs round brackets: ${tick(`${a.v}(${rest.replace(/\)+$/, '')})`)}.`;
    if (a?.k === 'name' && b.k === 'name' && ![a.v, b.v].some((x) => own.has(x) || known.includes(x)) && !/["']/.test(t)) {
        if (/^\s*print\s*\(/.test(t)) return `Text needs quotes: ${PUT}${t.replace(/^\s*print\s*\(/, '').replace(/\)\s*$/, '').trim()}${END}.`;
        if (!t.includes('=')) return `To print a text, write ${tick(`print("${t.trim()}")`)}.`;
    }
    if (b.v === '.') return a?.v === '.' ? 'One dot is enough.' : 'Before the dot, the name of the value is missing.';
    if (['nl', 'end'].includes(b.k)) return !a ? 'Something is missing in this line.' : a.v === '.' ? 'After the dot, the name of the command is missing.' : `After the ${tick(raw(a))} something is missing.`;
    if ('$?!`'.includes(b.v)) return `The sign ${tick(b.v)} does not belong here. If it is part of a text, put the text in quotes.`;
    if (a?.k === 'num' && b.k === 'num') return SLIP.gapnumber(e, code);
    if (b.k === 'name' && /^x$/i.test(b.v) && /^[\w("']/.test(next) && a) return 'For “times”, Python uses `*`, not `x`.';
    if (a?.k === 'name' && /^x$/i.test(a.v) && ['num', 'name'].includes(b.k) && /[\w)]\s*x\s*$/i.test(code.slice(0, e.at))) return 'For “times”, Python uses `*`, not `x`.';
    if (a?.k === 'name' && b.k === 'str' && /^f$/i.test(a.v)) return 'Between the `f` and the quotes there is no space: `f"…"`.';
    if (a?.k === 'name' && ['str', 'f'].includes(b.k)) return near(a.v, ['print']) || a.v === 'print' ? SLIP.print({ line: e.line }, code) : `Between ${tick(raw(a))} and the text something is missing: brackets, a comma, or a sign.`;
    if (words.includes(b.k) && !inside && a && words.concat('num').includes(a.k) && new RegExp(`^[^=]*\\b${a.v}\\s+${b.v}\\b[^=(]*=`).test(t)) return `A name can't have a space in it. Join the words with ${tick('_')}: ${tick(/^[^=]+/.exec(t)[0].trim().replace(/\s+/g, '_'))}.`;
    if (a?.k === 'num' && b.k === 'name') return `Only digits belong to a number. Take ${tick(b.v)} away, or put the whole text in quotes.`;
    if (b.k === 'key' && /^\s*=/.test(more.slice(b.v.length)) && !/=/.test(t.slice(0, t.indexOf(b.v)))) return `${tick(b.v)} is a word that Python keeps for itself. Choose another name.`;
    if (words.includes(a?.k) && words.includes(b.k) && /=\s*[^"']*$/.test(code.slice(code.lastIndexOf('\n', e.at - 1) + 1, e.at)) && !inside && !own.has(a.v)) return `If this is a text, it needs quotes: ${PUT}${t.slice(t.indexOf('=') + 1).trim()}${END}.`;
    if (b.v === '=') return a?.v === '=' ? 'One `=` is enough to give a name a value.' : !a || a.k === 'nl' ? 'Before the `=` a name is missing.' : a.k === 'op' && a.to === e.at - 1 ? `Between ${tick(a.v)} and ${tick('=')} there is no space: ${tick(`${a.v}=`)}.` : 'The `=` does not fit at this place.';
    if (a?.v === '=' && ['>', '<'].includes(b.v)) return `First ${tick(b.v)}, then ${tick('=')}: ${tick(`${b.v}=`)}.`;
    if (b.v === ':') return inside || /\(/.test(t.slice(0, t.indexOf(':'))) ? 'Here a `:` does not fit. In these brackets a comma stands between two things.' : 'Here a `:` does not fit. A name gets its value with `=`.';
    if (b.v === ',') return 'Here is one comma too many, or something is missing before it.';
    if (a && (a.k === 'str' || a.k === 'f') && b.k === 'name' && inside && /^[\p{L}_][\w\p{L}]*"/u.test(more)) return 'The quote inside the text already ends it. For quotes in a text, use the other kind: `\'…"…"…\'`.';
    if (inside && a && one) return `Between ${tick(raw(a).slice(0, 30))} and ${tick(one.slice(0, 30))} a comma is missing.`;
    if (a && one) return `Between ${tick(raw(a).slice(0, 30))} and ${tick(one.slice(0, 30))} something is missing, or one of the two is too much.`;
    return `Python can't read this line. Look at it sign by sign, around ${tick(b.v.slice(0, 20))}.`;
}
/** Slips around an f-text, whatever Python calls them. */
function inText(e, code) {
    const t = row(code, e.line), at = e.at - code.lastIndexOf('\n', e.at - 1) - 1, open = /\bf(["'])[^"'{]*(?:\{[^{}"']*\}[^"'{]*)*\{[^}"']*\1/i.exec(t);
    if (/^[^"']*\bf\s*\{/.test(t)) return 'After the `f` come quotes, and the whole text stands between them: `f"…"`.';
    return open && at >= open.index && at <= open.index + open[0].length ? 'In the text, a `{` is not closed. Put `}` right after the name.' : null;
}
/** @returns {{say: string, line: number, key: string}} why Python stops, and what to do about it */
export function why(r, code) {
    const e = r.beyond ?? r.error, line = e.line;
    if (e instanceof Beyond) {
        const what = e.what, t = row(code, line);
        if (what === 'input()') return { say: '`input()` would ask somebody at the keyboard. Here, write the text they would type, in quotes.', line, key: 'beyond' };
        if (new RegExp(`^\\s*${what.replace(/\W/g, '\\$&')}\\s*=`).test(t)) return { say: `${tick(what)} is a word that Python keeps for itself. Choose another name.`, line, key: 'kept' };
        return { say: `${tick(what)} is something this page does not know. You don't need it for this step: there is a simpler way.`, line, key: 'beyond' };
    }
    const got = e.kind && SLIP[e.kind] ? inText(e, code) ?? SLIP[e.kind](e, code) : CRASH[e.why]?.(e, r, code) ?? 'Python stops at this line. Read it once more, sign by sign.', { say, line: at = line } = got.say ? got : { say: got };
    return { say, line: at, key: `stop ${e.kind ?? e.why} ${e.got ?? e.name ?? ''}` };
}
/** The last line of what Colab would show. */
export const last = (r) => (r.error ? `${r.error.type}: ${r.error.text}` : '');
export { text };
