/* What a policy opens and shuts. Every file has doors: open it, save over it, delete it. Whether one is open is decided by
   the same engine as in the IAM lab of the lessons (public/js/iks-iam.js); here is what a step asks for, and which line
   it is because of. The steps are data (database/data/workshops/*.json). */
import '../../../../public/js/iks-iam.js';
import { read, faultSays, arr, like } from './policy.js';
import { letter } from './talk.js';

const { evaluate, conditionHolds, globRegex } = globalThis.IksIam;
const code = (t) => `\`${t}\``;
const and = (all) => (all.length < 2 ? all.join('') : `${all.slice(0, -1).join(', ')} and ${all.at(-1)}`);
export const ACTS = { open: 's3:GetObject', save: 's3:PutObject', delete: 's3:DeleteObject', list: 's3:ListBucket' };
const ALL = { Version: '2012-10-17', Statement: [{ Sid: 'AdministratorAccess', Effect: 'Allow', Action: '*', Resource: '*' }] };
const MFA = 'aws:MultiFactorAuthPresent';

/* ---------- a request: who, what, on what ---------- */
export const home = (w) => `arn:aws:s3:::${w.bucket}`;
/**
 * @param {string} text like 'open reports/2026-12.pdf', 'list', 'p.ewane: delete children/register.csv +code',
 *                      'open //another-bucket/file', 's3:PutBucketPolicy'
 */
export function request(text, w, person) {
    const [, by, what, on, signed] = /^(?:([\w.]+): )?(\S+?)(?: (?!\+code)(\S+))?( \+code)?$/.exec(text);
    const action = ACTS[what] ?? what, resource = !on ? home(w) : on.startsWith('//') ? `arn:aws:s3:::${on.slice(2)}` : on === '*' ? on : `${home(w)}/${on}`;
    return { text, who: by ?? person, what, file: on ?? null, code: !!signed, action, resource };
}
export const spelled = (q, person) => `${q.who === person ? '' : `${q.who}: `}${q.what}${q.file ? ` ${q.file}` : ''}${q.code ? ' +code' : ''}`;
const context = (q) => ({ [MFA]: q.code ? 'true' : 'false' });

/** @param {{policy: ?Object, bucket: ?Object}} docs as read() gives them; a policy that can't be read does nothing */
export function ask(q, docs, w) {
    const scn = {
        account: w.account, policies: { own: docs.policy?.doc ?? { Statement: [] }, all: ALL }, resource_policies: docs.bucket?.doc ? { [home(w)]: docs.bucket.doc } : {},
        principals: Object.entries(w.persons).map(([name, p]) => ({ name, type: 'user', policies: [p.admin ? 'all' : 'own'] })),
    };
    return evaluate(scn, { principal: q.who, action: q.action, resource: q.resource, context: context(q) });
}
export const allowed = (q, docs, w) => ask(q, docs, w).decision === 'allowed';

/** What AWS writes on the screen, word for word (IAM User Guide, "Access denied error messages"). */
export function answer(q, docs, w) {
    const { decision, by } = ask(q, docs, w), from = by?.kind === 'resource' ? 'a resource-based' : 'an identity-based';
    if (decision === 'allowed') return { decision, by, text: null };
    return { decision, by, text: `User: arn:aws:iam::${w.account}:user/${q.who} is not authorized to perform: ${q.action} on resource: "${q.resource}" ${decision === 'explicit_deny' ? `with an explicit deny in ${from} policy` : `because no identity-based policy allows the ${q.action} action`}` };
}

