import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { read, paint, tidy, append, faultSays, inside } from '../../resources/js/portal/workshop/policy.js';
import { look, next, plan, grid, request, answer, because, allowed, opens, tells, part, compare } from '../../resources/js/portal/workshop/doors.js';

const cfg = JSON.parse(readFileSync(new URL('../../database/data/workshops/ghef-closed-file.json', import.meta.url), 'utf8')), w = cfg.world;
const text = (x) => [].concat(x).join('\n'), A = 'arn:aws:s3:::ghef-office', step = (k) => cfg.steps.find((s) => s.key === k);
const st = (sid, action, resource, effect = 'Allow', more = {}) => ({ Sid: sid, Effect: effect, ...(more.Principal ? { Principal: more.Principal } : {}), Action: action, Resource: resource, ...(more.Condition ? { Condition: more.Condition } : {}) });
const doc = (...all) => JSON.stringify({ Version: '2012-10-17', Statement: all }, null, 2);
const see = (s, code, x = {}) => look(s, code, { w, docs: { policy: null, bucket: null }, steps: cfg.steps, before: [], tried: [], line: 0, said: null, over: false, ...x });
const statement = (code, sid) => read(code).all.find((x) => x.sid === sid);
/** What a step shows is put into the policy: a new statement at the end, or in the place of the old one. */
function solve(code, s, kind) {
    const show = text(s.show), sid = JSON.parse(show).Sid, old = read(code, kind).all.find((x) => x.sid === sid);
    return old ? code.slice(0, old.from) + show + code.slice(old.to) : append(code, show).code;
}

test('the reader says what is wrong with a policy, and in which line', () => {
    const good = text(cfg.docs.policy);
    assert.equal(read(good).fault, null);
    const lines = good.split('\n'), wrong = (n, from, to, kind, line = n) => { const l = [...lines]; assert.ok(l[n - 1].includes(from), `${n}: ${from}`); l[n - 1] = l[n - 1].replace(from, to); const f = read(l.join('\n')).fault; assert.deepEqual([f?.kind, f?.line], [kind, line], `${from} -> ${to}: ${JSON.stringify(f)}`); assert.ok(faultSays(f).length > 15); return faultSays(f); };
    wrong(5, 'Reports"', 'Reports', 'quote');
    wrong(5, '"ReadReports"', "'ReadReports'", 'single');
    wrong(5, '"ReadReports"', 'ReadReports', 'bare');
    wrong(5, ',', '', 'comma');
    wrong(5, 'ReadReports', 'Read Reports', 'sid');
    wrong(6, '"Allow"', '"allow"', 'effect');
    wrong(6, '"Allow"', 'true', 'text');
    wrong(6, '"Effect":', '"Effect"', 'colon');
    assert.match(wrong(6, 'Effect', 'Efect', 'key'), /`Effect`/);
    assert.match(wrong(7, 'Action', 'Actions', 'key'), /`Action`/);
    assert.match(wrong(7, 's3:GetObject', 's3:GetObjekt', 'action'), /s3:GetObject/);
    assert.match(wrong(7, 's3:GetObject', 's3:ReadObject', 'action'), /s3:GetObject/);
    assert.match(wrong(7, 's3:GetObject', 'GetObject', 'service'), /`s3:GetObject`/);
    assert.match(wrong(7, 's3:GetObject', 's3:ListObjects', 'action'), /s3:ListBucket/);
    assert.match(wrong(8, 'arn:aws:s3:::', 's3://', 's3url'), /arn:aws:s3:::ghef-office\/reports/);
    assert.match(wrong(8, 'arn:aws:s3:::', 'arn:aws:s3::', 'colons'), /arn:aws:s3:::ghef-office/);
    wrong(8, 'arn:aws:s3:::', 'arn:aws:s4:::', 'arn3');
    wrong(8, 'arn:aws:s3:::', '', 'arn');
    wrong(8, 'reports/', 'reports /', 'gap');
    wrong(8, 'pdf"', 'pdf",', 'trailing');
    wrong(2, '2012-10-17', '2027-01-05', 'version');
    wrong(9, '}', '},', 'trailing');
    wrong(9, '}', '', 'mismatch', 10);
    wrong(11, '}', '', 'open', 1);
    wrong(7, '"Action": "s3:GetObject",', '', 'missing', 4);
    wrong(8, '"Resource"', '"Action"', 'twice');
    wrong(8, '"Resource": "', '"Principal": "*", "Resource": "', 'principal');
    wrong(4, '{', '', 'listkey', 5);
    wrong(10, ']', '], "Action": "x"', 'loose');
    assert.equal(read('').fault.kind, 'empty');
    assert.equal(read(good, 'bucket').fault.kind, 'missing', 'a bucket has to say for whom');
    const two = append(good, text(cfg.end.quick)).code;
    assert.equal(read(two).all.length, 2);
    assert.equal(read(two.replace('    },\n', '    }\n')).fault.kind, 'comma');
    assert.equal(read(two.replace('  ]', '  ],\n    { "Sid": "X" }')).fault.kind, 'outside');
    assert.equal(read(doc(st('A', 's3:GetObject', '*'), st('A', 's3:GetObject', '*'))).fault.kind, 'sids');
    const cond = (c) => read(doc(st('A', 's3:GetObject', `${A}/*`, 'Allow', { Condition: c }))).fault?.kind;
    assert.equal(cond({ Bool: { 'aws:MultiFactorAuthPresent': 'true' } }), undefined);
    assert.equal(cond({ 'aws:MultiFactorAuthPresent': 'true' }), 'nooperator');
    assert.equal(cond({ Bool: 'true' }), 'nokeyin');
    assert.equal(cond({ Bool: { 'aws:MultiFactorAuthPresnt': 'true' } }), 'ckey');
    assert.equal(cond({ Boole: { 'aws:MultiFactorAuthPresent': 'true' } }), 'operator');
    assert.equal(cond({ Bool: { 'aws:MultiFactorAuthPresent': 'yes' } }), 'bool');
});

