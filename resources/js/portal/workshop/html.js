/* Reads the HTML a beginner writes. A browser repairs every mistake without a word; this reader names the mistake and
   its line, so a workshop can say "line 12: <p> is never closed" instead of "try again". No DOM: it is tested in Node. */

const set = (words) => new Set(words.split(' '));
const VOID = set('area base br col embed hr img input link meta source track wbr');
/** Never directly inside a second one of itself: <h1>…<h1> is a closing tag without its slash. */
const PLAIN = set('h1 h2 h3 h4 h5 h6 p li title caption th td tr a button label option summary dt dd header footer main nav form table ul ol');
const BLOCK = set('address article aside blockquote div dl fieldset figure footer form h1 h2 h3 h4 h5 h6 header hr main nav ol p pre section table ul');
const HOME = { li: ['ul', 'ol', 'menu'], tr: ['table', 'thead', 'tbody', 'tfoot'], td: ['tr'], th: ['tr'], caption: ['table'], option: ['select', 'optgroup', 'datalist'] };
const KNOWN = set(`html head body title meta link style script noscript base header nav main section article aside footer address h1 h2 h3 h4 h5 h6 p br hr pre blockquote
 ol ul li menu dl dt dd figure figcaption div a em strong small s cite q dfn abbr data time code var samp kbd sub sup i b u mark ruby rt rp bdi bdo span wbr ins del picture source
 img iframe embed object video audio track map area svg path table caption colgroup col tbody thead tfoot tr td th form label input button select datalist optgroup option textarea
 output progress meter fieldset legend details summary dialog template slot canvas`.replace(/\s+/g, ' '));
const CURLY = /[\u201c\u201d\u201e\u2018\u2019\u201a\u00ab\u00bb]/;

export const isVoid = (tag) => VOID.has(tag);