/* ---------- how AWS compares: every statement, part by part ---------- */
const fit = (patterns, value, any) => arr(patterns).some((p) => globRegex(p, any).test(value));
/** @returns {{sid: string, effect: string, on: string, line: number, who: ?boolean, action: boolean, resource: boolean, condition: ?boolean, all: boolean, x: ?Object}[]} */
export function compare(q, docs, w) {
    const one = (x, on, n, many) => {
        const s = x.s, action = s.NotAction === undefined ? fit(s.Action, q.action, true) : !fit(s.NotAction, q.action, true), resource = s.NotResource === undefined ? fit(s.Resource, q.resource) : !fit(s.NotResource, q.resource);
        const who = on === 'bucket' ? !!persons(s, q, w) : null, condition = s.Condition ? conditionHolds(s.Condition, { ...context(q), 'aws:username': q.who }).ok : null;
        return { sid: s.Sid || (many ? `Statement ${n + 1}` : 'Your statement'), effect: s.Effect, on, line: x.line, who, action, resource, condition, all: action && resource && who !== false && condition !== false, x };
    };
    const own = w.persons[q.who]?.admin ? [{ s: ALL.Statement[0], line: 0 }] : docs.policy?.doc ? docs.policy.all : [], theirs = docs.bucket?.doc ? docs.bucket.all : [];
    return [...own.map((x, n) => one(x, w.persons[q.who]?.admin ? 'admin' : 'policy', n, own.length > 1)), ...theirs.map((x, n) => one(x, 'bucket', n, theirs.length > 1))];
}
/** Is this person meant? The engine knows how to read a Principal. */
const persons = (s, q, w) => allowed(q, { policy: null, bucket: { doc: { Statement: [{ Effect: 'Allow', ...(s.NotPrincipal === undefined ? { Principal: s.Principal } : { NotPrincipal: s.NotPrincipal }), Action: '*', Resource: '*' }] } } }, { ...w, persons: { [q.who]: {} } });

/** The end of the comparison, in one sentence. */
export function because(q, docs, w) {
    const { decision, by } = ask(q, docs, w);
    if (decision === 'allowed') return by.policy === 'all' ? 'An administrator may do everything, unless something says `Deny`.' : `${by.sid ? code(by.sid) : 'This statement'} fits in every part and says \`Allow\`: open.`;
    if (decision === 'explicit_deny') return `${by.sid ? code(by.sid) : 'This statement'} fits in every part and says \`Deny\`. That counts more than every \`Allow\`.`;
    return 'No statement fits in every part. What nobody allows stays shut.';
}

/* ---------- in words ---------- */
const VERB = { 's3:getobject': 'open', 's3:putobject': 'save', 's3:deleteobject': 'delete', '*': 'do everything', 's3:*': 'do everything in S3', 's3:listbucket': 'see the list of' };
const DOING = { open: 'Opening a file', save: 'Saving a file', delete: 'Deleting a file', list: 'Seeing the list' };
const does = (q) => ({ open: `open ${code(q.file)}`, save: `save ${code(q.file)}`, delete: `delete ${code(q.file)}`, list: 'see the list of files' }[q.what] ?? `do ${code(q.action)}`);
const other = (q) => (q.file?.startsWith('//') ? `open files of another bucket, ${code(q.file.slice(2).split('/')[0])}` : q.what.includes(':') ? `change the rules of the bucket (${code(q.action)})` : does(q));
export const named = (q, w) => w.persons[q.who]?.name ?? q.who;

