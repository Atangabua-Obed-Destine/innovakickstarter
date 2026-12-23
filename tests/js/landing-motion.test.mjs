import test from 'node:test';
import assert from 'node:assert/strict';
import { countAt, decodeAt, neighbours, share, bar, clock } from '../../resources/js/landing/motion.js';

test('a count starts at zero, never overshoots and ends exactly on the real number', () => {
    assert.equal(countAt(756, 0), 0);
    let last = 0;
    for (let t = 0; t <= 1500; t += 50) { const n = countAt(756, t); assert.ok(n >= last && n <= 756); last = n; }
    assert.equal(countAt(756, 1400), 756);
    assert.equal(countAt(13, 99999), 13);
});

test('decoding keeps the length and the spaces, and ends on the real text', () => {
    const text = 'The Message Sorter';
    const half = decodeAt(text, 0.5, () => 0);
    assert.equal(half.length, text.length);
    assert.ok(half.startsWith('The Messa'));
    assert.equal(half[11], ' ');
    assert.equal(decodeAt(text, 1), text);
    assert.equal(decodeAt(text, 7), text);
});

test('neighbours stay inside the board', () => {
    assert.deepEqual(neighbours(0, 6, 24), [1, 6]);
    assert.deepEqual(neighbours(5, 6, 24), [4, 11]);
    assert.deepEqual(neighbours(8, 6, 24), [2, 7, 9, 14]);
    assert.deepEqual(neighbours(23, 6, 24), [17, 22]);
    assert.deepEqual(neighbours(10, 2, 11), [8]);
});

test('timing helpers stay in range', () => {
    assert.equal(share(100, 200, 50), 0);
    assert.equal(share(225, 200, 50), 0.5);
    assert.equal(share(999, 200, 50), 1);
    for (let i = 0; i < 40; i++) { const h = bar(i, 40, i * 37); assert.ok(h >= 0.08 && h <= 1); }
    assert.equal(clock(74), '1:14');
    assert.equal(clock(5), '0:05');
});