/** How many letters have to change to get from one word to the other (a typing mistake is 1 or 2). */
export function apart(a, b) {
    let row = Array.from({ length: b.length + 1 }, (_, i) => i);
    for (let i = 1; i <= a.length; i++) {
        const next = [i];
        for (let j = 1; j <= b.length; j++) next[j] = Math.min(next[j - 1] + 1, row[j] + 1, row[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        row = next;
    }
    return row[b.length];
}
/** The tag that was meant. The same letters in another order ('lable') are the commonest typing mistake. */
function like(tag) {
    let best = null, near = tag.length < 4 ? 2 : 3;
    for (const k of KNOWN) { const d = [...k].sort().join('') === [...tag].sort().join('') ? 0.5 : apart(tag, k); if (d < near || (d === near && best && k[0] === tag[0] && best[0] !== tag[0])) { near = d; best = k; } }
    return best;
}

/**
 * @param {string} code
 * @returns {{els: Object[], faults: Object[], title: string, line: function(number): number}}
 *   els in the order they are written: {tag, attrs, up, kids, start, openEnd, closeStart, end, closed, text, line, n} (n: the how-manieth of its tag)
 *   faults in the order of their place: {kind, at, line, tag?, name?, got?, like?}
 */
export function read(code) {
    const starts = [0];
    for (let i = code.indexOf('\n'); i >= 0; i = code.indexOf('\n', i + 1)) starts.push(i + 1);
    const line = (at) => { let lo = 0, hi = starts.length - 1; while (lo < hi) { const mid = (lo + hi + 1) >> 1; if (starts[mid] <= at) lo = mid; else hi = mid - 1; } return lo + 1; };
    const els = [], faults = [], open = [], count = {};
    const top = () => open[open.length - 1];
    const fault = (kind, at, more = {}) => { faults.push({ kind, at, line: line(at), ...more }); return faults[faults.length - 1]; };
    const close = (el, from, to) => { el.closed = true; el.closeStart = from; el.end = to; };
    const words = (from, to) => {
        const t = code.slice(from, to);
        if (!t.trim()) return;
        const home = top();
        if (home && ['ul', 'ol', 'table', 'tr'].includes(home.tag)) fault('loose', from + t.search(/\S/), { tag: home.tag });
        for (const el of open) el.text += t;
    };

    let i = 0;
    while (i < code.length) {
        const lt = code.indexOf('<', i);
        if (lt < 0) { words(i, code.length); break; }
        words(i, lt);
        if (code.startsWith('<!--', lt)) {
            const end = code.indexOf('-->', lt + 4);
            if (end < 0) { fault('comment', lt); break; }
            i = end + 3; continue;
        }
        if (code[lt + 1] === '!') { const end = code.indexOf('>', lt); i = end < 0 ? code.length : end + 1; continue; }
        const m = /^<([ \t]*)([/\\]?)([ \t]*)([a-zA-Z][a-zA-Z0-9-]*)/.exec(code.slice(lt, lt + 80));
        if (!m) { fault('lone', lt); i = lt + 1; continue; }
        const tag = m[4].toLowerCase(), closing = m[2] !== '';
        if (m[1] || m[3]) fault('space', lt, { tag, closing });
        if (m[2] === '\\') fault('backslash', lt, { tag });
        let p = lt + m[0].length;

        if (closing) {
            while (/[ \t]/.test(code[p] ?? '')) p++;
            if (code[p] === '>') p++; else fault('noend', lt, { tag, closing });
            if (VOID.has(tag)) { fault('void', lt, { tag }); i = p; continue; }
            const at = open.findLastIndex((e) => e.tag === tag);
            if (at >= 0) {
                for (const el of open.splice(at + 1)) { el.lost = fault('unclosed', el.start, { tag: el.tag, before: tag }); el.closeStart = el.end = lt; }
                close(open.pop(), lt, p);
            } else {
                const lost = els.findLast((e) => e.tag === tag && e.lost), now = top();
                if (lost) { Object.assign(lost.lost, { kind: 'crossed', outer: lost.lost.before }); lost.lost = null; lost.closed = true; }
                else if (now && PLAIN.has(now.tag) && line(now.start) === line(lt)) { fault('mismatch', lt, { tag: now.tag, got: tag }); close(open.pop(), lt, p); }
                else fault(KNOWN.has(tag) ? 'stray' : 'unknown', lt, { tag, closing, like: KNOWN.has(tag) ? null : like(tag) });
            }
            i = p; continue;
        }

        // <h1>Hello<h1> : the second one was meant to close the first.
        const before = top();
        if (before?.tag === tag && PLAIN.has(tag) && code[p] === '>' && (before.text.trim() !== '' || before.kids.length)) {
            if (/^[ \t]*(\n|$|<\/)/.test(code.slice(p + 1))) { fault('slash', lt, { tag }); close(open.pop(), lt, p + 1); i = p + 1; continue; }
            fault('unclosed', before.start, { tag }); before.closeStart = before.end = lt; open.pop();
        }

        const attrs = {}, dup = [];
        for (;;) {
            while (/\s/.test(code[p] ?? '')) p++;
            const c = code[p];
            if (c === undefined || c === '<') { fault('noend', lt, { tag }); break; }
            if (c === '>') { p++; break; }
            if (c === '/') { p++; continue; }
            if (c === '"' || c === "'" || c === '=' || CURLY.test(c)) { // a value, but no name=
                fault(CURLY.test(c) ? 'curly' : 'equals', p, { tag, name: Object.keys(attrs).pop() ?? '' });
                p++; while (p < code.length && !/[\s<>]/.test(code[p])) p++;
                continue;
            }
            const name = /^[^\s=<>"'/]+/.exec(code.slice(p))[0].toLowerCase();
            p += name.length;
            let q = p;
            while (/[ \t]/.test(code[q] ?? '')) q++;
            let value = '';
            if (code[q] === '=') {
                p = q + 1;
                while (/[ \t]/.test(code[p] ?? '')) p++;
                const mark = code[p];
                if (mark === '"' || mark === "'") {
                    const end = code.indexOf(mark, p + 1), body = end < 0 ? null : code.slice(p + 1, end);
                    if (body === null || /[\n<>]/.test(body) || /\s[\w-]+=$/.test(body)) { // the closing mark is missing: read on after the value
                        fault('quote', p, { tag, name });
                        value = /^[^\s"'<>]*/.exec(code.slice(p + 1))[0];
                        p += 1 + value.length;
                    } else {
                        value = body; p = end + 1;
                        if (/[\w"']/.test(code[p] ?? '')) { fault('gap', p, { tag, name }); if (/["']/.test(code[p])) p++; }
                    }
                } else if (CURLY.test(mark ?? '')) {
                    fault('curly', p, { tag, name });
                    const rest = code.slice(p + 1), end = rest.search(/["\u201c\u201d\u201e\u2018\u2019\u201a\u00ab\u00bb<>\n]/);
                    value = end < 0 ? rest : rest.slice(0, end); p += 1 + value.length + (/[<>\n]/.test(rest[end] ?? '\n') ? 0 : 1);
                } else {
                    value = /^[^\s<>]*/.exec(code.slice(p))[0]; p += value.length;
                    if (!value) fault('novalue', p, { tag, name });
                }
            }
            if (name in attrs) dup.push(name);
            attrs[name] = value;
        }
        if (dup.length) fault('twice', lt, { tag, name: dup[0] });
        if (!KNOWN.has(tag) && !tag.includes('-')) fault('unknown', lt, { tag, like: like(tag) });

        const up = top() ?? null;
        if (up && (up.tag === 'p' || /^h[1-6]$/.test(up.tag)) && BLOCK.has(tag)) fault('inside', lt, { tag, outer: up.tag });
        else if (HOME[tag] && !HOME[tag].includes(up?.tag)) fault('home', lt, { tag });
        count[tag] = (count[tag] ?? 0) + 1;
        const el = { tag, attrs, up, kids: [], start: lt, openEnd: p, closeStart: p, end: p, closed: VOID.has(tag), text: '', line: line(lt), n: count[tag] - 1, lost: null };
        up?.kids.push(el);
        els.push(el);
        if (!VOID.has(tag)) open.push(el);
        i = p;
        if ((tag === 'script' || tag === 'style') && !el.closed) { const end = code.toLowerCase().indexOf(`</${tag}`, p); if (end > p) i = end; }
    }
    for (const el of open) { fault('unclosed', el.start, { tag: el.tag }); el.closeStart = el.end = code.length; }
    for (const el of els) el.text = plain(el.text);

    return { els, faults: faults.sort((a, b) => a.at - b.at), title: els.find((e) => e.tag === 'title')?.text ?? '', line };
}

const plain = (t) => t.replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&nbsp;/g, ' ').replace(/&#39;|&apos;/g, "'").replace(/&quot;/g, '"').replace(/\s+/g, ' ').trim();

/* ---------- Finding things: "ul > li", "nav a[href^=#]", "#hours" ---------- */
const PART = /^([a-z][a-z0-9]*|\*)?(?:#([\w-]+))?((?:\[[\w-]+(?:\^?=[^\]]*)?\])*)$/i;
function fits(el, part) {
    const m = PART.exec(part);
    if (!m) throw new Error(`Cannot read "${part}"`);
    if (m[1] && m[1] !== '*' && m[1] !== el.tag) return false;
    if (m[2] && el.attrs.id !== m[2]) return false;
    for (const [, name, how, want] of m[3].matchAll(/\[([\w-]+)(?:(\^?=)([^\]]*))?\]/g)) {
        const has = el.attrs[name];
        if (has === undefined || (how === '=' && has !== want) || (how === '^=' && !has.startsWith(want))) return false;
    }
    return true;
}
/** Every element that a small CSS selector names, in the order of the page. */
export function find(doc, selector) {
    const parts = selector.trim().split(/\s*(>)\s*|\s+/).filter(Boolean);
    const test = (el, k) => {
        if (!fits(el, parts[k])) return false;
        if (k === 0) return true;
        if (parts[k - 1] === '>') return !!el.up && test(el.up, k - 2);
        for (let u = el.up; u; u = u.up) if (test(u, k - 1)) return true;
        return false;
    };
    return doc.els.filter((el) => test(el, parts.length - 1));
}

/* ---------- Colours: the same letters as in the editor, as spans, line by line ---------- */
const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
/** @returns {string[]} one piece of HTML for every line */
export function paint(code) {
    const out = [''];
    const put = (cls, text) => text.split('\n').forEach((t, n) => {
        if (n) out.push('');
        if (t) out[out.length - 1] += cls ? `<i class="${cls}">${esc(t)}</i>` : esc(t);
    });
    let last = 0;
    for (const m of code.matchAll(/<!--[\s\S]*?(?:-->|$)|<![^>\n]*>?|(<\/?)([a-zA-Z][\w-]*)((?:"[^"\n]*"|'[^'\n]*'|[^<>"']|["'])*)(>?)/g)) {
        put('', code.slice(last, m.index));
        last = m.index + m[0].length;
        if (!m[1]) { put('k-c', m[0]); continue; }
        put('k-p', m[1]); put('k-t', m[2]);
        let from = 0;
        for (const a of m[3].matchAll(/([^\s=<>"'/]+)|("[^"\n]*"?|'[^'\n]*'?)/g)) { put('', m[3].slice(from, a.index)); from = a.index + a[0].length; put(a[1] ? 'k-a' : 'k-v', a[0]); }
        put('', m[3].slice(from));
        put('k-p', m[4]);
    }
    put('', code.slice(last));
    return out;
}

/* ---------- Helping with the typing ---------- */
/** Every line starts where its place in the page says: two spaces for each part it is in. */
export function tidy(code) {
    const doc = read(code), out = [];
    let at = 0;
    for (const row of code.split('\n')) {
        const from = at + row.length - row.trimStart().length;
        at += row.length + 1;
        const deep = row.trim() ? doc.els.filter((e) => !isVoid(e.tag) && e.start < from && e.closeStart > from).length : 0;
        out.push(row.trim() ? '  '.repeat(deep) + row.trim() : '');
    }
    return out.join('\n').replace(/\n{3,}/g, '\n\n');
}
/** An empty line where the next thing goes. @returns {{code: string, caret: number}|null} */
export function place(code, where) {
    const doc = read(code), [how, selector] = Object.entries(where)[0], el = find(doc, selector).pop();
    if (!el) return null;
    const lineOf = (at) => code.lastIndexOf('\n', at - 1) + 1;
    const indent = /^[ \t]*/.exec(code.slice(lineOf(el.start)))[0];
    if (how === 'in') { // the last thing inside it
        if (!el.closed) return null;
        const row = lineOf(el.closeStart);
        if (row <= el.start) { const pad = `${indent}  `, add = `\n${pad}\n${indent}`; return { code: code.slice(0, el.closeStart) + add + code.slice(el.closeStart), caret: el.closeStart + 1 + pad.length }; } // <form></form> on one line
        const empty = /\n([ \t]*)\n[ \t]*$/.exec(code.slice(el.openEnd, el.closeStart));
        if (empty) return { code, caret: el.openEnd + empty.index + 1 + empty[1].length };
        return { code: `${code.slice(0, row)}${indent}  \n${code.slice(row)}`, caret: row + indent.length + 2 };
    }
    if (how === 'first') { // right after its opening tag
        const next = /^\n([ \t]*)(?=\n)/.exec(code.slice(el.openEnd));
        if (next) return { code, caret: el.openEnd + next[0].length };
        return { code: `${code.slice(0, el.openEnd)}\n${indent}  ${code.slice(el.openEnd)}`, caret: el.openEnd + 3 + indent.length };
    }
    if (how === 'before') {
        const row = lineOf(el.start), above = /(?:^|\n)([ \t]*)\n$/.exec(code.slice(0, row));
        if (above) return { code, caret: row - 1 };
        return { code: `${code.slice(0, row)}${indent}\n${code.slice(row)}`, caret: row + indent.length };
    }
    const eol = code.indexOf('\n', el.end), end = eol < 0 ? code.length : eol, next = /^\n([ \t]*)(?=\n)/.exec(code.slice(end));
    if (next) return { code, caret: end + next[0].length };
    return { code: `${code.slice(0, end)}\n${indent}${code.slice(end)}`, caret: end + 1 + indent.length };
}
/** Curly quotes, which phones like to write, do not work in code. */
export const straight = (t) => t.replace(/[\u201c\u201d\u201e\u00ab\u00bb]/g, '"').replace(/[\u2018\u2019\u201a]/g, "'");