test('small capital letters in an action are fine, like at AWS', () => {
    assert.equal(read(doc(st('A', 's3:getobject', `${A}/*`))).fault, null);
    assert.equal(allowed(request('open notes.txt', w, 'j.mankaa'), { policy: read(doc(st('A', 'S3:GETOBJECT', `${A}/*`))) }, w), true);
});

test('colours change nothing, and tidy puts every line where it belongs', () => {
    const code = text(cfg.docs.policy), plain = (html) => html.replace(/<[^>]+>/g, '').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
    for (const t of [code, '{"a": "<b> & c', "{ 'x' : [", 'just words: and "more']) assert.equal(paint(t).map(plain).join('\n'), t);
    assert.equal(tidy(code.replace(/^ +/gm, '')), code);
    assert.equal(tidy(code), code);
    const all = JSON.parse(code);
    assert.equal(tidy(JSON.stringify(all)), tidy(JSON.stringify(all, null, 2)).replace(/\[\s+("[^\]]+")\s+\]/g, (m, x) => `[${x.replace(/\s+/g, ' ')}]`), 'a policy in one line gets a line for each part');
    assert.deepEqual(inside('{ "a": [ "b', 11), { open: ['{', '['], quote: true });
    const empty = append(code);
    assert.equal(empty.code.split('\n')[empty.line - 1], '    ');
    assert.equal(empty.at, empty.code.split('\n').slice(0, empty.line - 1).join('\n').length + 5);
    assert.equal(append(text(cfg.docs.bucket)).code, '{\n  "Version": "2012-10-17",\n  "Statement": [\n    \n  ]\n}');
});

test('AWS answers word for word', () => {
    const docs = { policy: read(text(cfg.docs.policy)), bucket: null }, q = (t) => answer(request(t, w, w.person), docs, w).text;
    assert.equal(q('open reports/2026-12.pdf'), 'User: arn:aws:iam::111122223333:user/j.mankaa is not authorized to perform: s3:GetObject on resource: "arn:aws:s3:::ghef-office/reports/2026-12.pdf" because no identity-based policy allows the s3:GetObject action');
    assert.equal(q('open reports/2026-11.pdf'), null);
    const bucket = read(solve(text(cfg.docs.bucket), step('deny'), 'bucket'), 'bucket');
    assert.match(answer(request('p.ewane: delete children/register.csv', w, w.person), { ...docs, bucket }, w).text, /user\/p\.ewane .* with an explicit deny in a resource-based policy$/);
    assert.match(because(request('p.ewane: delete children/register.csv', w, w.person), { ...docs, bucket }, w), /KeepRegister.*Deny/);
    assert.deepEqual(compare(request('open reports/2026-12.pdf', w, w.person), docs, w).map((r) => [r.sid, r.action, r.resource, r.who, r.condition, r.all]), [['ReadReports', true, false, null, null, false]]);
});

