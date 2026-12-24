import test from 'node:test';
import assert from 'node:assert/strict';
import { rowsOf, fresh, remember, loudest, badge, line, share, spot, land, wait, chat } from '../../resources/js/bubble/logic.js';

const row = (key, group = 'now', more = {}) => ({ key, group, ...more });

test('rows know their group', () => {
    assert.deepEqual(rowsOf({ groups: [{ key: 'now', rows: [{ key: 'a' }] }, { key: 'good', rows: [{ key: 'b' }] }] }).map((r) => [r.key, r.group]), [['a', 'now'], ['b', 'good']]);
    assert.deepEqual(rowsOf(null), []);
});

test('the first visit has nothing new; after that only what was not shown', () => {
    assert.deepEqual(fresh(null, [row('msg:1')]), []);
    assert.deepEqual(fresh(['msg:1'], [row('msg:1'), row('msg:2')]).map((r) => r.key), ['msg:2']);
});

test("today's list and finished things never count as new", () => {
    assert.deepEqual(fresh([], [row('today:review', 'today'), row('fix:1', 'now', { done: true })]), []);
});

test('a pile is new when it grows, never when it shrinks', () => {
    assert.equal(fresh(['pile:work:3'], [row('pile:work:2')]).length, 0);
    assert.equal(fresh(['pile:work:3'], [row('pile:work:3')]).length, 0);
    assert.equal(fresh(['pile:work:3'], [row('pile:work:4')]).length, 1);
    assert.equal(fresh(['pile:work:3'], [row('pile:plans:1')]).length, 1);
});

test('a pile that went down and up again is new again', () => {
    let seen = remember(null, [row('pile:work:3')]);
    seen = remember(seen, [row('pile:work:1')]);
    assert.deepEqual(seen, ['pile:work:1']);
    assert.equal(fresh(seen, [row('pile:work:2')]).length, 1);
});

test('what was shown stays remembered, and the list has an end', () => {
    assert.deepEqual(remember(['msg:1'], [row('msg:2')]), ['msg:2', 'msg:1']);
    assert.equal(remember(Array.from({ length: 300 }, (_, i) => `msg:${i}`), [row('msg:new')]).length, 200);
    assert.equal(remember(Array.from({ length: 300 }, (_, i) => `msg:${i}`), [row('msg:new')])[0], 'msg:new');
});

test('what needs somebody goes before good news', () => {
    assert.equal(loudest([row('note:1', 'good'), row('msg:1', 'now')]).key, 'msg:1');
    assert.equal(loudest([row('cheer:1', 'new'), row('note:1', 'good')]).key, 'note:1');
    assert.equal(loudest([]), null);
});

test('the number on the button', () => {
    assert.deepEqual(badge({ needs: 2, left: 5 }), { text: '2', hot: true });
    assert.deepEqual(badge({ needs: 12, left: 0 }), { text: '9+', hot: true });
    assert.deepEqual(badge({ needs: 0, left: 5 }), { text: '5', hot: false });
    assert.equal(badge({ needs: 0, left: 0 }), null);
});

test('the sentence at the top says what this visit is for', () => {
    const today = (...rows) => ({ key: 'today', rows: rows.map(([done, minutes], i) => ({ key: `today:${i}`, done, minutes })) });
    assert.equal(line({ needs: 2, left: 2, total: 3, groups: [today([true, 20], [false, 2], [false, 10])] }, 'fellow'), '2 things need you. After that: 2 tasks for today, about 12 minutes.');
    assert.equal(line({ needs: 1, left: 0, total: 3, groups: [] }, 'fellow'), 'One thing needs you.');
    assert.equal(line({ needs: 0, left: 1, total: 3, groups: [today([false, 5])] }, 'fellow'), 'One task for today, about 5 minutes.');
    assert.equal(line({ needs: 0, left: 0, total: 3, groups: [] }, 'fellow'), 'You did everything for today. Well done!');
    assert.equal(line({ needs: 0, left: 0, total: 0, groups: [] }, 'fellow'), 'Nothing needs you right now.');
    assert.deepEqual([0, 1, 4].map((needs) => line({ needs }, 'admin')), ['Nothing waits for you.', 'One thing waits for you.', '4 things wait for you.']);
});

test('the ring: how much of today is done', () => {
    assert.equal(share({ done: 1, total: 4 }), .25);
    assert.equal(share({ done: 0, total: 0 }), null);
});

test('the button is always whole on the screen', () => {
    const s = { w: 360, h: 640, size: 58, edge: 10, top: 64, low: 92 };
    assert.deepEqual(spot({ side: 'r', y: null }, s), { left: 292, top: 490 });
    assert.deepEqual(spot({ side: 'l', y: 0 }, s), { left: 10, top: 64 });
    assert.deepEqual(spot({ side: 'l', y: 1 }, s), { left: 10, top: 490 });
    assert.ok(spot({ side: 'r', y: null }, { ...s, h: 100 }).top >= 64);
});

test('let go: it goes to the nearer side and keeps its height on every screen', () => {
    const s = { w: 360, h: 640, size: 58 };
    assert.deepEqual(land(40, 320, s), { side: 'l', y: .5 });
    assert.equal(land(200, 320, s).side, 'r');
    assert.equal(land(200, -50, s).y, 0);
});

test('it asks less often when the server does not answer', () => {
    assert.equal(wait(45, 0), 45);
    assert.equal(wait(45, 1), 90);
    assert.equal(wait(45, 20), 300);
});

test('a WhatsApp chat keeps line breaks and signs', () => {
    assert.equal(chat('https://wa.me/237600000000', ' Hello & welcome\nAda '), 'https://wa.me/237600000000?text=Hello%20%26%20welcome%0AAda');
});
