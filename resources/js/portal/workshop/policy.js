/* Reads an AWS policy (written in JSON) the way a beginner writes it: where every part stands, and the
   first thing that is wrong with it, in words that help. What a policy opens and shuts is in doors.js. */
const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const code = (t) => `\`${t}\``;
export const arr = (x) => (x === undefined || x === null ? [] : Array.isArray(x) ? x : [x]);

/** @returns {{t: string, v: string, from: number, to: number, line: number, shut: ?boolean}[]} t: a sign, 'str', 'single' or 'word' */
export function tokens(text) {
    const out = [], RE = /("(?:[^"\\\n]|\\.)*"?)|('[^'\n]*'?)|([{}[\]:,])|([^\s{}[\],"']+)|(\n)|([^\S\n]+)/g;
    let line = 1;
    for (const m of text.matchAll(RE)) {
        const v = m[0], at = { v, from: m.index, to: m.index + v.length, line };
        if (m[1] !== undefined) out.push({ t: 'str', ...at, shut: v.length > 1 && v.endsWith('"') });
        else if (m[2] !== undefined) out.push({ t: 'single', ...at });
        else if (m[3] !== undefined) out.push({ t: v, ...at });
        else if (m[4] !== undefined) { // a word without quotes: a colon at its end belongs to the policy, not to the word
            const w = v.replace(/:+$/, '');
            if (w) out.push({ t: 'word', ...at, v: w, to: m.index + w.length });
            if (w !== v) out.push({ t: ':', v: ':', from: m.index + w.length, to: m.index + v.length, line });
        } else if (m[5] !== undefined) line++;
    }
    return out;
}

class Fault extends Error { constructor(kind, line, more = {}) { super(kind); this.f = { kind, line, ...more }; } }