test('from the first step to the last: what a step shows is right, and before it something is missing', () => {
    const texts = { policy: text(cfg.docs.policy) }, done = [];
    const docs = () => ({ policy: read(texts.policy), bucket: texts.bucket ? read(texts.bucket, 'bucket') : null });
    for (const s of cfg.steps) {
        const on = s.doc ?? 'policy', x = () => ({ docs: docs(), before: done }), why = (r) => `${s.key}: ${r.hint?.say}`;
        if (s.kind === 'message') {
            assert.equal(see(s, '').ok, false);
            const r = see(s, text(s.show)); assert.ok(r.ok, why(r));
        } else {
            texts[on] ??= text(cfg.docs[on]);
            if (s.add) texts.policy = append(texts.policy, text(s.add)).code;
            const before = see(s, texts[on], x());
            assert.equal(before.ok, false, s.key); assert.ok(before.hint.say.length > 20 && !/undefined|null/.test(before.hint.say), why(before));
            if (s.kind === 'doors') { const tried = s.goals.map((g) => [].concat(g.try)[0]); const r = see(s, texts[on], { ...x(), tried }); assert.ok(r.ok, why(r)); }
            else if (s.kind === 'line') { const r = see(s, texts[on], { ...x(), line: 8 }); assert.ok(r.ok, why(r)); }
            else {
                if (s.cut) { const j = statement(texts.policy, s.cut); texts.policy = texts.policy.slice(0, j.from).replace(/,\s*$/, '') + texts.policy.slice(j.to); }
                else texts[on] = solve(texts[on], s, on);
                if (s.verdict) { const r = see(s, texts[on], { ...x(), said: 0 }); assert.deepEqual(r.done, [true, true, false], why(r)); }
                const r = see(s, texts[on], { ...x(), said: s.verdict?.right ?? null }); assert.ok(r.ok, why(r));
                assert.equal(r.tip, null);
            }
        }
        done.push(s);
    }
    for (const s of done) assert.ok(look(s, s.kind === 'message' ? text(s.show) : texts[s.doc ?? 'policy'], { w, docs: docs(), steps: cfg.steps, before: [], tried: [], line: 0, said: s.verdict?.right, over: true }).ok, `${s.key} stays done`);
    const all = grid('j.mankaa', false, docs(), w, plan(cfg.steps[0], cfg.steps, w)).flatMap((r) => r.cells);
    assert.deepEqual([all.filter((c) => c.state === 'open').length, all.filter((c) => c.much).length, all.length], [6, 0, 16]);
    assert.equal(all.find((c) => c.text === 'delete children/register.csv').state, 'stop');
});

test('one more question: the start is not right yet, and what is shown is', () => {
    for (const s of cfg.more) {
        const start = text(s.start), on = s.doc ?? 'policy', first = see(s, start);
        assert.equal(read(start, on).fault, null, s.key);
        assert.equal(first.ok, false, s.key); assert.ok(first.hint.say.length > 20, s.key); assert.ok(first.hint.line, `${s.key}: ${first.hint.say}`);
        const r = see(s, solve(start, s, on)); assert.ok(r.ok, `${s.key}: ${r.hint?.say}`);
        if (s.mark) assert.ok(start.includes(s.mark), s.key);
        assert.ok(cfg.ideas[s.idea] && cfg.steps.some((x) => x.idea === s.idea), s.key);
    }
});

