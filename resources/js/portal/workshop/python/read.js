/* Reads the Python of a first lesson: values, names, calculations, text, calls, one line after the other. What it finds is
   a tree that run.js works through and say.js puts into words. Mistakes get the same words as in real Python and are found
   in the same order, because the fellow meets them again in Colab: first signs and words (Scan), then how they stand
   together (Reader). tests/js/python-cases.json holds what real Python says; workshop-python.test.mjs compares. */

/** A line that Python cannot read. @property {string} kind which mistake it is, for the explanation in plain words */
export class Slip extends Error {
    constructor(text, line, at, kind, more = {}) { super(text); Object.assign(this, { type: 'SyntaxError', text, line, at, kind, ...more }); }
}
/** Good Python that this page does not know, because the lesson does not need it. */
export class Beyond extends Error {
    constructor(what, line) { super(what); this.what = what; this.line = line; }
}

const NAME = /[\p{L}_][\p{L}\p{Nd}\p{M}_]*/uy;
const NUM = /0[xX][\da-fA-F_]*|0[oO][0-7_]*|0[bB][01_]*|(?:\d[\d_]*)?\.\d[\d_]*(?:[eE][+-]?\d[\d_]*)?|\d[\d_]*\.?(?:[eE][+-]?\d[\d_]*)?/y;
const QUOTE = /([rR]?[fFbB]|[fFbB][rR]|[rRuU])?("""|'''|"|')/y;
const OPS = ['**=', '//=', '>>=', '<<=', '...', '**', '//', '>=', '<=', '==', '!=', '->', '+=', '-=', '*=', '/=', '%=', ':=', '&=', '|=', '^=', '@=', '>>', '<<', ...'+-*/%()[]{},:.;=<>@&|^~$?!`'];
const SHUT = { ')': '(', ']': '[', '}': '{' };
const KEYS = new Set('False None True and as assert async await break class continue def del elif else except finally for from global if import in is lambda nonlocal not or pass raise return try while with yield'.split(' '));
/** Words that begin something the first lesson does not have. */
const LATER = new Set('assert async await break class continue def del for from global if import nonlocal raise return try while with yield'.split(' '));
const at = (re, code, i) => { re.lastIndex = i; return re.exec(code); };

/* ---------- signs and words ---------- */
/** One piece after the other: {k: name|key|num|str|f|bytes|op|nl|indent|end|bad, v, at, to, line}. `bad` is where Python cannot go on. */
class Scan {
    constructor(code) { this.code = code; this.i = 0; this.line = 1; this.open = []; this.dents = [0]; this.dead = false; }
    slip(text, kind, where = this.i, more = {}, line = this.line) { return new Slip(text, line, where, kind, more); }
    /** @param {?number} base inside { } of an f-text: how many brackets were open before it; it ends at : or } */
    run(base = null) {
        const { code } = this, out = [], within = { mild: base !== null }; let fresh = base === null;
        const put = (k, v, end, more) => { out.push({ k, v, at: this.i, to: end, line: this.line, ...more }); this.i = end; };
        const bad = (slip, more) => { this.dead = true; slip.hard = true; out.push({ k: 'bad', v: '', at: slip.at, to: this.i, line: slip.line, slip, ...more }); return out; };
        while (this.i < code.length) {
            if (fresh && !this.open.length) {
                fresh = false; let col = 0, j = this.i;
                while (' \t\f'.includes(code[j] ?? 'x')) { col = code[j] === '\t' ? (Math.floor(col / 8) + 1) * 8 : col + 1; j++; }
                if (j < code.length && !'\n#\r'.includes(code[j])) {
                    if (col > this.dents.at(-1)) { this.dents.push(col); put('indent', col, j); } else {
                        while (col < this.dents.at(-1)) this.dents.pop();
                        if (col !== this.dents.at(-1)) return bad(this.slip('unindent does not match any outer indentation level', 'indent', this.i, { type: 'IndentationError' }));
                    }
                }
                this.i = j; continue;
            }
            const { i } = this, c = code[i];
            if (c === '\n') { if (!this.open.length && out.length && !['nl', 'indent'].includes(out.at(-1).k)) put('nl', '\n', i + 1); else this.i++; this.line++; fresh = true; continue; }
            if (' \t\f\r'.includes(c)) { this.i++; continue; }
            if (c === '#') { while (this.i < code.length && code[this.i] !== '\n') this.i++; continue; }
            if (c === '\\') {
                if (code[i + 1] === '\n' && i + 2 < code.length) { this.i += 2; this.line++; continue; }
                return bad(/^\\\n?$/.test(code.slice(i, i + 3)) ? this.slip('unexpected EOF while parsing', 'backslash') : this.slip('unexpected character after line continuation character', 'backslash'), { mild: true });
            }
            const q = at(QUOTE, code, i);
            if (q) {
                const how = (q[1] ?? '').toLowerCase(), line = this.line;
                this.i += q[0].length;
                if (how.includes('f')) { out.push({ k: 'f', v: this.fields(q[2], i, how.includes('r')), at: i, to: this.i, line }); if (this.dead) return out; continue; }
                const s = this.plain(q[2], i, how.includes('r'), base !== null ? this.quote : null);
                if (s instanceof Slip) return bad(s, within);
                out.push({ k: how.includes('b') ? 'bytes' : 'str', v: s, at: i, to: this.i, line }); continue;
            }
            const n = at(NUM, code, i);
            if (n) {
                const got = n[0], end = i + got.length, next = code[end] ?? '', word = at(NAME, code, end)?.[0] ?? '', all = { got: got + word };
                if (/^0[xob]/i.test(got)) {
                    const t = { x: 'hexadecimal', o: 'octal', b: 'binary' }[got[1].toLowerCase()];
                    if (/\d/.test(next)) return bad(this.slip(`invalid digit '${next}' in ${t} literal`, 'number', i, all), within);
                    if (got.length < 3 || word || /__|_$/.test(got)) return bad(this.slip(`invalid ${t} literal`, 'number', i, all), within);
                } else if (/__|_$|_\.|\._/.test(got) || (word && !/^(and|else|for|if|in|is|or|not)$/.test(word) && !/^[jJ]$/.test(word))) return bad(this.slip('invalid decimal literal', /^\p{L}/u.test(word) ? 'stuck' : 'number', i, all), within);
                if (/^0[\d_]*[1-9]/.test(got) && !/[.eExXbBoO]/.test(got)) return bad(this.slip('leading zeros in decimal integer literals are not permitted; use an 0o prefix for octal integers', out.at(-1)?.k === 'num' ? 'gapnumber' : 'zeros', i, all), within);
                const whole = !/[.eE]/.test(got) || /^0[xX]/.test(got), clean = got.replaceAll('_', '');
                if (/^[jJ]$/.test(word)) put('num', null, end + 1); else put('num', whole ? BigInt(clean) : Number(clean), end);
                continue;
            }
            const w = at(NAME, code, i);
            if (w) { put(KEYS.has(w[0]) ? 'key' : 'name', w[0], i + w[0].length); continue; }
            const op = OPS.find((o) => code.startsWith(o, i)), deep = base !== null && this.open.length === base;
            if (!op) {
                const ch = String.fromCodePoint(code.codePointAt(i)), hex = `U+${ch.codePointAt(0).toString(16).toUpperCase().padStart(4, '0')}`;
                return bad(this.slip(/[\p{C}\p{Z}]/u.test(ch) ? `invalid non-printable character ${hex}` : `invalid character '${ch}' (${hex})`, 'char', i, { got: ch }), within);
            }
            if (deep && (op === '}' || op[0] === ':')) { put('end', op[0], i); return out; }
            if ('([{'.includes(op)) { this.open.push({ c: op, line: this.line, at: i }); put('op', op, i + 1); continue; }
            if (SHUT[op]) {
                const last = this.open.at(-1);
                if (!last || deep) return bad(this.slip(`${deep ? 'f-string: ' : ''}unmatched '${op}'`, deep ? 'brace' : 'unmatched', i, { got: op }), within);
                if (last.c !== SHUT[op]) return bad(this.slip(`closing parenthesis '${op}' does not match opening parenthesis '${last.c}'${last.line !== this.line ? ` on line ${last.line}` : ''}`, 'mismatch', i, { got: op, want: last.c }), within);
                this.open.pop();
            }
            put('op', op, i + op.length);
        }
        if (this.open.length) { const o = this.open.at(-1); return bad(this.slip(`'${o.c}' was never closed`, 'unclosed', o.at, { got: o.c }, o.line), { over: true }); }
        if (out.length && out.at(-1).k !== 'nl') put('nl', '\n', this.i);
        put('end', '', this.i);
        return out;
    }
    escape() {
        const { code, i } = this, c = code[i + 1], simple = { n: '\n', t: '\t', r: '\r', '\\': '\\', "'": "'", '"': '"', a: '\x07', b: '\b', f: '\f', v: '\v', '\n': '' }[c];
        if (c === '\n') this.line++;
        if (simple !== undefined) { this.i += 2; return simple; }
        const hex = { x: 2, u: 4, U: 8 }[c], h = hex && code.slice(i + 2, i + 2 + hex);
        if (hex && new RegExp(`^[\\da-fA-F]{${hex}}$`).test(h)) { this.i += 2 + hex; return String.fromCodePoint(parseInt(h, 16)); }
        const o = /^[0-7]{1,3}/.exec(code.slice(i + 1, i + 4))?.[0];
        if (o) { this.i += 1 + o.length; return String.fromCharCode(parseInt(o, 8)); }
        if (hex || c === 'N') throw new Beyond(`\\${c}`, this.line);
        this.i++; return '\\';
    }
    /** "…", from after the first quote. @param {?string} around the quote of the f-text that this one stands in */
    plain(quote, from, raw, around) {
        const { code } = this, first = this.line; let v = '', escaped = false;
        for (;;) {
            if (this.i >= code.length || (quote.length === 1 && code[this.i] === '\n')) {
                if (around === quote) return this.slip("f-string: expecting '}'", 'brace', from, {}, first);
                const name = quote.length > 1 ? 'triple-quoted string' : 'string';
                return this.slip(`unterminated ${name} literal (detected at line ${this.line})${escaped ? '; perhaps you escaped the end quote?' : ''}`, 'unquoted', from, { name }, first);
            }
            if (code.startsWith(quote, this.i)) { this.i += quote.length; return v; }
            if (code[this.i] === '\\') { if (code[this.i + 1] === quote) escaped = true; if (raw) { v += code.slice(this.i, this.i + 2); this.i += 2; } else v += this.escape(); continue; }
            if (code[this.i] === '\n') this.line++;
            v += code[this.i++];
        }
    }
    /** f"Total: {total:,}": pieces of text, and between { and } what is worked out. A piece {bad} is where Python cannot go on. */
    fields(quote, from, raw) {
        const { code } = this, first = this.line, parts = []; let text = '';
        const flush = () => { if (text) parts.push(text); text = ''; };
        const bad = (slip) => { flush(); this.dead = true; slip.hard = true; parts.push({ bad: slip }); return parts; };
        const field = () => { // i stands after {
            const outer = this.quote; this.open.push({ c: '{', line: this.line, at: this.i - 1 }); this.quote = quote;
            const part = { toks: this.run(this.open.length), spec: null, at: this.i, line: this.line, shut: true };
            this.quote = outer;
            if (this.dead) return part;
            if (code[this.i] === ':') {
                part.spec = []; this.i++; let t = '';
                while (code[this.i] !== '}') {
                    if (this.i >= code.length || code.startsWith(quote, this.i)) { part.shut = false; break; }
                    if (code[this.i] === '\n' && quote.length === 1) { const s = this.slip('f-string: newlines are not allowed in format specifiers for single quoted f-strings', 'brace'); this.dead = s.hard = true; part.toks = [{ k: 'bad', v: '', at: this.i, to: this.i, line: this.line, slip: s }]; return part; }
                    if (code[this.i] === '{') { if (t) part.spec.push(t); t = ''; this.i++; const inner = field(); part.spec.push(inner); if (this.dead || !inner.shut) { part.shut = inner.shut; return part; } continue; }
                    t += code[this.i++];
                }
                if (t) part.spec.push(t);
            }
            if (part.shut) { this.open.pop(); this.i++; }
            return part;
        };
        for (;;) {
            if (this.i >= code.length || (quote.length === 1 && code[this.i] === '\n')) return bad(this.slip(`unterminated ${quote.length > 1 ? 'triple-quoted f-string' : 'f-string'} literal (detected at line ${this.line})`, 'unquoted', from, { name: 'f-string' }, first));
            if (code.startsWith(quote, this.i)) { this.i += quote.length; flush(); return parts; }
            const c = code[this.i];
            if (c === '\\' && !(raw && '{}'.includes(code[this.i + 1] ?? 'x'))) { if (raw) { text += code.slice(this.i, this.i + 2); this.i += 2; } else text += this.escape(); continue; }
            if (c === '{' && code[this.i + 1] !== '{') { this.i++; flush(); parts.push(field()); if (this.dead) return parts; if (!parts.at(-1).shut) { this.i += quote.length; return parts; } continue; }
            if (c === '}' && code[this.i + 1] !== '}') return bad(this.slip("f-string: single '}' is not allowed", 'lonebrace'));
            if ('{}'.includes(c)) this.i++;
            if (c === '\n') this.line++;
            text += c; this.i++;
        }
    }
}
/** The pieces of a program, for colours and for finding places. Stops where Python stops. */
export const tokens = (code) => new Scan(code).run();

/* ---------- lines ---------- */
const WORDS = { num: 'literal', str: 'literal', f: 'f-string expression', cmp: 'comparison', call: 'function call', if: 'conditional expression', attr: 'attribute', sub: 'subscript', dict: 'dict literal', tuple: 'tuple', list: 'list' };
const word = (x) => (x.t === 'const' ? (x.v === null ? 'None' : x.v ? 'True' : 'False') : WORDS[x.t] ?? 'expression');
const begins = (t) => ['name', 'num', 'str', 'f', 'bytes'].includes(t.k) || (t.k === 'key' && ['True', 'False', 'None', 'not', 'lambda'].includes(t.v)) || (t.k === 'op' && ['(', '[', '{', '~', '-', '+', '...'].includes(t.v));
const simple = (x) => !['cmp', 'bool', 'if', 'tuple'].includes(x.t) && !(x.t === 'un' && x.op === 'not');
const holds = (x) => ['name', 'attr', 'sub'].includes(x.t);

class Reader {
    constructor(t) { this.t = t; this.p = 0; this.end = t.at(-1); this.far = 1; this.deep = 0; this.trying = 0; this.after = null; }
    get now() { const n = this.t[this.p]; if (n.line > this.far) this.far = n.line; if (n.k === 'bad') throw n.slip; return n; }
    is(...v) { const n = this.now; return (n.k === 'op' || n.k === 'key') && v.includes(n.v); }
    eat(v) { if (!this.is(v)) return false; this.p++; return true; }
    /** A mistake in the signs further down comes first in Python, and so does a bracket that is open until the end. */
    fail(text = 'invalid syntax', kind = 'odd', tok = this.now, more = {}) {
        const s = new Slip(text, tok.line, tok.at, kind, { got: String(tok.v), tok: tok.k, before: this.t[this.t.indexOf(tok) - 1] ?? null, ...more }), e = this.end;
        if (!this.trying && e.k === 'bad' && !e.mild && !(e.over && this.far <= e.slip.line)) throw e.slip;
        throw s;
    }
    /** Does this read well from here? Only a sign that Python cannot go past counts at once. */
    could(what) {
        const { p, after } = this; this.trying++;
        try { what(); return true; } catch (e) { if (e.hard || !(e instanceof Slip || e instanceof Beyond)) throw e; return false; } finally { this.p = p; this.after = after; this.trying--; }
    }
    /** Two things beside each other. In brackets Python thinks of a comma. @param {number} s where the first one began */
    odd(s) {
        const tok = this.now, a = this.t[s], p = this.p;
        if (begins(tok) && !(a.k === 'name' && (['str', 'f', 'bytes'].includes(this.t[s + 1].k) || ['type', 'match', 'case', '_'].includes(a.v) || (s === p - 1 && ['print', 'exec'].includes(a.v)))))
            if (this.could(() => this.test()) && this.deep) this.fail('invalid syntax. Perhaps you forgot a comma?', 'comma', tok, { line: a.line });
        for (const old of new Set([s, p - 1])) { // print "Hello": a name, and then something that could be meant for it
            if (this.t[old]?.k !== 'name' || (this.t[old - 1]?.k === 'op' && !'([{=,;'.includes(this.t[old - 1].v)) || this.t[old + 1].v === '(') continue;
            this.p = old + 1; const fine = this.could(() => this.list()); this.p = p;
            if (fine && ['print', 'exec'].includes(this.t[old].v)) this.fail(`Missing parentheses in call to '${this.t[old].v}'. Did you mean ${this.t[old].v}(...)?`, 'print', this.t[old]);
        }
        this.fail('invalid syntax', 'odd', tok);
    }
    node(t, from, more) { const last = this.t[this.p - 1]; return { t, at: from.at, to: last.to, line: from.line, ...more }; }
    later(text, kind, from) { this.after ??= new Slip(text, from.line, from.at, kind); }

    lines() {
        const body = [];
        while (this.now.k !== 'end') {
            if (this.now.k === 'nl') { this.p++; continue; }
            if (this.now.k === 'indent') throw new Slip('unexpected indent', this.now.line, this.now.at, 'indent', { type: 'IndentationError' });
            let s = this.p, more = false;
            do { if (more && ['nl', 'end'].includes(this.now.k)) break; s = this.p; body.push(this.statement()); more = true; } while (this.eat(';'));
            if (!['nl', 'end'].includes(this.now.k)) this.odd(s);
        }
        if (this.after) throw this.after;
        return body;
    }
    statement() {
        const from = this.now, start = this.p;
        if ((from.k === 'key' && LATER.has(from.v)) || (from.k === 'op' && from.v === '@')) throw new Beyond(from.v, from.line);
        if (this.eat('pass')) return this.node('pass', from);
        const x = this.list();
        if (this.is('=')) {
            const to = []; let last = x;
            while (this.is('=')) { this.target(last, !to.length); to.push(last); this.p++; last = this.list(); }
            return this.node('assign', from, { targets: to, x: last });
        }
        if (this.now.k === 'op' && /^(\*\*|\/\/|>>|<<|[-+*/%@&|^])=$/.test(this.now.v)) {
            if (!holds(x)) this.fail(`'${word(x)}' is an illegal expression for augmented assignment`, 'target', from, { what: x.t });
            const op = this.now.v.slice(0, -1); this.p++;
            return this.node('aug', from, { target: x, op, x: this.list() });
        }
        if (this.is(':')) {
            const colon = this.now, tuple = x.t === 'tuple' && x.bare; this.p++;
            if (!holds(x)) { if (this.could(() => this.test())) this.fail(tuple ? 'only single target (not tuple) can be annotated' : 'illegal target for annotation', 'target', from, { what: x.t, sign: ':' }); this.fail('invalid syntax', 'odd', colon); }
            const kind = this.test(), value = this.eat('=') ? this.list() : null;
            return this.node('note', from, { target: x, kind, x: value });
        }
        if (!['nl', 'end'].includes(this.now.k) && !this.is(';')) this.odd(start);
        return this.node('expr', from, { x });
    }
    /** May a value be put into this? */
    target(x, first) {
        if (holds(x)) return;
        if (x.t === 'tuple' || x.t === 'list') {
            const bad = x.xs.find((y) => !holds(y) && !['tuple', 'list', 'star'].includes(y.t)), last = x.xs.at(-1);
            if (bad && first && x.bare && this.alone()) {
                if (last.t === 'name') this.fail("invalid syntax. Maybe you meant '==' or ':=' instead of '='?", 'target', bad, { what: bad.t });
                if (!holds(last)) return this.target(last, true);
            }
            x.xs.forEach((y) => this.target(y, false)); return;
        }
        if (x.t === 'star') { this.later('starred assignment target must be in a list or tuple', 'target', x); return; }
        this.fail(`cannot assign to ${word(x)}${first && x.t !== 'const' && simple(x) && this.alone() ? " here. Maybe you meant '==' instead of '='?" : ''}`, 'target', x, { what: x.t });
    }
    /** = and one calculation, and no other = after it */
    alone() { return this.could(() => { this.p++; this.math(0); if (this.is('=', ':=')) this.fail(); }); }
    /** a, b, c */
    list() {
        const from = this.now, item = () => { const s = this.now; if (!this.eat('*')) return this.test(); const a = this.math(0); return this.node('star', s, { a }); }, xs = [item()];
        if (!this.is(',')) { if (xs[0].t === 'star' && !this.is('=')) this.later("can't use starred expression here", 'odd', from); return xs[0]; }
        while (this.eat(',')) { if (!begins(this.now) && !this.is('*')) break; xs.push(item()); }
        return this.node('tuple', from, { xs, bare: true });
    }
    /** Something in brackets: ( a = 5 ) is a mistake with its own words. */
    named() {
        const from = this.now;
        if (this.eat('*')) { const a = this.math(0); return this.node('star', from, { a }); }
        const x = this.test();
        if (this.is('=')) {
            const eq = this.now;
            if (this.alone()) {
                if (x.t === 'name') this.fail("invalid syntax. Maybe you meant '==' or ':=' instead of '='?", 'argument', from);
                if (simple(x) && !['list', 'const'].includes(x.t)) this.fail(`cannot assign to ${word(x)} here. Maybe you meant '==' instead of '='?`, 'target', from, { what: x.t });
            }
            this.fail('invalid syntax', 'odd', eq);
        }
        if (this.is(':=')) throw new Beyond(':=', from.line);
        return x;
    }
    test() {
        const from = this.now;
        if (this.is('lambda')) throw new Beyond('lambda', from.line);
        const a = this.or();
        if (!this.eat('if')) return a;
        const c = this.or();
        if (this.is(':')) this.fail();
        if (!this.eat('else')) this.fail("expected 'else' after 'if' expression", 'else', from);
        return this.node('if', from, { c, a, b: this.test() });
    }
    or() { return this.join('or', () => this.and()); }
    and() { return this.join('and', () => this.not()); }
    join(op, next) {
        const from = this.now, xs = [next()];
        while (this.eat(op)) xs.push(next());
        return xs.length > 1 ? this.node('bool', from, { op, xs }) : xs[0];
    }
    not() { const from = this.now; return this.eat('not') ? this.node('un', from, { op: 'not', a: this.not() }) : this.compare(); }
    compare() {
        const from = this.now, a = this.math(0), ops = [], bs = [];
        for (;;) {
            let op = null;
            if (this.is('<', '>', '<=', '>=', '==', '!=', 'in')) { op = this.now.v; this.p++; }
            else if (this.eat('is')) op = this.eat('not') ? 'is not' : 'is';
            else if (this.is('not') && this.t[this.p + 1].v === 'in') { this.p += 2; op = 'not in'; }
            if (!op) break;
            ops.push(op); bs.push(this.math(0));
        }
        return ops.length ? this.node('cmp', from, { a, ops, bs }) : a;
    }
    math(n) {
        const levels = [['|'], ['^'], ['&'], ['<<', '>>'], ['+', '-'], ['*', '/', '//', '%', '@']];
        if (n === levels.length) return this.sign();
        const from = this.now; let a = this.math(n + 1);
        while (this.now.k === 'op' && levels[n].includes(this.now.v)) { const op = this.now.v; this.p++; a = this.node('bin', from, { op, a, b: this.math(n + 1) }); }
        return a;
    }
    sign() {
        const from = this.now;
        if (this.is('not') && this.p && /^([-+*/%~@]|\/\/)$/.test(this.t[this.p - 1].v) && this.could(() => this.not())) this.fail("'not' after an operator must be parenthesized", 'odd');
        if (this.is('-', '+', '~')) { this.p++; const a = this.sign(); return this.node('un', from, { op: from.v, a }); }
        const a = this.thing();
        return this.eat('**') ? this.node('bin', from, { op: '**', a, b: this.sign() }) : a;
    }
    /** A value and what hangs on it: name.strip().title(), text[0] */
    thing() {
        const from = this.now; let a = this.atom();
        for (;;) {
            if (this.eat('.')) { const n = this.now; if (n.k !== 'name') this.fail(); this.p++; a = this.node('attr', from, { a, name: n.v, word: n }); }
            else if (this.eat('(')) { const f = a; a = this.inside(() => this.call(f, from)); }
            else if (this.eat('[')) { const f = a; a = this.inside(() => { const i = this.slice(); if (!this.eat(']')) this.odd(i.first); return this.node('sub', from, { a: f, i }); }); }
            else return a;
        }
    }
    inside(what) { this.deep++; try { return what(); } finally { this.deep--; } }
    call(f, from) {
        const args = [], kw = [], names = new Set();
        while (!this.is(')')) {
            const s = this.p, k = this.now; let value = s;
            if (this.is('*', '**')) { this.p++; this.test(); args.push(this.node('star', k)); }
            else if (k.k === 'name' && this.t[s + 1].v === '=' && this.t[s + 1].k === 'op') {
                this.p += 2; value = this.p; if (this.is(')', ',')) this.fail('expected argument value expression', 'argument', k); kw.push({ name: k.v, x: this.test() });
                if (names.has(k.v)) this.later(`keyword argument repeated: ${k.v}`, 'argument', k); names.add(k.v);
            } else {
                const x = this.test();
                if (this.is('for', 'async')) throw new Beyond('for', k.line);
                if (this.is(':=')) throw new Beyond(':=', k.line);
                if (this.is('=')) this.fail(x.t === 'const' ? `cannot assign to ${word(x)}` : 'expression cannot contain assignment, perhaps you meant "=="?', 'argument', k);
                if (kw.length && this.is(',', ')')) this.fail('positional argument follows keyword argument', 'argument', k);
                args.push(x);
            }
            if (!this.eat(',') && !this.is(')')) this.odd(value);
        }
        this.p++;
        return this.node('call', from, { f, args, kw });
    }
    slice() {
        const from = this.now, part = () => (this.is(':', ']') ? null : this.named()); let first = this.p; const a = part();
        if (!this.eat(':')) { if (!a) this.fail(); return { ...a, first }; }
        first = this.p; const b = part(); let c = null;
        if (this.eat(':')) { first = this.p; c = part(); }
        return this.node('slice', from, { a, b, c, first });
    }
    atom() {
        const from = this.now;
        if (from.k === 'name') { this.p++; return this.node('name', from, { id: from.v }); }
        if (from.k === 'num') { this.p++; if (from.v === null) throw new Beyond('5j', from.line); return this.node('num', from, { v: from.v }); }
        if (['str', 'f', 'bytes'].includes(from.k)) {
            const parts = [], kinds = new Set();
            while (['str', 'f', 'bytes'].includes(this.now.k)) { const n = this.now; kinds.add(n.k); if (n.k === 'f') parts.push(...n.v.map((x) => this.field(x))); else parts.push(n.v); this.p++; }
            if (kinds.has('bytes')) { if (kinds.size > 1) this.fail('cannot mix bytes and nonbytes literals', 'odd', from); throw new Beyond('b"…"', from.line); }
            return kinds.has('f') ? this.node('f', from, { parts }) : this.node('str', from, { v: parts.join('') });
        }
        if (this.is('True', 'False', 'None')) { this.p++; return this.node('const', from, { v: { True: true, False: false, None: null }[from.v] }); }
        if (this.is('(', '[', '{')) return this.inside(() => (from.v === '{' ? this.curly(from) : this.group(from)));
        if (this.is('...')) throw new Beyond('...', from.line);
        return this.fail();
    }
    /** (a + b), (a, b), [a, b] */
    group(from) {
        const shut = from.v === '(' ? ')' : ']', xs = []; let comma = false; this.p++;
        while (!this.is(shut)) {
            const k = this.now, s = this.p; xs.push(this.named());
            if (this.is('for', 'async')) throw new Beyond('for', k.line);
            if (this.eat(',')) comma = true; else if (!this.is(shut)) this.odd(s);
        }
        this.p++;
        return shut === ']' ? this.node('list', from, { xs }) : xs.length === 1 && !comma ? { ...xs[0], at: from.at, to: this.t[this.p - 1].to, round: true } : this.node('tuple', from, { xs });
    }
    curly(from) {
        let pairs = null; this.p++;
        while (!this.is('}')) {
            const k = this.now; let s = this.p; this.named();
            if (pairs !== false && this.eat(':')) { pairs = true; s = this.p; if (this.is('}', ',')) this.fail("expression expected after dictionary key and ':'", 'odd', this.t[s - 1]); this.test(); } else pairs = false;
            if (this.is('for', 'async')) throw new Beyond('for', k.line);
            if (!this.eat(',') && !this.is('}')) this.odd(s);
        }
        this.p++; return this.node('dict', from);
    }
    /** What stands between { and } in an f-text. */
    field(part) {
        if (typeof part === 'string') return part;
        if (part.bad) throw part.bad;
        const { t, p } = this, no = (text, kind = 'brace') => this.fail(`f-string: ${text}`, kind), ends = () => this.now.k === 'end';
        this.t = part.toks; this.p = 0; this.deep++;
        try {
            if (ends() || this.is('=', '!')) no(`valid expression required before '${this.now.v}'`, 'nofield');
            if (!this.could(() => this.list())) {
                let started = 0; this.could(() => { this.atom(); started = this.p; }); this.could(() => { this.thing(); started = this.p; });
                try { this.list(); } catch (e) { if (!(e instanceof Slip) || e.hard || e.text !== 'invalid syntax') throw e; }
                this.p = started; no(started ? "expecting '=', or '!', or ':', or '}'" : "expecting a valid expression after '{'");
            }
            const x = this.list(), first = part.toks[0].at; let eq = null, conv = '';
            if (this.eat('=')) { eq = { from: first, to: this.now.at }; if (!ends() && !this.is('!')) no("expecting '!', or ':', or '}'"); }
            if (this.eat('!')) {
                if (ends()) no('missing conversion character', 'conversion');
                conv = this.now.v; if (this.now.k !== 'name') no('invalid conversion character', 'conversion');
                if (!['s', 'r', 'a'].includes(conv)) no(`invalid conversion character '${conv}': expected 's', 'r', or 'a'`, 'conversion');
                this.p++; if (!ends()) no("expecting ':' or '}'");
            }
            if (!ends()) { try { this.odd(0); } catch (e) { if (e.text !== 'invalid syntax') throw e; } no("expecting '=', or '!', or ':', or '}'"); }
            const spec = part.spec?.map((y) => this.field(y)) ?? null;
            if (!part.shut) no("expecting '}', or format specs");
            return { x, conv, spec, eq, at: first, to: part.at };
        } finally { this.t = t; this.p = p; this.deep--; }
    }
}

/** @returns {{body: Object[], slip: ?Slip, beyond: ?Beyond, code: string}} the lines in the order in which Python goes through them */
export function read(code) {
    let r = null;
    try { r = new Reader(tokens(code)); return { body: r.lines(), slip: null, beyond: null, code }; } catch (e) {
        if (e instanceof Slip) return { body: [], slip: e, beyond: null, code };
        if (!(e instanceof Beyond)) throw e;
        return r?.end.k === 'bad' && !r.end.mild ? { body: [], slip: r.end.slip, beyond: null, code } : { body: [], slip: null, beyond: e, code };
    }
}
/** Every name, call and value in a tree. */
export function* walk(x) {
    if (!x || typeof x !== 'object') return;
    if (Array.isArray(x)) { for (const y of x) yield* walk(y); return; }
    if (x.t) yield x;
    for (const k of ['targets', 'target', 'x', 'a', 'b', 'c', 'i', 'f', 'xs', 'bs', 'args', 'kw', 'parts', 'spec']) if (x[k] && typeof x[k] === 'object') yield* walk(x[k]);
}
export const uses = (x, name) => [...walk(x)].some((y) => y.t === 'name' && y.id === name);