/** JSON, and where every part of it stands. */
function parse(text) {
    const ts = tokens(text), where = new WeakMap();
    let i = 0;
    const at = () => ts[i], stop = (kind, tk, more) => { throw new Fault(kind, (tk ?? ts.at(-1))?.line ?? 1, more); };
    const string = (tk) => { if (!tk.shut) stop('quote', tk, { v: tk.v.slice(1).replace(/[,\s]+$/, '') }); try { return JSON.parse(tk.v); } catch { return tk.v.slice(1, -1); } };
    const wrong = (tk) => {
        if (tk.t === 'single') stop('single', tk, { v: tk.v.replace(/'/g, '') });
        if (tk.t === 'word') stop('bare', tk, { v: tk.v });
    };
    function value(opened) {
        const tk = at();
        if (!tk) stop('open', opened, { v: opened?.t ?? '{' });
        if (tk.t === 'str') { i++; return string(tk); }
        if (tk.t === 'word' && /^(true|false|null|-?\d+(\.\d+)?)$/.test(tk.v)) { i++; return JSON.parse(tk.v); }
        wrong(tk);
        if (tk.t === '{') return object(tk);
        if (tk.t === '[') return list(tk);
        return stop('novalue', ts[i - 1] ?? tk, { v: tk.t, key: ts[i - 2]?.v });
    }
    /** After a part: a comma, or the end. @returns {boolean} is there more? */
    function more(opened, end) {
        const tk = at(), prev = ts[i - 1];
        if (!tk) stop('open', opened, { v: opened.t });
        if (tk.t === end) return false;
        if (tk.t !== ',') {
            if (tk.t === '}' || tk.t === ']') stop('mismatch', tk, { v: tk.t, want: end, open: opened.line });
            if (tk.t === ':' && end === ']') stop('listkey', tk);
            stop('comma', prev, { next: tk.line });
        }
        i++;
        if (at()?.t === end) stop('trailing', tk, { v: end });
        if (at()?.t === ',') stop('twocommas', at());
        return true;
    }
    function object(opened) {
        const out = {}, info = { line: opened.line, from: opened.from, keys: {} };
        i++;
        where.set(out, info);
        if (at()?.t !== '}') do {
            const k = at();
            if (!k) stop('open', opened, { v: '{' });
            if (k.t === '{') stop('outside', k);
            if (k.t !== 'str') { wrong(k); stop('nokey', k, { v: k.v }); }
            const name = string(k);
            i++;
            if (at()?.t !== ':') stop('colon', k, { v: name });
            i++;
            const first = at();
            if (name in out) stop('twice', k, { v: name });
            out[name] = value(opened);
            info.keys[name] = { line: k.line, from: k.from, value: first?.line ?? k.line, start: first?.from ?? k.to, to: ts[i - 1].to, end: ts[i - 1].line };
        } while (more(opened, '}'));
        info.end = at().line; info.to = at().to; i++;
        return out;
    }
    function list(opened) {
        const out = [], info = { line: opened.line, from: opened.from, items: [] };
        i++;
        where.set(out, info);
        if (at()?.t !== ']') do { const first = at(); out.push(value(opened)); info.items.push({ line: first?.line ?? opened.line, from: first?.from, to: ts[i - 1].to }); } while (more(opened, ']'));
        info.end = at().line; info.to = at().to; i++;
        return out;
    }
    if (!ts.length) throw new Fault('empty', 1);
    if (ts[0].t !== '{') { wrong(ts[0]); stop('root', ts[0]); }
    const doc = value(null);
    if (at()) stop('after', at());
    return { doc, where };
}

/* ---------- a policy has to have the right parts ---------- */
const PARTS = ['Sid', 'Effect', 'Principal', 'NotPrincipal', 'Action', 'NotAction', 'Resource', 'NotResource', 'Condition'], ROOT = ['Version', 'Id', 'Statement'];
/** What S3 can be asked for. Only used to find a typing mistake, so it does not have to be complete. */
const S3 = 'GetObject PutObject DeleteObject ListBucket ListAllMyBuckets GetBucketLocation GetObjectVersion DeleteObjectVersion ListBucketVersions RestoreObject GetObjectTagging PutObjectTagging DeleteObjectTagging GetObjectAcl PutObjectAcl GetObjectAttributes GetObjectRetention PutObjectRetention GetObjectLegalHold PutObjectLegalHold AbortMultipartUpload ListMultipartUploadParts ListBucketMultipartUploads CreateBucket DeleteBucket GetBucketPolicy PutBucketPolicy DeleteBucketPolicy GetBucketAcl PutBucketAcl GetBucketVersioning PutBucketVersioning GetBucketTagging PutBucketTagging GetBucketLogging PutBucketLogging GetBucketCORS PutBucketCORS GetBucketWebsite PutBucketWebsite GetEncryptionConfiguration PutEncryptionConfiguration GetLifecycleConfiguration PutLifecycleConfiguration GetBucketPublicAccessBlock PutBucketPublicAccessBlock GetBucketNotification PutBucketNotification ReplicateObject ReplicateDelete'.split(' ');
const OTHER = { listobjects: 'ListBucket', listobjectsv2: 'ListBucket', listobject: 'ListBucket', listfiles: 'ListBucket', listbuckets: 'ListAllMyBuckets', readobject: 'GetObject', openobject: 'GetObject', downloadobject: 'GetObject', read: 'GetObject', open: 'GetObject', get: 'GetObject', getfile: 'GetObject', writeobject: 'PutObject', saveobject: 'PutObject', uploadobject: 'PutObject', editobject: 'PutObject', updateobject: 'PutObject', write: 'PutObject', save: 'PutObject', put: 'PutObject', putfile: 'PutObject', removeobject: 'DeleteObject', delete: 'DeleteObject', remove: 'DeleteObject', deletefile: 'DeleteObject' };
const KEYS = ['aws:MultiFactorAuthPresent', 'aws:SourceIp', 'aws:RequestedRegion', 'aws:PrincipalArn', 'aws:username', 'aws:SecureTransport', 'aws:CurrentTime', 's3:prefix'];
const OPS = ['Bool', 'StringEquals', 'StringNotEquals', 'StringLike', 'StringNotLike', 'IpAddress', 'NotIpAddress', 'ArnLike', 'ArnEquals', 'NumericLessThan', 'NumericGreaterThan', 'DateLessThan', 'DateGreaterThan', 'BoolIfExists', 'Null'];

/** How many letters have to change to make one word out of the other. */
export function far(a, b) {
    let row = Array.from({ length: b.length + 1 }, (x, i) => i);
    for (let i = 1; i <= a.length; i++) { const next = [i]; for (let j = 1; j <= b.length; j++) next[j] = Math.min(next[j - 1] + 1, row[j] + 1, row[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1)); row = next; }
    return row[b.length];
}
export const like = (word, all, most = 2) => { const w = word.toLowerCase(), near = all.map((x) => ({ x, d: far(w, x.toLowerCase()) })).sort((a, b) => a.d - b.d)[0]; return near && near.d <= Math.min(most, Math.floor(word.length / 3)) ? near.x : null; };

/** @param {string} kind 'person' (the policy of a person) or 'bucket' (the policy of the bucket itself, which says for whom) */
function check(doc, where, kind) {
    const stop = (k, line, more) => { throw new Fault(k, line, more); }, root = where.get(doc);
    for (const k of Object.keys(doc)) if (!ROOT.includes(k)) stop(PARTS.includes(k) ? 'loose' : 'key', root.keys[k].line, { v: k, like: like(k, ROOT) });
    if (doc.Statement === undefined) stop('nostatement', root.line);
    if (doc.Version !== undefined && doc.Version !== '2012-10-17') stop('version', root.keys.Version.line);
    const sids = new Set();
    arr(doc.Statement).forEach((s, n) => {
        if (!s || typeof s !== 'object' || Array.isArray(s)) stop('nostatement', root.keys.Statement.line);
        const info = where.get(s), line = (k) => info.keys[k].line, name = s.Sid ? code(s.Sid) : arr(doc.Statement).length > 1 ? `statement ${n + 1}` : 'the statement';
        for (const k of Object.keys(s)) if (!PARTS.includes(k)) stop('key', line(k), { v: k, like: like(k, PARTS, 3) });
        for (const k of ['Sid', 'Effect']) if (k in s && typeof s[k] !== 'string') stop('text', line(k), { v: k });
        if (s.Sid !== undefined) { if (!/^[A-Za-z0-9]+$/.test(s.Sid)) stop(s.Sid ? 'sid' : 'blank', line('Sid'), { v: s.Sid || 'Sid' }); if (sids.has(s.Sid)) stop('sids', line('Sid'), { v: s.Sid }); sids.add(s.Sid); }
        const need = (k, or) => { if (!(k in s) && !(or in s)) stop('missing', info.line, { v: k, name }); };
        need('Effect');
        if (!['Allow', 'Deny'].includes(s.Effect)) stop(s.Effect ? 'effect' : 'blank', line('Effect'), { v: s.Effect || 'Effect' });
        if (kind === 'bucket') need('Principal', 'NotPrincipal'); else if ('Principal' in s || 'NotPrincipal' in s) stop('principal', line('Principal' in s ? 'Principal' : 'NotPrincipal'));
        need('Action', 'NotAction');
        need('Resource', 'NotResource');
        const each = (k, fn) => { if (!(k in s)) return; const at = where.get(s[k])?.items; arr(s[k]).forEach((v, i) => { const l = at?.[i]?.line ?? line(k); if (typeof v !== 'string') stop('text', l, { v: k }); if (!v.trim()) stop('blank', l, { v: k }); if (/\s/.test(v)) stop('gap', l, { v }); fn(v, l); }); };
        for (const k of ['Action', 'NotAction']) each(k, (v, l) => {
            if (v === '*') return;
            const [service, ...rest] = v.split(':'), act = rest.join(':');
            if (!rest.length) stop('service', l, { v, like: OTHER[v.toLowerCase()] ?? like(v, S3) ?? v });
            if (service.toLowerCase() !== 's3' || /[*?]/.test(act) || S3.some((x) => x.toLowerCase() === act.toLowerCase())) return;
            const other = OTHER[act.toLowerCase()] ?? like(act, S3, 3);
            if (other || !act) stop(act ? 'action' : 'blank', l, { v: act ? v : k, like: `s3:${other}` });
        });
        for (const k of ['Resource', 'NotResource']) each(k, (v, l) => {
            if (v === '*') return;
            if (/^s3:\/\//.test(v)) stop('s3url', l, { v: v.slice(5) });
            if (!v.startsWith('arn:')) stop('arn', l, { v });
            const m = /^arn:aws:s3(:*)(.*)$/.exec(v);
            if (m && m[1].length !== 3) stop('colons', l, { v: m[2] });
            if (!m && /^arn:/.test(v) && like(v.split(':').slice(0, 3).join(':'), ['arn:aws:s3'], 3)) stop('arn3', l, { v });
        });
        if ('Condition' in s) {
            const c = s.Condition, l = line('Condition');
            if (!c || typeof c !== 'object' || Array.isArray(c) || !Object.keys(c).length) stop('condition', l);
            for (const [op, test] of Object.entries(c)) {
                const ol = where.get(c).keys[op].line, known = op.replace(/^(ForAnyValue|ForAllValues):/, '');
                if (KEYS.some((k) => k.toLowerCase() === op.toLowerCase())) stop('nooperator', ol, { v: op });
                if (!OPS.includes(known) && !OPS.includes(known.replace(/IfExists$/, ''))) stop('operator', ol, { v: op, like: like(op, OPS, 3) });
                if (!test || typeof test !== 'object' || Array.isArray(test) || !Object.keys(test).length) stop('nokeyin', ol, { v: op });
                for (const k of Object.keys(test)) { const near = KEYS.find((x) => x.toLowerCase() === k.toLowerCase()) ? null : like(k, KEYS, 4); if (near || !k.includes(':')) stop('ckey', where.get(test).keys[k].line, { v: k, like: near ?? 'aws:MultiFactorAuthPresent' }); }
                if (known === 'Bool' && Object.values(test).some((v) => !/^(true|false)$/i.test(String(v)))) stop('bool', ol);
            }
        }
    });
}

const say = (like2) => (like2 ? ` Did you mean ${code(like2)}?` : '');
const SAYS = {
    empty: () => 'There is nothing here yet. The button above the editor brings the policy of this step back.',
    root: () => 'A policy begins with `{` and ends with `}`.',
    quote: (f) => `The quote is opened here but never closed. Write a \`"\` at the end of ${f.v ? code(f.v) : 'it'}.`,
    single: (f) => `JSON only knows the double quote: \`"${f.v}"\`.`,
    bare: (f) => `${code(f.v)} needs a quote mark at both ends: \`"${f.v.replace(/^"|"$/g, '')}"\`.`,
    comma: () => 'A comma is missing at the end of this line, because something follows after it.',
    trailing: (f) => `This comma is too much. Nothing follows after it, only the ${code(f.v)}.`,
    twocommas: () => 'Two commas stand here, one after the other. Keep one.',
    colon: (f) => `A colon belongs between ${code(`"${f.v}"`)} and its value.`,
    novalue: () => 'After the colon, the value is missing.',
    nokey: (f) => `Here a word in quotes should stand, like \`"Effect"\`, and not ${code(f.v)}.`,
    listkey: () => 'In square brackets stand only values, with commas between them. A name with a colon belongs into curly brackets.',
    open: (f) => `The ${code(f.v)} of this line is never closed. Write ${code(f.v === '[' ? ']' : '}')} where it ends.`,
    mismatch: (f) => `Here stands ${code(f.v)}, but the bracket of line ${f.open} has to be closed first, with ${code(f.want)}.`,
    outside: () => 'This statement stands outside the list. Every statement belongs between the `[` and the `]` of `Statement`.',
    loose: (f) => `${code(f.v)} stands outside of a statement. It belongs between the curly brackets of a statement, in the list.`,
    after: () => 'The policy is already closed above this line. What you add belongs before the last `]`.',
    twice: (f) => `${code(f.v)} stands twice between the same brackets. Two values go into one list: \`["…", "…"]\`. Two statements each need their own brackets.`,
    nostatement: () => 'Something is missing: `"Statement"`, and a list of statements in square brackets.',
    version: () => 'Leave this date as it is: `"2012-10-17"`. It is the version of the language, not a day.',
    key: (f) => `A statement has no part with the name ${code(f.v)}.${say(f.like)}`,
    missing: (f) => `In ${f.name}, a part is missing: ${code(`"${f.v}"`)}.`,
    blank: (f) => `There is nothing between the quotes of ${code(f.v)} yet.`,
    text: (f) => `${code(f.v)} needs a text in quotes.`,
    gap: (f) => `No space inside the quotes: ${code(f.v.replace(/\s+/g, ''))}.`,
    sid: (f) => `A \`Sid\` has only letters and digits, no spaces and no signs: ${code(f.v.replace(/[^A-Za-z0-9]/g, '') || 'SeeNames')}.`,
    sids: (f) => `Two statements have the name ${code(f.v)}. Every statement needs its own.`,
    effect: (f) => (/^allow/i.test(f.v) || /^den/i.test(f.v) ? `Write it exactly like this: \`"${/^a/i.test(f.v) ? 'Allow' : 'Deny'}"\`, with a capital letter.` : `\`Effect\` can only be \`"Allow"\` or \`"Deny"\`, not ${code(f.v)}.`),
    principal: () => 'This policy already belongs to a person, so it has no `Principal`. Only the policy of a bucket says for whom it is.',
    service: (f) => `An action begins with its service and a colon: ${code(`s3:${f.like}`)}.`,
    action: (f) => `There is no action ${code(f.v)}. AWS takes it without a word, and then it never fits. You mean ${code(f.like)}.`,
    s3url: (f) => `\`s3://\` is how you write it in the command line. A policy needs the full address: ${code(`arn:aws:s3:::${f.v}`)}.`,
    arn: (f) => `An address in AWS begins with \`arn:\`. For a file in S3: ${code(`arn:aws:s3:::${/^[a-z0-9-]+(\/|$)/i.test(f.v) ? f.v.replace(/^\/+/, '') : 'bucket/folder/file'}`)}.`,
    arn3: () => 'Look at the beginning of the address, sign by sign: `arn:aws:s3:::`',
    colons: (f) => `Three colons stand before the name of the bucket: ${code(`arn:aws:s3:::${f.v}`)}.`,
    condition: () => 'A `Condition` has two pairs of brackets: how to compare, and in it what is compared. Look at the example.',
    nooperator: (f) => `Before ${code(f.v)}, AWS has to know how to compare. Put it into \`"Bool": { … }\`.`,
    operator: (f) => `AWS can't compare with ${code(f.v)}.${say(f.like ?? 'Bool')}`,
    nokeyin: (f) => `Between the brackets of ${code(f.v)} belongs what is compared, and with which value.`,
    ckey: (f) => `AWS does not know ${code(f.v)}, so it would never fit.${say(f.like)}`,
    bool: () => '`Bool` compares with `"true"` or `"false"`.',
};
export const faultSays = (f) => SAYS[f.kind](f);

/**
 * @param {string} text
 * @param {string} kind 'person' or 'bucket'
 * @returns {{doc: ?Object, fault: ?{kind: string, line: number}, all: Object[]}} all: the statements, each with the lines its parts stand on
 */
export function read(text, kind = 'person') {
    try {
        const { doc, where } = parse(text);
        const all = arr(doc.Statement).filter((s) => s && typeof s === 'object' && !Array.isArray(s)).map((s) => { const x = where.get(s); return { s, sid: s.Sid ?? '', line: x.line, end: x.end, from: x.from, to: x.to, keys: x.keys, where: (k, n) => where.get(s[k])?.items?.[n]?.line ?? x.keys[k]?.line ?? x.line }; });
        const box = Array.isArray(doc.Statement) ? where.get(doc.Statement) : null;
        try { check(doc, where, kind); return { doc, fault: null, all, box, text }; } catch (e) { if (e instanceof Fault) return { doc: null, fault: e.f, all, box, text }; throw e; }
    } catch (e) {
        if (!(e instanceof Fault)) throw e;
        return { doc: null, fault: e.f, all: [], box: null, text };
    }
}

/** The lines with colours: the names of the parts, yes and no, actions and addresses. */
export function paint(text) {
    let out = '', at = 0;
    const ts = tokens(text);
    ts.forEach((t, i) => {
        const v = t.v.replace(/"/g, ''), key = t.t === 'str' && ts[i + 1]?.t === ':';
        const css = t.t === 'str' ? (key ? 'k-t' : v === 'Deny' ? 'k-no' : v === 'Allow' ? 'k-n' : 'k-v') : t.t === 'single' || t.t === 'word' ? '' : 'k-p';
        const body = !key && t.t === 'str' ? esc(t.v).replace(/\*/g, '<b>*</b>') : esc(t.v); // a star reaches far, so it is easy to see
        out += esc(text.slice(at, t.from)) + (css ? `<i class="${css}">${body}</i>` : body);
        at = t.to;
    });
    return (out + esc(text.slice(at))).split('\n');
}
/** One part of a statement on each line, the way AWS writes it. Short lists, and what a condition compares, stay together. */
function laid(v, pad = '', key = '') {
    if (v === null || typeof v !== 'object') return JSON.stringify(v);
    const list = Array.isArray(v), all = list ? v : Object.entries(v), plain = Object.values(v).every((x) => x === null || typeof x !== 'object' || (Array.isArray(x) && x.every((y) => typeof y !== 'object')));
    const [a, b] = list ? '[]' : '{}', part = (x, inner) => (list ? laid(x, inner) : `${JSON.stringify(x[0])}: ${laid(x[1], inner, x[0])}`);
    if (!all.length) return a + b;
    if (plain && (list || key) && key !== 'Statement') { const row = all.map((x) => part(x, pad)).join(', '); if (row.length < 80) return list ? `[${row}]` : `{ ${row} }`; }
    return `${a}\n${all.map((x) => `${pad}  ${part(x, `${pad}  `)}`).join(',\n')}\n${pad}${b}`;
}
/** Every line stands as far in as its brackets are deep. A policy that is complete, but crowded into few lines, gets a line for each part. */
export function tidy(text, kind) {
    const whole = read(text, kind);
    if (whole.doc && whole.all.some((x) => { const rows = [x.line, ...Object.values(x.keys).map((k) => k.line)]; return new Set(rows).size < rows.length; })) return laid(whole.doc);
    const ts = tokens(text);
    let deep = 0;
    return text.split('\n').map((row, i) => {
        const mine = ts.filter((t) => t.line === i + 1), shuts = mine.findIndex((t) => t.t !== '}' && t.t !== ']'), first = shuts < 0 ? mine.length : shuts;
        const here = Math.max(0, deep - first);
        for (const t of mine) { if (t.t === '{' || t.t === '[') deep++; else if (t.t === '}' || t.t === ']') deep = Math.max(0, deep - 1); }
        return row.trim() ? '  '.repeat(here) + row.trim() : '';
    }).join('\n');
}
/** One more statement at the end of the list, or an empty line for one. @returns {?{code: string, at: number, line: number}} at: where it begins */
export function append(text, statement = null) {
    const { box } = read(text);
    if (!box) return null;
    const end = box.items.length ? box.items.at(-1).to : box.from + 1, rest = text.slice(end).replace(/^\s*\]/, '\n  ]');
    const more = statement === null ? '    ' : statement.split('\n').map((l) => `    ${l}`).join('\n'), head = `${text.slice(0, end)}${statement !== null && box.items.length ? ',' : ''}\n`;
    return { code: head + more + rest, at: head.length + 4, line: head.split('\n').length };
}
/** How many brackets are open before this place, and whether it is inside quotes. */
export function inside(text, at) {
    const open = [];
    let quote = false;
    for (const t of tokens(text.slice(0, at))) { if (t.t === '{' || t.t === '[') open.push(t.t); else if (t.t === '}' || t.t === ']') open.pop(); quote = t.t === 'str' && !t.shut && t.to === at; }
    return { open, quote };
}