const hint = (key, code, x = {}) => { const r = see(step(key), code, x); assert.ok(r.hint, `${key} should not be right`); return `${r.hint.line ?? '-'}: ${r.hint.say}`; };
const shows = (...a) => { const h = hint(...a); if (process.env.SHOW) console.log(`${a[0]}  ${h}`); return h; };
const R = st('ReadReports', 's3:GetObject', `${A}/reports/*`), S = st('SeeNames', 's3:ListBucket', A), P = st('WritePlans', ['s3:GetObject', 's3:PutObject'], `${A}/plans/*`);
test('a slip gets the hint that fits it', () => {
    const at = (path) => doc(st('ReadReports', 's3:GetObject', path));
    assert.match(shows('exact', at(`${A}/reports/2026-11.pdf`)), /^8: .*November/);
    assert.match(shows('exact', at(`${A}/reports/2025-12.pdf`)), /^8: No file is called `reports\/2025-12\.pdf`\. Did you mean `reports\/2026-12\.pdf`/);
    assert.match(shows('exact', at(`${A}/2026-12.pdf`)), /^8: The folder is missing.*reports\/2026-12\.pdf/);
    assert.match(shows('star', at(`${A}/reports/`)), /^8: .*only the name of the folder.*`reports\/\*`/);
    assert.match(shows('star', at(`${A}/reports`)), /^8: .*a slash and a star/);
    assert.match(shows('star', at(`${A}/Reports/*`)), /^8: .*capital letters/);
    assert.match(shows('star', at(`${A}/report/*`)), /^8: There is no folder `report\/` here\. It is called `reports\/`/);
    assert.match(shows('star', at(`arn:aws:s3:::ghef-ofice/reports/*`)), /^8: The bucket is called `ghef-office`/);
    assert.match(shows('star', at(A)), /^8: This is the address of the bucket itself/);
    assert.match(shows('star', at(`${A}//reports/*`)), /^8: Two slashes/);
    assert.match(shows('star', at(`${A}/reports/2026-*`)), /^8: .*right after `reports\/`/);
    assert.match(shows('star', at([`${A}/reports/2026-11.pdf`, `${A}/reports/2026-12.pdf`])), /come back every month/);
    assert.match(shows('star', at(`${A}/*`)), /^8: Ms\. Manka'a could now .*`\/\*` right behind the bucket/);
    assert.match(shows('star', at('*')), /^8: .*everything there is/);
    assert.match(shows('star', at(`${A}/reports*`)), /^8: .*reports-old.*Without a slash before the star/i);
    assert.match(shows('star', doc(st('ReadReports', 's3:*', `${A}/reports/*`))), /^7: .*`s3:\*` fits every action/);
    assert.match(shows('list', doc(R)), /new statement needs/);
    assert.match(shows('list', doc(R, st('SeeNames', 's3:ListBucket', `${A}/*`))), /^14: Only the bucket has a list/);
    assert.match(shows('list', doc(R, st('SeeNames', 's3:GetObject', A))), /^13: .*`s3:ListBucket`/);
    assert.match(shows('list', doc(R, st('SeeNames', 's3:ListBucket', A, 'Deny'))), /^12: .*says `Deny`/);
    assert.match(shows('list', doc(R, st('SeeNames', 's3:*', A))), /^13: .*rules of the bucket/);
    assert.match(shows('save', doc(R, S)), /folder `plans\/`/);
    assert.match(shows('save', doc(R, S, st('WritePlans', 's3:PutObject', `${A}/plans/*`))), /^19: .*opening is missing/i);
    assert.match(shows('save', doc(R, S, st('WritePlans', 's3:GetObject', `${A}/plans/*`))), /^19: .*saving is missing/i);
    assert.match(shows('save', doc(R, S, st('WritePlans', ['s3:GetObject', 's3:PutObject'], `${A}/plans`))), /^2\d: .*only the name of the folder/);
    assert.match(shows('save', doc(R, S, st('WritePlans', ['s3:GetObject', 's3:PutObject', 's3:DeleteObject'], `${A}/plans/*`))), /^22: .*delete .*`WritePlans`.*stands in the list/);
    assert.match(shows('save', doc(R, S, st('WritePlans', 's3:*', `${A}/plans/*`))), /^19: .*`s3:\*`/);
    assert.match(shows('save', doc(R, S, st('WritePlans', ['s3:GetObject', 's3:PutObject'], [`${A}/plans/*`, `${A}/reports/*`]))), /could now save `reports.*every action in the list counts for every address/);
    assert.match(shows('quick', doc(R, S, P, st('JustWorks', '*', '*'))), /Take out the whole statement `JustWorks`/);
    assert.match(shows('quick', doc(R, S)), /keep your own three/i);
    assert.match(shows('quick', doc(R, S, P)), /Choose one/);
    const all = { docs: { policy: read(doc(R, S, P)), bucket: null } }, keep = (action, res, effect = 'Deny', Principal = '*') => doc(st('KeepRegister', action, res, effect, { Principal }));
    assert.match(shows('deny', doc(), all), /You need/);
    assert.match(shows('deny', keep('s3:DeleteObject', `${A}/children/*`, 'Allow'), all), /^6: This says `Allow`, for everybody/);
    assert.match(shows('deny', keep('s3:DeleteObject', `${A}/children/register.csv`), all), /^9: .*one file/);
    assert.match(shows('deny', keep('s3:DeleteObject', `${A}/children`), all), /^9: .*only the name/);
    assert.match(shows('deny', keep('s3:PutObject', `${A}/children/*`), all), /^8: .*`s3:DeleteObject`/);
    assert.match(shows('deny', keep('s3:DeleteObject', `${A}/*`), all), /^9: Now Mr\. Ewane can't delete `plans/);
    assert.match(shows('deny', keep('s3:*', `${A}/children/*`), all), /^8: Now Mr\. Ewane can't open `children/);
    assert.match(shows('deny', keep('s3:DeleteObject', `${A}/children/*`, 'Deny', { AWS: 'arn:aws:iam::111122223333:user/p.ewane' }), all), /^7: This does not stop Ms\. Manka'a/);
    const O = (Condition, action = 's3:GetObject', res = `${A}/children/register.csv`) => doc(R, S, P, st('OpenRegister', action, res, 'Allow', { Condition }));
    assert.match(shows('code', O(undefined)), /^29: .*Write a comma after the line `Resource`/);
    assert.match(shows('code', O({ Bool: { 'aws:MultiFactorAuthPresent': 'false' } })), /has to be `"true"`/);
    assert.match(shows('code', O({ Bool: { 'aws:MultiFactorAuthPresent': 'true' } }, ['s3:GetObject', 's3:PutObject'])), /could now save `children/);
});

test('every right way is right, not only the one that is shown', () => {
    const ok = (key, code, x) => { const r = see(step(key), code, x); assert.ok(r.ok, `${key}: ${r.hint?.say}`); return r; };
    ok('exact', doc(st('ReadReports', 's3:GetObject', [`${A}/reports/2026-11.pdf`, `${A}/reports/2026-12.pdf`])));
    ok('star', doc({ Effect: 'Allow', Action: ['s3:GetObject'], Resource: [`${A}/reports/*`] }));
    ok('star', doc(st('ReadReports', 's3:GetObject', `${A}/reports/*.pdf`)));
    assert.match(ok('star', doc(st('ReadReports', 's3:Get*', `${A}/reports/*`))).tip, /GetObjectAcl/);
    ok('list', doc(R, S), { before: [step('exact'), step('star')] });
    ok('list', doc(R, st('SeeNames', 's3:ListBucket', [A, `${A}/*`])));
    ok('save', doc(R, S, st('OpenPlans', 's3:GetObject', `${A}/plans/*`), st('SavePlans', 's3:PutObject', `${A}/plans/*`)));
    ok('save', doc(st('ReadBoth', 's3:GetObject', [`${A}/reports/*`, `${A}/plans/*`]), S, st('WritePlans', 's3:PutObject', `${A}/plans/*`)));
    ok('deny', doc(st('Keep', ['s3:DeleteObject', 's3:DeleteObjectVersion'], `${A}/children/*`, 'Deny', { Principal: { AWS: '*' } })), { docs: { policy: read(doc(R, S, P)) } });
    ok('code', doc(R, S, P, st('OpenRegister', 's3:GetObject', `${A}/children/register.csv`, 'Allow', { Condition: { Bool: { 'aws:multifactorauthpresent': true } } })));
});

test('who writes ahead does not do it twice, and what was right has to stay right', () => {
    const docs = (p) => ({ w, docs: { policy: read(p), bucket: null }, steps: cfg.steps, tried: [], line: 0, said: null }), n = (k) => cfg.steps.indexOf(step(k));
    assert.equal(next(cfg.steps, n('exact'), docs(doc(R))), n('list'));
    assert.equal(next(cfg.steps, n('exact'), docs(doc(R, S, P))), n('quick'), 'the quick fix waits for everybody');
    assert.equal(next(cfg.steps, n('exact'), docs(doc(st('ReadReports', 's3:GetObject', `${A}/reports/2026-12.pdf`)))), n('star'));
    const gone = see(step('list'), doc(st('ReadReports', 's3:GetObject', `${A}/reports/2026-12.pdf`), S), { before: [step('exact'), step('star')] });
    assert.match(gone.hint.say, /something from before is gone: "Both reports open" \(step 4\)/);
});

test('a policy in words', () => {
    assert.match(tells(st('A', 's3:GetObject', `${A}/reports/*`), w, 'policy', 'l.grace'), /^Mrs\. Lum may open every file in `reports\/`\.$/, 'the name of the person whose policy it is');
    const say = (s, on) => tells(s, w, on), code = doc(R, S, P);
    assert.equal(say(R), "Ms. Manka'a may open every file in `reports/`.");
    assert.equal(say(S), "Ms. Manka'a may see the list of files in `ghef-office`.");
    assert.equal(say(P), "Ms. Manka'a may open and save every file in `plans/`.");
    assert.equal(say(st('X', '*', '*')), "Ms. Manka'a may do everything with everything in the whole account.");
    assert.equal(say(st('X', 's3:DeleteObject', `${A}/children/*`, 'Deny', { Principal: '*' }), 'bucket'), 'Nobody may delete any file in `children/`.');
    assert.equal(say(st('X', 's3:GetObject', `${A}/children/register.csv`, 'Allow', { Condition: { Bool: { 'aws:MultiFactorAuthPresent': 'true' } } })), "Ms. Manka'a may open `children/register.csv`, but only signed in with the code from the phone.");
    assert.match(say(st('X', 's3:ListBucket', `${A}/*`)), /only a bucket has a list/);
    assert.match(part(read(code), 7, w), /`s3:GetObject`: open a file/);
    assert.match(part(read(code), 8, w), /every file in `reports\/`/);
    assert.match(part(read(code), 2, w), /Version/);
    assert.equal(part(read(code), 4, w), '');
});

test('the game: the same engine says who gets in, and it is exactly one', () => {
    const { pool, rounds } = cfg.game;
    assert.ok(pool.filter((p) => !p.after).length >= rounds * 2);
    for (const p of pool) {
        assert.deepEqual(opens(p, w).flatMap((o, i) => (o ? [i] : [])), [p.bad], p.ask);
        assert.ok(cfg.ideas[p.idea], p.idea); assert.ok(p.why.length > 40);
        assert.ok(!p.after || step(p.after));
    }
    assert.ok(new Set(pool.map((p) => p.bad)).size === 4, 'not always at the same place');
});

test('the message: in own words, without words from AWS', () => {
    const s = step('message'), ok = (t) => { const r = see(s, t); assert.ok(r.ok, `${r.hint?.say}\n${t}`); }, no = (t, re) => { const r = see(s, t); assert.equal(r.ok, false); assert.match(r.hint.say, re); };
    ok("Hello Ms. Manka'a, you can now open the report of December, and the new ones each month too. The plans for the clinics can be opened and saved. For the children's register you must sign in with the code on your phone, because it is private. Let me know if anything does not work.");
    ok("Dear Ms. Manka'a, December works again. You may open and save your plans. The register is only for you, and only with your phone code, since the names of children are in it. Call me if something stays closed!");
    no("Hello Ms. Manka'a, the report of December opens now. I changed your policy and the bucket. You can open and save the plans. The register opens only with the code from your phone. Tell me when something does not open.", /"policy"/);
    no("The report of December opens now.", /plans/);
    no("The report of December opens now, and you can work on the plans.", /code from her phone/);
    no("The report of December opens now, and you can work on the plans. The register needs the code of your phone.", /write to you/);
});

test('the data holds together', () => {
    assert.equal(new Set(cfg.steps.map((s) => s.key)).size, cfg.steps.length);
    for (const s of [...cfg.steps, ...cfg.more]) {
        assert.ok(cfg.ideas[s.idea], s.key); assert.ok(s.right && s.show && s.task, s.key);
        for (const who of [s.ask?.[0], s.reply?.[0], ...(s.replies ?? []).map((r) => r[1]), s.to].filter(Boolean)) assert.ok(cfg.people[who], `${s.key} ${who}`);
        for (const g of s.goals) { assert.ok(g.say && (g.hint || g.words), s.key); for (const t of [g.open, g.deny, g.shut === 'rest' ? [] : g.shut, g.try].flat().filter(Boolean)) assert.ok(request(t, w, w.person).action, t); }
        if (s.pro) assert.match(s.pro.url, /^https:\/\//);
    }
    assert.ok(w.persons[w.person] && w.persons[w.admin].admin && step(w.compare));
    assert.ok(cfg.steps.filter((s) => s.verdict).every((s) => s.pro.after));
});
