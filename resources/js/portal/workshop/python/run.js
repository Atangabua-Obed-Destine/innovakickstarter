/* Works through the lines that read.js found, one after the other, and writes down what each line prints and what Python
   remembers after it. Whole numbers are BigInt, decimal numbers are numbers, so the results are those of real Python;
   tests/js/workshop-python.test.mjs compares them. */
import { read, Beyond } from './read.js';

/** The program stops here. */
export class Crash extends Error {
    constructor(type, text, more = {}) { super(text); Object.assign(this, { type, text, line: 0, ...more }); }
}
export class Tuple { constructor(xs) { this.xs = xs; } }
export class List { constructor(xs) { this.xs = xs; } }
export class Kind { constructor(name) { this.name = name; } }
export class Tool { constructor(name, call, of = null) { this.name = name; this.call = call; this.of = of; } }
const stop = (type, text, more) => { throw new Crash(type, text, more); };

/* ---------- values ---------- */
export const kindOf = (v) => (v === null ? 'NoneType' : typeof v === 'bigint' ? 'int' : typeof v === 'number' ? 'float' : typeof v === 'string' ? 'str' : typeof v === 'boolean' ? 'bool' : v instanceof Tuple ? 'tuple' : v instanceof List ? 'list' : v instanceof Kind ? 'type' : 'builtin_function_or_method');
const whole = (v) => typeof v === 'bigint' || typeof v === 'boolean', num = (v) => whole(v) || typeof v === 'number';
const int = (v) => (typeof v === 'boolean' ? BigInt(v) : v), float = (v) => Number(int(v));
const chars = (s) => Array.from(s);
export function floatText(x) {
    if (Number.isNaN(x)) return 'nan';
    if (!Number.isFinite(x)) return x > 0 ? 'inf' : '-inf';
    if (x === 0) return Object.is(x, -0) ? '-0.0' : '0.0';
    const [m, e] = Math.abs(x).toExponential().split('e'), d = m.replace('.', ''), n = Number(e), sign = x < 0 ? '-' : '';
    if (n < -4 || n >= 16) return `${sign}${d[0]}${d.length > 1 ? `.${d.slice(1)}` : ''}e${n < 0 ? '-' : '+'}${String(Math.abs(n)).padStart(2, '0')}`;
    if (n < 0) return `${sign}0.${'0'.repeat(-n - 1)}${d}`;
    return `${sign}${d.slice(0, n + 1).padEnd(n + 1, '0')}.${d.slice(n + 1) || '0'}`;
}
export function repr(v) {
    if (v === null) return 'None';
    if (typeof v === 'string') {
        const q = v.includes("'") && !v.includes('"') ? '"' : "'";
        return q + chars(v).map((c) => ({ '\\': '\\\\', '\n': '\\n', '\t': '\\t', '\r': '\\r', [q]: `\\${q}` }[c] ?? (c < ' ' || c === '\x7f' ? `\\x${c.charCodeAt(0).toString(16).padStart(2, '0')}` : c === '\u00a0' ? '\\xa0' : c))).join('') + q;
    }
    if (typeof v === 'boolean') return v ? 'True' : 'False';
    if (typeof v === 'number') return floatText(v);
    if (v instanceof Tuple) return `(${v.xs.map(repr).join(', ')}${v.xs.length === 1 ? ',' : ''})`;
    if (v instanceof List) return `[${v.xs.map(repr).join(', ')}]`;
    if (v instanceof Kind) return `<class '${v.name}'>`;
    if (v instanceof Tool) return v.of !== null ? `<built-in method ${v.name} of ${kindOf(v.of)} object at 0x7f3a5c1e2b70>` : `<built-in function ${v.name}>`;
    return String(v);
}
export const text = (v) => (typeof v === 'string' ? v : repr(v));
const truth = (v) => !(v === null || v === false || v === 0n || v === 0 || v === '' || (v instanceof Tuple || v instanceof List ? !v.xs.length : false));

