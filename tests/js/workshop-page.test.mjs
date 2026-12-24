import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';

// The page of a workshop is made of two halves: what all have in common, and what a language does with the code.
Object.assign(globalThis, { window: globalThis, matchMedia: () => ({ matches: false }), innerWidth: 1280, innerHeight: 800 });
const { workshop, newest } = await import('../../resources/js/portal/workshop.js');
const { onHtml } = await import('../../resources/js/portal/workshop/on-html.js'), { onSql } = await import('../../resources/js/portal/workshop/on-sql.js'), { onPython } = await import('../../resources/js/portal/workshop/on-python.js');
const DRIVER = { html: onHtml, sql: onSql, python: onPython }; // as in resources/js/workshop/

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