function things(patterns, w, every = 'every') {
    return and(arr(patterns).map((p) => {
        const rest = p.startsWith(home(w)) ? p.slice(home(w).length) : null;
        if (p === '*') return 'everything in the whole account';
        if (rest === null) return p.startsWith('arn:aws:s3:::') ? code(p.slice(13)) : code(p);
        if (rest === '') return `the bucket ${code(w.bucket)} itself`;
        if (rest === '/*') return `${every} file in ${code(w.bucket)}`;
        const dir = /^\/([^*?]+\/)\*$/.exec(rest);
        return dir ? `${every} file in ${code(dir[1])}` : code(rest.replace(/^\//, ''));
    }));
}
/** A statement as a person would say it. */
export function tells(s, w, on, owner = w.person) {
    if (!s.Effect || !(s.Action ?? s.NotAction) || !(s.Resource ?? s.NotResource)) return '';
    const acts = arr(s.Action ?? []), known = acts.map((a) => VERB[a.toLowerCase()] ?? `do ${code(a)}`), all = known.find((v) => v.startsWith('do everything'));
    const every = s.Principal === '*' || arr(s.Principal?.AWS).includes('*'), who = on === 'bucket' ? (every ? '' : and(arr(s.Principal?.AWS ?? []).map((a) => code(a.split('/').at(-1)))) || 'Whoever is named') : w.persons[owner]?.name;
    const verb = s.NotAction !== undefined ? `do everything except ${and(arr(s.NotAction).map(code))}` : all ?? and(known), thing = s.NotResource !== undefined ? `everything except ${things(s.NotResource, w)}` : things(s.Resource, w, s.Effect === 'Deny' ? 'any' : 'every');
    const list = acts.length === 1 && acts[0].toLowerCase() === 's3:listbucket', what = list ? (arr(s.Resource).includes(home(w)) ? `see the list of files in ${code(w.bucket)}` : `see a list of ${thing}, but only a bucket has a list`) : `${verb}${/^do /.test(verb) ? ' with' : ''} ${thing}`;
    const mfa = Object.entries(s.Condition ?? {}).flatMap(([op, test]) => Object.entries(test ?? {}).filter(([k]) => k.toLowerCase() === MFA.toLowerCase()).map(([, v]) => (op.startsWith('Bool') ? String(arr(v)[0]) : null)))[0];
    const when = !s.Condition ? '' : mfa === 'true' ? ', but only signed in with the code from the phone' : mfa === 'false' ? ', but only signed in without the code from the phone' : ', but only when the condition fits';
    if (s.Effect === 'Deny') return `${every && on === 'bucket' ? 'Nobody may' : `${who} may never`} ${what}${when}.`;
    return `${every && on === 'bucket' ? 'Everybody, even without an account,' : who} may ${what}${when}.`;
}
const ACTION = { 's3:getobject': 'open a file', 's3:putobject': 'save a file, a new one or over an old one', 's3:deleteobject': 'delete a file', 's3:listbucket': 'see the list of files', 's3:*': 'everything S3 can do', '*': 'everything in AWS' };
/** What the line of the cursor is there for. */
export function part(r, line, w) {
    const x = r.all.find((s) => s.line <= line && s.end >= line), raw = r.text.split('\n')[line - 1] ?? '';
    if (!x) return /"Version"/.test(raw) ? '`Version`: the version of the policy language. It is always this date.' : /"Statement"/.test(raw) ? '`Statement`: here the list of statements begins.' : '';
    const key = Object.keys(x.keys).filter((k) => x.keys[k].line <= line && x.keys[k].end >= line).at(-1), v = x.s[key];
    if (key === 'Sid') return '`Sid`: a name for people. AWS never compares it.';
    if (key === 'Effect') return v === 'Deny' ? '`Deny`: what fits this statement is refused, whatever the others say.' : '`Allow`: what fits this statement is open.';
    if (key === 'Principal') return '`Principal`: who is meant. `"*"` is everybody.';
    if (key === 'Condition') return '`Condition`: one more thing that has to be true.';
    if (key === 'Action' || key === 'Resource') {
        const here = arr(v).filter((p, n) => x.where(key, n) === line), all = here.length ? here : arr(v);
        return key === 'Action' ? all.map((a) => `${code(a)}: ${ACTION[a.toLowerCase()] ?? 'one of many actions'}`).join('. ') + '.' : `\`Resource\`: ${things(all, w)}.`;
    }
    return '';
}

/* ---------- why a door is shut, or open ---------- */
/** An address that does not fit: what is different about it. own: the hint of the step goes on from here */
function address(p, q, w) {
    if (!p.startsWith('arn:aws:s3:::')) return { why: 'other', say: '', own: true };
    const [name, ...rest] = p.slice(13).split('/'), path = rest.join('/'), folder = rest[0], dirs = [...new Set(w.files.map((f) => f.key.split('/')[0]))], [dir] = (q.file ?? '').split('/');
    if (name !== w.bucket && !/[*?]/.test(name)) return { why: 'bucket', say: `The bucket is called ${code(w.bucket)}, and here stands ${code(name || 'nothing')}. Compare them letter by letter.` };
    if (q.what === 'list') return p === home(w) ? null : { why: 'files', say: `Only the bucket has a list, a file has none. So this address ends after ${code(w.bucket)}, with nothing behind it.` };
    if (!rest.length) return { why: 'nofile', say: `This is the address of the bucket itself. You want the files in it, so go on behind it: a slash, the folder, and a star, like ${code(`/${dir}/*`)}.` };
    if (folder === '') return { why: 'slash', say: 'Two slashes stand here, one after the other. One is enough.' };
    const same = dirs.find((d) => d !== folder && d.toLowerCase() === folder.toLowerCase());
    if (same) return { why: 'case', say: `In an address, small and capital letters are different. The folder is called ${code(`${same}/`)}.` };
    if (rest.length === 1 && dirs.includes(folder) || (rest.length === 2 && rest[1] === '' && dirs.includes(folder))) return { why: 'folder', say: `This is only the name of the folder, and no file is called like that. Put ${rest.length === 1 ? 'a slash and a star' : 'a star'} behind it: ${code(`${folder}/*`)} fits every file in it.` };
    if (!dirs.includes(folder) && !/[*?]/.test(folder)) {
        const near = like(folder, dirs, 3);
        return rest.length === 1 && w.files.some((f) => f.key.endsWith(`/${folder}`)) ? { why: 'nofolder', say: `The folder is missing: the file is called ${code(w.files.find((f) => f.key.endsWith(`/${folder}`)).key)}.` } : { why: 'dir', say: `There is no folder ${code(`${folder}/`)} here.${near ? ` It is called ${code(`${near}/`)}.` : ` The folders are ${and(dirs.map((d) => code(`${d}/`)))}.`}` };
    }
    if (folder !== dir) return { why: 'elsewhere', say: '', own: true };
    if (w.files.some((f) => f.key === path)) return { why: 'exact', say: `This address fits exactly one file, ${code(path)}.`, own: true };
    if (!/[*?]/.test(path)) { const near = like(path, w.files.map((f) => f.key), 4); return { why: 'nofilename', say: `No file is called ${code(path)}.${near ? ` Did you mean ${code(near)}?` : ''}` }; }
    return { why: 'pattern', say: `${code(path)} does not fit ${code(q.file)}. The star stands for any letters, everything else has to be the same.` };
}

/** The door should be open, but it is shut. @returns {{why: string, say: string, line: ?number, own?: boolean}} */
export function whyShut(q, docs, w, on) {
    const rows = compare(q, docs, w), { decision } = ask(q, docs, w), at = (r, k, n) => (r.on === on ? r.x.where(k, n) : null), nr = (r) => (r.sid.startsWith('Statement') || r.sid.startsWith('Your') ? 'This statement' : code(r.sid));
    if (decision === 'explicit_deny') {
        const r = rows.find((x) => x.all && x.effect === 'Deny'), wide = r.on === 'bucket' ? broad(r, q, w) : null;
        return r.on === 'bucket' && on === 'bucket' ? { why: 'locked', line: at(r, wide.key), say: `Now ${named(q, w)} can't ${does(q)} any more. ${wide.say}` } : { why: 'effect', line: at(r, 'Effect'), say: `${nr(r)} says \`Deny\`, and that shuts. To open, the \`Effect\` has to be \`Allow\`.` };
    }
    const mine = rows.filter((r) => r.effect === 'Allow' && r.on !== 'admin').reverse();
    const cond = mine.find((r) => r.action && r.resource && r.condition === false);
    if (cond) return { why: 'condition', line: at(cond, 'Condition'), say: `${nr(cond)} fits, but its condition does not${q.code ? '' : ': this time, the code from the phone was not used'}.`, own: true };
    const file = mine.find((r) => r.resource), act = mine.filter((r) => r.action);
    const near = (r) => arr(r.x.s.Resource).map((p, n) => ({ n, r, ...(address(p, q, w) ?? { why: 'other', say: '', own: true }) }));
    if (file) {
        const s = arr(file.x.s.Action), others = act.flatMap(near).find((x) => !x.own);
        if (!others || file.x.s.Resource !== '*') return { why: 'action', line: at(file, 'Action'), say: `${nr(file)} fits ${q.what === 'list' ? 'the bucket' : 'the files'}, but not what is asked. ${DOING[q.what] ?? 'This'} is ${code(q.action)}, and here stands ${and(s.map(code)) || 'nothing'}.`, own: s.length > 0 && q.what !== 'list' };
    }
    const all = act.flatMap(near), good = all.find((x) => !x.own) ?? all.find((x) => x.why === 'exact') ?? null;
    if (good) return { why: good.why, line: at(good.r, 'Resource', good.n), say: good.say, own: good.own };
    return { why: act.length ? 'elsewhere' : mine.length ? 'noaction' : 'none', line: null, say: '', own: true };
}

/** A statement that reaches too far: which of its two parts is it? */
function broad(r, q, w) {
    const s = r.x.s, acts = arr(s.Action), res = arr(s.Resource), a = acts.findIndex((p) => globRegex(p, true).test(q.action)), n = res.findIndex((p) => globRegex(p).test(q.resource)), p = res[n] ?? '*', path = p.slice(home(w).length + 1), dir = (q.file ?? '').split('/')[0];
    const all = p === '*' || !p.startsWith(home(w)), wide = all || !path.startsWith(`${dir}/`), star = /[*?]/.test(acts[a] ?? '*');
    if (all && star) return { key: 'Action', n: a, say: `${code(acts[a] ?? 'NotAction')} is every action, and ${code(p)} is every place. Together they open the whole account.`, why: 'both' };
    if (all) return { key: 'Resource', n, say: `${code(p)} is everything there is, in every bucket. Name the folder: ${code(`${home(w)}/…/*`)}.`, why: 'everything' };
    if (wide && q.file && !q.file.startsWith('//')) return { key: 'Resource', n, why: 'wide', say: path === '*' ? `${code('/*')} right behind the bucket fits every folder. Name the one you mean before the star.` : /^[^/]+\*$/.test(path) ? `Without a slash before the star, ${code(path)} also fits a folder like ${code(`${q.file.split('/')[0]}/`)}. Write ${code(`${path.slice(0, -1)}/*`)}.` : `${code(path)} fits more than you want.` };
    return { key: 'Action', n: a, why: star ? 'wide action' : 'action', say: star ? `${code(acts[a] ?? 'NotAction')} fits every action that begins like this, also ${code(q.action)}. Name only what is needed.` : acts.length > 1 && res.length > 1 ? `every action in the list counts for every address in the list. Here they need two statements.` : `${code(q.action)} stands in the list of actions.` };
}

/** The door should be shut, but it is open. @param {boolean} coded with the code from the phone it may be open */
export function whyOpen(q, docs, w, on, coded = false) {
    const r = compare(q, docs, w).find((x) => x.all && x.effect === 'Allow'), x = r ? broad(r, q, w) : null;
    if (!x || r.on === 'admin') return { why: 'open', line: null, say: '', own: true };
    const loose = coded && !q.code && !r.x.s.Condition;
    return { why: loose ? 'password' : x.why, line: r.on !== on ? null : loose ? r.x.where('Resource') : r.x.where(x.key, x.n), sid: r.sid, say: loose ? `${code(r.sid)} opens it to whoever has the password.` : `${named(q, w)} could now ${other(q)}. That comes from ${code(r.sid)}: ${x.say.replace(/^`?[A-Z](?=[a-z]+ )/, (c) => c.toLowerCase())}`, own: loose };
}

/** It should say Deny, for everybody. */
function whyFree(q, docs, w) {
    const rows = compare(q, docs, w).filter((r) => r.on === 'bucket'), deny = rows.filter((r) => r.effect === 'Deny').reverse(), at = (r, k, n) => r.x.where(k, n);
    if (!rows.length) return { why: 'none', line: null, say: '', own: true };
    if (!deny.length) return { why: 'effect', line: at(rows[0], 'Effect'), say: rows[0].who && rows[0].x.s.Principal === '*' ? 'This says `Allow`, for everybody: an invitation to the whole world. To shut a door for good, write `Deny`.' : 'This says `Allow`, and that opens. To shut a door for good, write `Deny`.' };
    const r = deny.find((x) => x.action && x.resource) ?? deny.find((x) => x.resource) ?? deny[0];
    if (!r.action) return { why: 'action', line: at(r, 'Action'), say: `${DOING[q.what] ?? 'This'} is ${code(q.action)}, and here stands ${and(arr(r.x.s.Action).map(code))}.` };
    if (!r.resource) { const all = arr(r.x.s.Resource).map((p, n) => ({ n, ...(address(p, q, w) ?? {}) })), x = all.find((y) => !y.own) ?? all[0]; return { why: x.why, line: at(r, 'Resource', x.n), say: x.say, own: x.own }; }
    if (!r.who) return { why: 'who', line: at(r, 'Principal'), say: `This does not stop ${named(q, w)}. Everybody is meant: \`"Principal": "*"\`.` };
    return { why: 'condition', line: at(r, 'Condition'), say: 'With this condition, the door is shut only sometimes. Take the condition out.' };
}

/* ---------- the goals ---------- */
/** Whose request a step means, when it does not say so. */
export const asker = (step, w) => (step.who && !w.persons[step.who].admin ? step.who : w.person);
/** What may be open at the end: everything else would be too much. */
export function plan(step, steps, w) {
    const own = steps.some((s) => s.key === step.key) ? steps : [step], out = new Set();
    for (const g of own.flatMap((s) => s.goals)) for (const t of arr(g.open)) { const q = request(t, w, asker(step, w)); if (!w.persons[q.who]?.admin) { out.add(spelled(q, w.person)); if (!q.code) out.add(spelled({ ...q, code: true }, w.person)); } }
    return out;
}
/** Every door on the page, and a few behind it that nobody would think of. */
function rest(step, steps, w) {
    const keep = plan(step, steps, w), all = ['list', ...w.files.flatMap((f) => ['open', 'save', 'delete'].map((d) => `${d} ${f.key}`)), ...(w.behind ?? [])];
    return [...all, ...all.map((t) => `${t} +code`)].map((t) => request(t, w, asker(step, w))).filter((q) => !keep.has(spelled(q, w.person)));
}

/**
 * @param {Object} step
 * @param {string} text
 * @param {{w: Object, docs: Object, steps: Object[], before: Object[], tried: string[], line: number, said: ?number, over: boolean}} x docs: the other policy; before: the steps done so far; over: this step was finished before
 * @returns {{done: boolean[], ok: boolean, hint: ?{say: string, line: ?number, key: string}, q: ?Object, docs: Object, mine: ?Object, tip: ?string}} q: the request that shows what is wrong
 */
export function look(step, text, x) {
    if (step.kind === 'message') return { ...letter(step, text), docs: x.docs, mine: null };
    const { w } = x, on = step.doc ?? 'policy', mine = read(text, on === 'bucket' ? 'bucket' : 'person'), docs = { ...x.docs, [on]: mine };
    if (mine.fault) return { done: step.goals.map(() => false), ok: false, hint: { say: faultSays(mine.fault), line: mine.fault.line, key: mine.fault.kind }, docs, mine, tip: null };
    const all = step.goals.map((g) => judge(g, { ...x, step, docs, mine, on })), n = all.findIndex((r) => r), done = all.map((r) => !r);
    let hint = null, q = null;
    if (n >= 0) {
        const g = step.goals[n], r = all[n], own = g.hints?.[r.why];
        q = r.q ?? null;
        hint = { say: own ?? [r.say, r.own || !r.say ? g.hint : ''].filter(Boolean).join(' '), line: r.line ?? null, key: `${n} ${r.why} ${r.line ?? ''}` };
    } else for (const s of x.before) {
        const i = s.goals.findIndex((g) => doors(g) && judge(g, { ...x, step: s, docs, mine, on }));
        if (i >= 0) { const r = judge(s.goals[i], { ...x, step: s, docs, mine, on }); q = r.q; hint = { say: `What this step asks for is right. But something from before is gone: "${s.goals[i].say}" (step ${x.steps.indexOf(s) + 1}). ${r.say}`.trim(), line: r.line ?? null, key: `lost ${s.key}` }; break; }
    }
    return { done, ok: !hint, hint, q, docs, mine, tip: hint ? null : tip(mine) };
}
const doors = (g) => g.open || g.shut || g.deny;

/** @returns {?{why: string, say: string, line: ?number, own?: boolean}} null when the goal is reached */
function judge(g, x) {
    const { w, docs, mine, on, step, steps } = x, q = (t) => request(t, w, asker(step, w)), many = (v) => arr(v).map(q);
    if (g.open) { const no = many(g.open).find((r) => !allowed(r, docs, w)); return no ? { ...whyShut(no, docs, w, on), q: no } : null; }
    if (g.shut) { const no = (g.shut === 'rest' ? rest(step, steps, w) : many(g.shut)).find((r) => allowed(r, docs, w)); return no ? { ...whyOpen(no, docs, w, on, !!step.sign && plan(step, steps, w).has(spelled({ ...no, code: true }, w.person))), q: no } : null; }
    if (g.deny) { const no = many(g.deny).find((r) => ask(r, docs, w).decision !== 'explicit_deny'); return no ? { ...whyFree(no, docs, w), q: no } : null; }
    if (g.try) { return x.over || many(g.try).some((r) => x.tried.includes(spelled(r, w.person)) && allowed(r, docs, w) === (g.is === 'open')) ? null : { why: x.tried.length ? 'other' : 'none', say: '', line: null, own: true }; }
    if (g.line) {
        const s = mine.all.find((y) => !g.sid || y.sid === g.sid), key = s && Object.keys(s.keys).find((k) => s.keys[k].line <= x.line && s.keys[k].end >= x.line);
        return x.over || key === g.line ? null : { why: key ?? 'none', say: '', line: null, own: true };
    }
    if (g.verdict) return x.said === step.verdict.right ? null : { why: 'none', say: '', line: null, own: true };
    return null;
}
/** It is right. Is there still something to learn about it? */
function tip(mine) {
    for (const { s } of mine.all) {
        const wild = arr(s.Action).find((a) => /^s3:[a-z]+\*/i.test(a));
        if (wild && s.Effect === 'Allow') return `${code(wild)} works. But it also fits actions nobody asked for, like ${code({ g: 's3:GetObjectAcl', p: 's3:PutObjectAcl', l: 's3:ListBucketVersions', d: 's3:DeleteObjectVersion' }[wild[3].toLowerCase()] ?? wild.replace('*', '…'))}. Whoever checks your work will ask why.`;
    }
    return null;
}

/* ---------- the page ---------- */
/** The doors of a person, row by row. state: open, shut or stop (a Deny) */
export function grid(who, signed, docs, w, keep, files = w.files) {
    const cell = (what, f) => { const q = request(`${what}${f ? ` ${f.key}` : ''}${signed ? ' +code' : ''}`, w, who), d = ask(q, docs, w).decision; return { what, text: spelled(q, w.person), state: d === 'allowed' ? 'open' : d === 'explicit_deny' ? 'stop' : 'shut', much: d === 'allowed' && !w.persons[who]?.admin && !keep.has(spelled(q, w.person)) }; };
    return [{ key: 'list', cells: [cell('list')] }, ...files.map((f) => ({ key: f.key, says: f.says, soon: f.soon, cells: ['open', 'save', 'delete'].map((d) => cell(d, f)) }))];
}
/** A round of the game: short rules, one of them opens the door. @returns {boolean[]} */
export function opens(piece, w) {
    const doc = (rules) => ({ doc: { Statement: rules.map(([Effect, Action, on, when]) => ({ Effect, Action, Resource: on === '*' ? '*' : on.startsWith(w.bucket) ? `arn:aws:s3:::${on}` : `${home(w)}/${on}`, ...(when ? { Condition: { Bool: { [MFA]: 'true' } } } : {}) })) } });
    return piece.lines.map((l) => allowed(request(piece.asks, w, w.person), { policy: doc(l.rules) }, w));
}

/** The next step that still has something to do. */
export function next(steps, at, x) {
    let n = at + 1;
    const text = (s) => x.docs[s.doc ?? 'policy']?.text;
    while (n < steps.length && !steps[n].alone && !steps[n].kind && !steps[n].add && text(steps[n]) !== undefined && look(steps[n], text(steps[n]), { ...x, before: [], over: false }).ok) n++;
    return n;
}