/* ---------- decimal numbers, exactly ---------- */
/** x = top / bottom, both whole. */
function fraction(x) {
    const b = new DataView(new ArrayBuffer(8)); b.setFloat64(0, Math.abs(x)); const bits = b.getBigUint64(0), e = Number(bits >> 52n), m = bits & 0xfffffffffffffn;
    const top = e ? m | 0x10000000000000n : m, p = (e || 1) - 1075;
    return p >= 0 ? [top << BigInt(p), 1n] : [top, 1n << BigInt(-p)];
}
/** Rounded to n places the way Python does it: from the exact value, and a half goes to the even neighbour. */
function places(x, n) {
    let [top, bottom] = fraction(x);
    if (n >= 0) top *= 10n ** BigInt(n); else bottom *= 10n ** BigInt(-n);
    let q = top / bottom; const r = (top % bottom) * 2n;
    if (r > bottom || (r === bottom && q % 2n === 1n)) q++;
    return q;
}
function fixed(x, n) {
    const minus = x < 0 || Object.is(x, -0) ? '-' : '';
    if (!Number.isFinite(x)) return Number.isNaN(x) ? 'nan' : `${minus}inf`;
    const d = String(places(x, n)).padStart(n + 1, '0');
    return minus + (n ? `${d.slice(0, -n)}.${d.slice(-n)}` : d);
}
const thousands = (s, sep) => { const m = /^(-?)(\d+)(.*)$/s.exec(s); return m ? m[1] + m[2].replace(/\B(?=(\d{3})+(?!\d))/g, sep) + m[3] : s; };
/** f"{x:,.2f}" */
export function format(v, spec) {
    if (spec === '') return text(v);
    const kind = kindOf(v), m = /^(?:(.)?([<>=^]))?([-+ ])?(#)?(0)?(\d+)?([,_])?(?:\.(\d+))?([a-zA-Z%])?$/su.exec(spec);
    if (!['int', 'float', 'str', 'bool'].includes(kind)) stop('TypeError', `unsupported format string passed to ${kind}.__format__`, { why: 'format' });
    if (!m) stop('ValueError', `Invalid format specifier '${spec}' for object of type '${kind}'`, { why: 'format' });
    let [, fill, side, sign, alt, zero, width, sep, dots, type] = m, body;
    if (sep && type && !'dfF%eEgG'.includes(type) && !(sep === '_' && 'boxX'.includes(type))) stop('ValueError', `Cannot specify '${sep}' with '${type}'.`, { why: 'format', kind });
    const unknown = () => stop('ValueError', `Unknown format code '${type}' for object of type '${kind}'`, { why: 'format', kind });
    if (alt || (type && 'bcoxXneEgG'.includes(type))) throw new Beyond(`the format ${spec}`, 0);
    if (typeof v === 'string') {
        if (type && type !== 's') unknown();
        if (sep) stop('ValueError', `Cannot specify '${sep}' with 's'.`, { why: 'format', kind });
        if (sign) stop('ValueError', `${sign === ' ' ? 'Space' : 'Sign'} not allowed in string format specifier`, { why: 'format', kind });
        body = dots === undefined ? v : chars(v).slice(0, Number(dots)).join('');
        if (zero) fill ??= '0';
    } else {
        if (typeof v === 'boolean' && !type && !sep && !dots) { if (!zero && !sign) { body = width ? String(int(v)) : 'True'; } v = int(v); } // as real Python does it
        v = typeof v === 'boolean' ? int(v) : v;
        if (typeof v === 'bigint' && (!type || type === 'd')) {
            if (dots !== undefined) stop('ValueError', 'Precision not allowed in integer format specifier', { why: 'format', kind });
            body = String(v);
        } else if (type === 'f' || type === 'F') body = fixed(Number(v), dots === undefined ? 6 : Number(dots));
        else if (type === '%') body = `${fixed(Number(v) * 100, dots === undefined ? 6 : Number(dots))}%`;
        else if (!type && typeof v === 'number') { if (dots !== undefined) throw new Beyond(`the format ${spec}`, 0); body = floatText(v); }
        else unknown();
        if (sep) body = thousands(body, sep);
        if (sign && sign !== '-' && !body.startsWith('-')) body = sign + body;
        if (zero) { fill ??= '0'; side ??= '='; }
        side ??= '>';
    }
    const gap = Math.max(0, Number(width ?? 0) - chars(body).length); fill ??= ' ';
    if (side === '=') { const s = /^[-+ ]?/.exec(body)[0]; if (sep && fill === '0' && gap) throw new Beyond(`the format ${spec}`, 0); return s + fill.repeat(gap) + body.slice(s.length); }
    if (side === '^') return fill.repeat(Math.floor(gap / 2)) + body + fill.repeat(Math.ceil(gap / 2));
    return side === '>' ? fill.repeat(gap) + body : body + fill.repeat(gap);
}

/* ---------- calculations ---------- */
const LIMIT = 1e6;
const operands = (op, a, b) => stop('TypeError', `unsupported operand type(s) for ${op}: '${kindOf(a)}' and '${kindOf(b)}'`, { why: 'mixed', op, a, b });
export function math(op, a, b, sign = op) {
    if (num(a) && num(b)) {
        const ints = whole(a) && whole(b), x = ints ? int(a) : float(a), y = ints ? int(b) : float(b);
        if (['/', '//', '%'].includes(op) && float(b) === 0) stop('ZeroDivisionError', op === '/' ? (ints ? 'division by zero' : 'float division by zero') : op === '%' ? (ints ? 'integer modulo by zero' : 'float modulo by zero') : ints ? 'integer division or modulo by zero' : 'float floor division by zero', { why: 'zero' });
        switch (op) {
            case '+': return x + y;
            case '-': return x - y;
            case '*': return x * y;
            case '/': return float(a) / float(b);
            case '//': { if (!ints) { const m = math('%', a, b); let q = (x - m) / y; const f = Math.floor(q); q = q - f > 0.5 ? f + 1 : f; return q === 0 ? (x / y < 0 || Object.is(x / y, -0) ? -0 : 0) : q; } const q = x / y; return x % y !== 0n && (x < 0n) !== (y < 0n) ? q - 1n : q; }
            case '%': { const m = x % y; if (ints) return m !== 0n && (m < 0n) !== (y < 0n) ? m + y : m; if (m === 0) return y < 0 ? -0 : 0; return (m < 0) !== (y < 0) ? m + y : m; }
            case '**': {
                if (ints && y >= 0n) { if (y > 2000n || String(x).length * Number(y) > 5000) throw new Beyond('a number this large', 0); return x ** y; }
                if (float(a) === 0 && float(b) < 0) stop('ZeroDivisionError', '0.0 cannot be raised to a negative power', { why: 'zero' });
                if (float(a) < 0 && !Number.isInteger(float(b))) throw new Beyond('a root of a negative number', 0);
                return float(a) ** float(b);
            }
            default: throw new Beyond(op, 0);
        }
    }
    if (op === '+') {
        if (typeof a === 'string' && typeof b === 'string') return big(a + b);
        if (a instanceof List && b instanceof List) return new List([...a.xs, ...b.xs]);
        if (a instanceof Tuple && b instanceof Tuple) return new Tuple([...a.xs, ...b.xs]);
        if (typeof a === 'string') stop('TypeError', `can only concatenate str (not "${kindOf(b)}") to str`, { why: 'mixed', op, a, b });
        if (a instanceof List || a instanceof Tuple) stop('TypeError', `can only concatenate ${kindOf(a)} (not "${kindOf(b)}") to ${kindOf(a)}`, { why: 'mixed', op, a, b });
    }
    const many = (v) => typeof v === 'string' || v instanceof List || v instanceof Tuple;
    if (op === '*' && (many(a) || many(b))) {
        const [s, n] = many(a) ? [a, b] : [b, a];
        if (!whole(n)) stop('TypeError', `can't multiply sequence by non-int of type '${kindOf(many(a) ? b : a)}'`, { why: 'mixed', op, a, b });
        const times = Math.max(0, Number(int(n))), size = (typeof s === 'string' ? s.length : s.xs.length) * times;
        if (size > LIMIT) throw new Beyond('a text this long', 0);
        return typeof s === 'string' ? s.repeat(times) : new s.constructor(Array.from({ length: times }, () => s.xs).flat());
    }
    if (op === '%' && typeof a === 'string') { if (/%/.test(a.replaceAll('%%', ''))) throw new Beyond('% between a text and a value', 0); stop('TypeError', 'not all arguments converted during string formatting', { why: 'mixed', op, a, b }); }
    return operands(sign, a, b);
}
const big = (s) => { if (s.length > LIMIT) throw new Beyond('a text this long', 0); return s; };
export function same(a, b) {
    if (num(a) && num(b)) return whole(a) && whole(b) ? int(a) === int(b) : typeof a !== typeof b && (whole(a) || whole(b)) ? (whole(a) ? int(a) == b : a == int(b)) : a === b; // eslint-disable-line eqeqeq
    if ((a instanceof List && b instanceof List) || (a instanceof Tuple && b instanceof Tuple)) return a.xs.length === b.xs.length && a.xs.every((x, i) => same(x, b.xs[i]));
    if (a instanceof Kind && b instanceof Kind) return a.name === b.name;
    return a === b;
}
function order(op, a, b) {
    const by = (x, y) => ({ '<': x < y, '>': x > y, '<=': x <= y, '>=': x >= y }[op]);
    if (num(a) && num(b)) return by(int(a), int(b));
    if (typeof a === 'string' && typeof b === 'string') { const x = chars(a), y = chars(b); for (let i = 0; i < Math.min(x.length, y.length); i++) if (x[i] !== y[i]) return by(x[i].codePointAt(0), y[i].codePointAt(0)); return by(x.length, y.length); }
    if (a?.xs && a.constructor === b?.constructor) { for (let i = 0; i < Math.min(a.xs.length, b.xs.length); i++) if (!same(a.xs[i], b.xs[i])) return order(op, a.xs[i], b.xs[i]); return by(a.xs.length, b.xs.length); }
    return stop('TypeError', `'${op}' not supported between instances of '${kindOf(a)}' and '${kindOf(b)}'`, { why: 'mixed', op, a, b });
}
function compare(op, a, b) {
    if (op === '==') return same(a, b);
    if (op === '!=') return !same(a, b);
    if (op === 'is' || op === 'is not') return (a === b) === (op === 'is');
    if (op === 'in' || op === 'not in') {
        let r;
        if (typeof b === 'string') { if (typeof a !== 'string') stop('TypeError', `'in <string>' requires string as left operand, not ${kindOf(a)}`, { why: 'mixed', op, a, b }); r = b.includes(a); }
        else if (b?.xs) r = b.xs.some((x) => same(x, a));
        else stop('TypeError', `argument of type '${kindOf(b)}' is not iterable`, { why: 'mixed', op, a, b });
        return r === (op === 'in');
    }
    return order(op, a, b);
}

/* ---------- what Python can do with a value ---------- */
const BLANK = /^[\s\x1c-\x1f\x85]+|[\s\x1c-\x1f\x85]+$/g;
const upper = (c) => c.toUpperCase(), lower = (c) => c.toLowerCase(), letter = (c) => /\p{L}/u.test(c);
const cased = (c) => letter(c) && upper(c) !== lower(c);
const wants = (name, args, min, max = min) => {
    if (args.length < min) stop('TypeError', min === max ? (min === 1 ? `${name}() takes exactly one argument (${args.length} given)` : `${name} expected ${min} arguments, got ${args.length}`) : `${name} expected at least ${min} argument${min === 1 ? '' : 's'}, got ${args.length}`, { why: 'count', name });
    if (args.length > max) stop('TypeError', max === 0 ? `${name}() takes no arguments (${args.length} given)` : min === max && max === 1 ? `${name}() takes exactly one argument (${args.length} given)` : min === max ? `${name} expected ${max} arguments, got ${args.length}` : `${name} expected at most ${max} argument${max === 1 ? '' : 's'}, got ${args.length}`, { why: 'count', name });
};
const wantText = (name, v, n) => { if (typeof v !== 'string') stop('TypeError', `${name}() argument ${n} must be str, not ${kindOf(v) === 'NoneType' ? 'None' : kindOf(v)}`, { why: 'argument', name, v }); };
const trim = (s, set, left, right) => {
    if (set === undefined || set === null) { const t = s.replace(BLANK, ''), l = /^[\s\x1c-\x1f\x85]*/.exec(s)[0], r = /[\s\x1c-\x1f\x85]*$/.exec(s)[0]; return t === '' ? '' : (left ? '' : l) + t + (right ? '' : r); }
    let c = chars(s); if (left) while (c.length && set.includes(c[0])) c.shift(); if (right) while (c.length && set.includes(c.at(-1))) c.pop(); return c.join('');
};
const stripper = (name, l, r) => (s, a) => { wants(name, a, 0, 1); if (a[0] !== undefined && a[0] !== null && typeof a[0] !== 'string') stop('TypeError', `${name} arg must be None or str`, { why: 'argument' }); return trim(s, a[0], l, r); };
const pad = (name, put) => (s, a) => { wants(name, a, 1, 2); const n = Math.max(0, Number(int(a[0])) - chars(s).length); return put(s, n, a[1] ?? ' '); };
const title = (s) => { let before = false; return chars(s).map((c) => { const is = cased(c), out = is ? (before ? lower(c) : upper(c)) : c; before = is; return out; }).join(''); };
const TEXT = {
    strip: stripper('strip', true, true), lstrip: stripper('lstrip', true, false), rstrip: stripper('rstrip', false, true),
    lower: (s, a) => { wants('str.lower', a, 0); return lower(s); }, upper: (s, a) => { wants('str.upper', a, 0); return upper(s); }, casefold: (s, a) => { wants('str.casefold', a, 0); return lower(s); },
    title: (s, a) => { wants('str.title', a, 0); return title(s); }, capitalize: (s, a) => { wants('str.capitalize', a, 0); const c = chars(s); return c.length ? upper(c[0]) + lower(c.slice(1).join('')) : ''; },
    swapcase: (s, a) => { wants('str.swapcase', a, 0); return chars(s).map((c) => (upper(c) === c ? lower(c) : upper(c))).join(''); },
    replace: (s, a) => { if (a.length < 2) stop('TypeError', `replace() takes at least 2 positional arguments (${a.length} given)`, { why: 'count', name: 'replace' }); wants('replace', a, 2, 3); wantText('replace', a[0], 1); wantText('replace', a[1], 2); if (a[2] === undefined || int(a[2]) < 0n) return big(s.replaceAll(a[0], () => a[1])); let n = Number(int(a[2])), out = s, from = 0; while (n-- > 0) { const i = out.indexOf(a[0], from); if (i < 0) break; out = out.slice(0, i) + a[1] + out.slice(i + a[0].length); from = i + a[1].length + (a[0] ? 0 : 1); } return out; },
    split: (s, a) => { if (a[0] === undefined || a[0] === null) return new List(trim(s, undefined, true, true).split(/\s+/).filter(Boolean)); if (typeof a[0] !== 'string') stop('TypeError', `must be str or None, not ${kindOf(a[0])}`, { why: 'argument' }); if (!a[0]) stop('ValueError', 'empty separator'); const xs = s.split(a[0]), n = a[1] === undefined ? -1 : Number(int(a[1])); return new List(n < 0 || xs.length <= n + 1 ? xs : [...xs.slice(0, n), xs.slice(n).join(a[0])]); },
    join: (s, a) => { wants('str.join', a, 1); const xs = typeof a[0] === 'string' ? chars(a[0]) : a[0]?.xs ?? stop('TypeError', 'can only join an iterable'); xs.forEach((x, i) => { if (typeof x !== 'string') stop('TypeError', `sequence item ${i}: expected str instance, ${kindOf(x)} found`); }); return xs.join(s); },
    startswith: (s, a) => { wants('startswith', a, 1); return s.startsWith(a[0]); }, endswith: (s, a) => { wants('endswith', a, 1); return s.endsWith(a[0]); },
    find: (s, a) => { wants('find', a, 1); wantText('find', a[0], 1); const i = s.indexOf(a[0]); return BigInt(i < 0 ? -1 : chars(s.slice(0, i)).length); },
    index: (s, a) => { wants('index', a, 1); wantText('index', a[0], 1); const i = s.indexOf(a[0]); if (i < 0) stop('ValueError', 'substring not found'); return BigInt(chars(s.slice(0, i)).length); },
    count: (s, a) => { wants('count', a, 1); wantText('count', a[0], 1); return BigInt(a[0] ? s.split(a[0]).length - 1 : chars(s).length + 1); },
    isdigit: (s, a) => { wants('str.isdigit', a, 0); return s !== '' && /^\p{Nd}+$/u.test(s); }, isnumeric: (s) => s !== '' && /^\p{N}+$/u.test(s), isdecimal: (s) => s !== '' && /^\p{Nd}+$/u.test(s),
    isalpha: (s) => s !== '' && chars(s).every(letter), isalnum: (s) => s !== '' && chars(s).every((c) => /[\p{L}\p{N}]/u.test(c)), isspace: (s) => s !== '' && /^\s+$/.test(s),
    isupper: (s) => chars(s).some(cased) && upper(s) === s, islower: (s) => chars(s).some(cased) && lower(s) === s, istitle: (s) => chars(s).some(cased) && title(s) === s,
    zfill: (s, a) => { wants('str.zfill', a, 1); const m = /^[-+]?/.exec(s)[0]; return m + s.slice(m.length).padStart(Number(int(a[0])) - m.length, '0'); },
    ljust: pad('ljust', (s, n, c) => s + c.repeat(n)), rjust: pad('rjust', (s, n, c) => c.repeat(n) + s), center: pad('center', (s, n, c) => { const l = Math.floor(n / 2) + (n % 2 && (chars(s).length + n) % 2 ? 1 : 0); return c.repeat(l) + s + c.repeat(n - l); }),
    removeprefix: (s, a) => { wants('str.removeprefix', a, 1); return s.startsWith(a[0]) ? s.slice(a[0].length) : s; }, removesuffix: (s, a) => { wants('str.removesuffix', a, 1); return a[0] && s.endsWith(a[0]) ? s.slice(0, -a[0].length) : s; },
};
/** Python has these too; the page does not. */
const MORE = { str: 'encode expandtabs format format_map isascii isidentifier isprintable maketrans partition rfind rindex rpartition rsplit splitlines translate'.split(' '), int: 'as_integer_ratio bit_count bit_length conjugate denominator from_bytes imag is_integer numerator real to_bytes'.split(' '), float: 'as_integer_ratio conjugate fromhex hex imag is_integer real'.split(' '), list: 'append clear copy count extend index insert pop remove reverse sort'.split(' '), tuple: ['count', 'index'], bool: [] };
MORE.bool = MORE.int;
export const methods = Object.keys(TEXT);

function toInt(a) {
    wants('int', a, 0, 2);
    if (a.length > 1) throw new Beyond('int() with two values', 0);
    const v = a.length ? a[0] : 0n;
    if (whole(v)) return int(v);
    if (typeof v === 'number') { if (!Number.isFinite(v)) stop(Number.isNaN(v) ? 'ValueError' : 'OverflowError', Number.isNaN(v) ? 'cannot convert float NaN to integer' : 'cannot convert float infinity to integer'); return BigInt(Math.trunc(v)); }
    if (typeof v !== 'string') stop('TypeError', `int() argument must be a string, a bytes-like object or a real number, not '${kindOf(v)}'`, { why: 'argument', name: 'int', v });
    const t = trim(v, undefined, true, true);
    if (!/^[-+]?\d+(_\d+)*$/.test(t)) stop('ValueError', `invalid literal for int() with base 10: ${repr(v)}`, { why: 'int', v });
    const n = BigInt(t.replaceAll('_', '').replace(/^[-+]/, '')); return t[0] === '-' ? -n : n;
}
function toFloat(a) {
    wants('float', a, 0, 1);
    const v = a.length ? a[0] : 0;
    if (num(v)) return float(v);
    if (typeof v !== 'string') stop('TypeError', `float() argument must be a string or a real number, not '${kindOf(v)}'`, { why: 'argument', name: 'float', v });
    const t = trim(v, undefined, true, true);
    if (/^[-+]?(\d+(_\d+)*\.?(\d+(_\d+)*)?|\.\d+(_\d+)*)([eE][-+]?\d+)?$/.test(t)) return Number(t.replaceAll('_', ''));
    const w = /^([-+]?)(inf|infinity|nan)$/i.exec(t); if (w) return (w[1] === '-' ? -1 : 1) * (/nan/i.test(w[2]) ? NaN : Infinity);
    return stop('ValueError', `could not convert string to float: ${repr(v)}`, { why: 'float', v });
}
const each = (name, v) => v?.xs ?? (typeof v === 'string' ? chars(v) : stop('TypeError', `'${kindOf(v)}' object is not iterable`, { why: 'argument', name, v }));
const best = (name, op) => (a) => { if (!a.length) stop('TypeError', `${name} expected at least 1 argument, got 0`); const xs = a.length > 1 ? a : each(name, a[0]); if (!xs.length) stop('ValueError', `${name}() iterable argument is empty`); return xs.reduce((m, x) => (order(op, x, m) ? x : m)); };
const KINDS = { int: toInt, float: toFloat, str: (a) => { wants('str', a, 0, 1); return a.length ? text(a[0]) : ''; }, bool: (a) => { wants('bool', a, 0, 1); return a.length ? truth(a[0]) : false; }, list: (a) => new List(a.length ? [...each('list', a[0])] : []), tuple: (a) => new Tuple(a.length ? [...each('tuple', a[0])] : []) };
const TOOLS = {
    len: (a) => { wants('len', a, 1); if (typeof a[0] === 'string') return BigInt(chars(a[0]).length); if (!a[0]?.xs) stop('TypeError', `object of type '${kindOf(a[0])}' has no len()`, { why: 'argument', name: 'len', v: a[0] }); return BigInt(a[0].xs.length); },
    abs: (a) => { wants('abs', a, 1); if (!num(a[0])) stop('TypeError', `bad operand type for abs(): '${kindOf(a[0])}'`, { why: 'argument', name: 'abs', v: a[0] }); const v = int(a[0]); return v < 0 ? -v : v; },
    round: (a, kw) => {
        const [v, n = kw.ndigits] = a;
        if (!num(v)) stop('TypeError', `type ${kindOf(v)} doesn't define __round__ method`, { why: 'argument', name: 'round', v });
        if (n === undefined || n === null) { if (whole(v)) return int(v); if (!Number.isFinite(v)) stop('ValueError', 'cannot convert float NaN to integer'); const q = places(v, 0); return v < 0 ? -q : q; }
        const d = Number(int(n));
        if (whole(v)) { if (d >= 0) return int(v); const p = 10n ** BigInt(-d), x = int(v), q = x < 0n ? -x : x, r = (q % p) * 2n; let k = q / p; if (r > p || (r === p && k % 2n === 1n)) k++; return (x < 0n ? -k : k) * p; }
        return d < 0 ? (v < 0 ? -1 : 1) * Number(places(v, d) * 10n ** BigInt(-d)) : Number(fixed(v, Math.min(d, 100)));
    },
    sum: (a) => { wants('sum', a, 1, 2); return each('sum', a[0]).reduce((s, x) => math('+', s, x), a[1] ?? 0n); },
    min: best('min', '<'), max: best('max', '>'),
    repr: (a) => { wants('repr', a, 1); return repr(a[0]); }, type: (a) => { wants('type', a, 1); return new Kind(kindOf(a[0])); },
    isinstance: (a) => { wants('isinstance', a, 2); const ks = a[1] instanceof Tuple ? a[1].xs : [a[1]]; return ks.some((k) => k.name === kindOf(a[0]) || (k.name === 'int' && typeof a[0] === 'boolean')); },
    format: (a) => { wants('format', a, 1, 2); return format(a[0], a[1] ?? ''); },
    pow: (a) => { wants('pow', a, 2); return math('**', a[0], a[1], '** or pow()'); },
    divmod: (a) => { wants('divmod', a, 2); return new Tuple([math('//', a[0], a[1]), math('%', a[0], a[1])]); },
    sorted: (a, kw) => { wants('sorted', a, 1); if (kw.key) throw new Beyond('sorted() with key', 0); const xs = [...each('sorted', a[0])].sort((x, y) => (order('<', x, y) ? -1 : order('<', y, x) ? 1 : 0)); return new List(kw.reverse && truth(kw.reverse) ? xs.reverse() : xs); },
};
/** Names Python knows from the start, and this page does not. */
const NOT_HERE = new Set('input open help range enumerate zip map filter dict set frozenset bytes complex object super iter next id dir vars globals locals eval exec all any chr ord bin hex oct reversed hash callable getattr setattr hasattr slice print_ quit exit __name__ __file__'.split(' '));
export const known = ['print', ...Object.keys(TOOLS), ...Object.keys(KINDS)];

/* ---------- line by line ---------- */
class Run {
    constructor(swap, code = '') { this.code = code; this.names = new Map(); this.out = ''; this.swap = swap; this.swapped = new Set(); }
    get(x) {
        if (this.names.has(x.id)) return this.names.get(x.id);
        if (KINDS[x.id]) return new Kind(x.id);
        if (x.id === 'print') return new Tool('print', (a, kw) => this.print(a, kw));
        if (TOOLS[x.id]) return new Tool(x.id, TOOLS[x.id]);
        if (NOT_HERE.has(x.id)) throw new Beyond(`${x.id}()`, x.line);
        return stop('NameError', `name '${x.id}' is not defined`, { why: 'name', name: x.id });
    }
    print(a, kw) {
        for (const k of Object.keys(kw)) if (!['sep', 'end', 'flush', 'file'].includes(k)) stop('TypeError', `print() got an unexpected keyword argument '${k}'`, { why: 'keyword', name: k });
        if (kw.file) throw new Beyond('print() with file', 0);
        for (const k of ['sep', 'end']) if (kw[k] !== undefined && kw[k] !== null && typeof kw[k] !== 'string') stop('TypeError', `${k} must be None or a string, not ${kindOf(kw[k])}`);
        this.out = big(this.out + a.map(text).join(kw.sep ?? ' ') + (kw.end ?? '\n'));
        return null;
    }
    of(x) {
        switch (x.t) {
            case 'num': case 'str': case 'const': return x.v;
            case 'name': return this.get(x);
            case 'f': return this.fill(x.parts);
            case 'tuple': return new Tuple(x.xs.map((y) => this.of(y)));
            case 'list': return new List(x.xs.map((y) => this.of(y)));
            case 'bin': { const a = this.of(x.a), b = this.of(x.b); return math(x.op, a, b, x.op === '**' ? '** or pow()' : x.op); }
            case 'un': {
                const a = this.of(x.a);
                if (x.op === 'not') return !truth(a);
                if (!num(a) || (x.op === '~' && !whole(a))) stop('TypeError', `bad operand type for unary ${x.op}: '${kindOf(a)}'`, { why: 'mixed', op: x.op, a, b: null });
                return x.op === '-' ? -int(a) : x.op === '~' ? ~int(a) : int(a);
            }
            case 'bool': { let v; for (const y of x.xs) { v = this.of(y); if (truth(v) === (x.op === 'or')) return v; } return v; }
            case 'cmp': { let a = this.of(x.a); for (let i = 0; i < x.ops.length; i++) { const b = this.of(x.bs[i]); if (!compare(x.ops[i], a, b)) return false; a = b; } return true; }
            case 'if': return truth(this.of(x.c)) ? this.of(x.a) : this.of(x.b);
            case 'attr': return this.part(this.of(x.a), x);
            case 'sub': return this.item(this.of(x.a), x.i);
            case 'call': {
                const f = this.of(x.f), a = x.args.map((y) => this.of(y)), kw = Object.fromEntries(x.kw.map((k) => [k.name, this.of(k.x)]));
                if (f instanceof Kind) { if (!KINDS[f.name]) throw new Beyond(`${f.name}()`, x.line); if (x.kw.length) throw new Beyond(`${f.name}() with names`, x.line); return KINDS[f.name](a); }
                if (!(f instanceof Tool)) stop('TypeError', `'${kindOf(f)}' object is not callable`, { why: 'call', v: f, name: x.f.id ?? null });
                return f.call(a, kw);
            }
            default: throw new Beyond(x.t, x.line);
        }
    }
    fill(parts) {
        return big(parts.map((p) => {
            if (typeof p === 'string') return p;
            const v = this.of(p.x), spec = p.spec ? this.fill(p.spec) : '', conv = p.conv || (p.eq && !p.spec ? 'r' : '');
            return (p.eq ? this.code.slice(p.eq.from, p.eq.to) : '') + (conv && conv !== 's' ? format(repr(v), spec) : conv ? format(text(v), spec) : format(v, spec));
        }).join(''));
    }
    part(v, x) {
        const kind = kindOf(v);
        if (typeof v === 'string' && Object.hasOwn(TEXT, x.name)) return new Tool(x.name, (a, kw) => { if (Object.keys(kw).length) throw new Beyond(`${x.name}() with names`, x.line); return TEXT[x.name](v, a); }, v);
        if (MORE[kind]?.includes(x.name)) throw new Beyond(`.${x.name}`, x.line);
        return stop('AttributeError', `'${kind}' object has no attribute '${x.name}'`, { why: 'attribute', name: x.name, kind });
    }
    item(v, i) {
        if (typeof v !== 'string' && !v?.xs) stop('TypeError', `'${kindOf(v)}' object is not subscriptable`, { why: 'item', v });
        const xs = typeof v === 'string' ? chars(v) : v.xs, back = (ys) => (typeof v === 'string' ? ys.join('') : new v.constructor(ys));
        if (i.t === 'slice') {
            const n = xs.length, at = (y, d) => { if (!y) return d; const k = this.of(y); if (k === null) return d; if (!whole(k)) stop('TypeError', 'slice indices must be integers or None or have an __index__ method'); return Number(int(k)); };
            const step = at(i.c, 1); if (!step) stop('ValueError', 'slice step cannot be zero');
            const clip = (k) => (step > 0 ? Math.min(Math.max(k < 0 ? k + n : k, 0), n) : Math.min(Math.max(k < 0 ? k + n : k, -1), n - 1)), a = clip(at(i.a, step > 0 ? 0 : n - 1 + 0)), hasB = i.b && this.of(i.b) !== null, b = hasB ? clip(at(i.b, 0)) : step > 0 ? n : -1, out = [];
            for (let k = a; step > 0 ? k < b : k > b; k += step) out.push(xs[k]);
            return back(out);
        }
        const k = this.of(i), name = typeof v === 'string' ? 'string' : kindOf(v);
        if (!whole(k)) stop('TypeError', `${typeof v === 'string' ? 'string indices must be integers' : `${name} indices must be integers or slices`}, not '${kindOf(k)}'`.replace(/^(list|tuple)(.*)'(\w+)'$/, '$1$2$3'), { why: 'item', v });
        const n = Number(int(k)), at = n < 0 ? n + xs.length : n;
        if (at < 0 || at >= xs.length) stop('IndexError', `${name} index out of range`, { why: 'item', v });
        return xs[at];
    }
    set(target, v, made) {
        if (target.t === 'name') { this.names.set(target.id, v); made.push({ name: target.id, value: v }); return; }
        if (target.t === 'tuple' || target.t === 'list') {
            if (!v?.xs && typeof v !== 'string') stop('TypeError', `cannot unpack non-iterable ${kindOf(v)} object`, { why: 'unpack' });
            const xs = each('', v), n = target.xs.length;
            if (xs.length < n) stop('ValueError', `not enough values to unpack (expected ${n}, got ${xs.length})`, { why: 'unpack' });
            if (xs.length > n) stop('ValueError', `too many values to unpack (expected ${n}${v instanceof Tuple || v instanceof List ? `, got ${xs.length}` : ''})`, { why: 'unpack' });
            target.xs.forEach((t, i) => this.set(t, xs[i], made)); return;
        }
        throw new Beyond('a value inside another one', target.line);
    }
    /** @returns {{line: number, last: number, out: string, made: Object[], value: *}} */
    line(s) {
        const made = [], before = this.out.length; let value;
        if (s.t === 'assign') {
            const t = s.targets[0], lone = s.targets.length === 1 && t.t === 'name' && this.swap && Object.hasOwn(this.swap, t.id) && !this.swapped.has(t.id) && literal(s.x);
            if (lone) this.swapped.add(t.id);
            value = lone ? this.swap[t.id] : this.of(s.x); s.targets.forEach((x) => this.set(x, value, made));
        } else if (s.t === 'aug') { value = math(s.op, this.of(s.target), this.of(s.x), `${s.op}=`); this.set(s.target, value, made); }
        else if (s.t === 'note') { if (s.x) { value = this.of(s.x); this.set(s.target, value, made); } this.of(s.kind); }
        else if (s.t === 'expr') value = this.of(s.x);
        return { made, out: this.out.slice(before), value };
    }
}
/** What a small piece of Python gives with these names: price * bags, or f"Total: {total:,}". undefined when it can't be worked out yet. */
export function value(code, names) {
    const { body: [s], slip, beyond } = read(code);
    if (slip || beyond) throw slip ?? beyond;
    const r = new Run(null, code); r.names = names;
    try { return r.of(s.x); } catch (e) { if (e instanceof Crash) return undefined; throw e; }
}
/** A value that somebody typed: 5, -5, "Rice". */
export const literal = (x) => x.t === 'num' || x.t === 'str' || x.t === 'const' || (x.t === 'un' && x.op === '-' && x.a.t === 'num');

/**
 * @param {string|Object} code  or what read() made of it
 * @param {?Object} swap other values for names whose first value was typed in: {price: 41000n}. So one can see whether a
 *   result is worked out or only written down.
 * @returns {{body: Object[], steps: Object[], out: string, names: Map, error: ?Object, beyond: ?Object, swapped: Set}}
 */
export function run(code, swap = null) {
    const tree = typeof code === 'string' ? read(code) : code, r = new Run(swap, tree.code), steps = []; let error = tree.slip ?? null, beyond = tree.beyond ?? null;
    if (!error && !beyond) for (const s of tree.body) {
        try { steps.push({ s, line: s.line, ...r.line(s) }); } catch (e) {
            if (e instanceof Crash) { e.line = s.line; e.s = s; error = e; } else if (e instanceof Beyond) { e.line ||= s.line; beyond = e; } else throw e;
            break;
        }
    }
    return { body: tree.body, steps, out: r.out, names: r.names, error, beyond, swapped: r.swapped };
}
