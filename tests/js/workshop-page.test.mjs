import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';

// The page of a workshop is made of two halves: what all have in common, and what a language does with the code.
Object.assign(globalThis, { window: globalThis, matchMedia: () => ({ matches: false }), innerWidth: 1280, innerHeight: 800 });
const { workshop, newest } = await import('../../resources/js/portal/workshop.js');
const { onHtml } = await import('../../resources/js/portal/workshop/on-html.js'), { onSql } = await import('../../resources/js/portal/workshop/on-sql.js'), { onPython } = await import('../../resources/js/portal/workshop/on-python.js'), { onPolicy } = await import('../../resources/js/portal/workshop/on-policy.js');
const DRIVER = { html: onHtml, sql: onSql, python: onPython, policy: onPolicy }; // as in resources/js/workshop/

const dir = new URL('../../database/data/workshops/', import.meta.url);
const HOOKS = ['ready', 'start', 'clear', 'fresh', 'pack', 'lines', 'neatly', 'marked', 'see', 'live', 'onto', 'place', 'wrote', 'enter', 'point', 'away', 'context'];
for (const file of readdirSync(dir).filter((f) => f.endsWith('.json'))) {
    test(`${file}: the page has everything the steps need`, () => {
        const w = JSON.parse(readFileSync(new URL(file, dir), 'utf8')), text = (x) => (Array.isArray(x) ? x.join('\n') : x);
        const cfg = { ...w, start: text(w.start), steps: w.steps.map((s) => ({ ...s, show: text(s.show) })), name: 'Ada', run: null, keep: 'x' };
        const page = workshop({ keep: { get: () => null, set() {} }, token: '', cheer() {}, on: DRIVER[w.language] })(cfg);
        for (const h of HOOKS) assert.equal(typeof page[h], 'function', h);
        assert.equal(typeof Object.getOwnPropertyDescriptor(page, 's').get, 'function', 'a getter stays a getter');
        assert.equal(page.s.key, w.steps[0].key);
        assert.equal(page.parts.flatMap((p) => p.steps).length, w.steps.length);
        assert.equal(page.last, false);
    });
}

test('the device goes on where the fellow is further', () => {
    const at = (round, n, t) => ({ round, done: Array(n).fill('x'), t });
    assert.equal(newest(at(1, 3, 0), at(1, 2, 9e9)).done.length, 3);
    assert.equal(newest(at(1, 2, 0), at(1, 3, 0)).done.length, 3);
    assert.equal(newest(at(2, 0, 0), at(1, 9, 9e9)).round, 2);
    assert.equal(newest(null, null), null);
});

test('looking back while a statement is half written: the old step is whole, and the half one waits', (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] }); globalThis.addEventListener ??= () => {}; globalThis.document ??= { addEventListener() {} };
    const w = JSON.parse(readFileSync(new URL('ghef-closed-file.json', dir), 'utf8')), text = (x) => (Array.isArray(x) ? x.join('\n') : x), steps = w.steps.map((s) => ({ ...s, show: text(s.show) })), at = (k) => steps.findIndex((s) => s.key === k);
    const page = workshop({ keep: { get: () => null, set() {} }, token: '', cheer() {}, on: onPolicy })({ ...w, steps, docs: { policy: text(w.docs.policy), bucket: text(w.docs.bucket) }, name: 'Ada', run: null, keep: 'x' });
    Object.assign(page, { $nextTick() {}, store() {}, save() {} });
    page.ready({}, null);
    const write = (k, code) => { page.code = code; page.cur = code.split('\n').length; page.draw(); }, both = JSON.stringify({ Version: '2012-10-17', Statement: ['reports/*', ''].map((on, n) => ({ Sid: n ? 'SeeNames' : 'ReadReports', Effect: 'Allow', Action: n ? 's3:ListBucket' : 's3:GetObject', Resource: `arn:aws:s3:::ghef-office${on && '/'}${on}` })) }, null, 2);
    page.done = ['knock', 'line']; page.open(at('exact')); write('exact', both); assert.equal(page.ok, true);
    page.go(); assert.equal(page.s.key, 'save'); assert.match(page.told, /"Every report, also the next one" and "See what is there"/);
    const half = page.code.replace(/^ {4}$/m, '    { "Sid": "WritePlans", "Eff'); assert.notEqual(half, page.code); write('save', half); assert.equal(page.ok, false);
    page.open(at('star')); assert.equal(page.ok, true, 'the old step is right'); assert.ok(!page.code.includes('WritePlans'));
    write('star', page.code.slice(0, -5)); assert.equal(page.ok, false); page.open(at('exact')); assert.equal(page.ok, true, 'what is broken in an old step is not kept');
    page.go(); assert.equal(page.s.key, 'save'); assert.equal(page.code, half); assert.equal(page.changed, true, 'and "Start this step again" is there');
    page.open(at('star')); write('star', page.code.replace('reports/*', '*')); page.open(at('save')); assert.match(page.told, /changed the policy in an old step/); assert.ok(page.code.includes('ghef-office/*'));
});
