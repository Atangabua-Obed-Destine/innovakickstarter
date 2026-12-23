import test from 'node:test';
import assert from 'node:assert/strict';
import * as L from '../../resources/js/portal/logic.js';

const way = [
    { key: 'start', state: 'done', note: null, keys: [], asks: 0 }, { key: 'work', state: 'now', note: '0 of 3', keys: ['a', 'b', 'c'], asks: 0 },
    { key: 'answers', state: 'next', note: null, keys: [], asks: 2 }, { key: 'send', state: 'next', note: null, keys: [], asks: 0 },
];
test('the way through a lesson moves on while the fellow ticks and finds answers', () => {
    assert.deepEqual(L.stages(way, ['a']).map((s) => s.state), ['done', 'now', 'next', 'next']);
    const later = L.stages(way, ['a', 'b', 'c'], 1);
    assert.deepEqual(later.map((s) => s.state), ['done', 'done', 'now', 'next']);
    assert.equal(later[2].note, '1 of 2');
    assert.equal(L.stages(way, ['a', 'b', 'c'], 5)[3].state, 'now');
    const back = [{ key: 'review', state: 'back', keys: [], asks: 0 }];
    assert.equal(L.stages(back, []), back);
});
test('the next step is after the last tick, then the ones left out', () => {
    assert.equal(L.nextStep(['a', 'b', 'c'], []), 'a');
    assert.equal(L.nextStep(['a', 'b', 'c'], ['b']), 'c');
    assert.equal(L.nextStep(['a', 'b', 'c'], ['b', 'c']), 'a');
    assert.equal(L.nextStep(['a'], ['a']), null);
});
test('a link is checked for what the lesson asks', () => {
    const says = (u, w) => L.linkSays(u, w);
    assert.equal(says('', 'any'), null);
    assert.equal(says('my work', 'any').ok, false);
    assert.equal(says('C:\\Users\\me\\page.html', 'page').ok, false);
    assert.match(says('http://localhost:3000/', 'page').text, /only on your computer/);
    assert.match(says('http://10.0.0.4/', 'page').text, /only on your computer/);
    assert.equal(says('https://10.academy/course', 'page').ok, true);
    assert.deepEqual(says('https://github.com/ada/shop/commit/9f8e7d6c5b4a', 'commit'), { ok: true, text: 'Commit 9f8e7d6 in shop' });
    assert.equal(says('https://github.com/ada/shop/pull/4', 'commit').ok, true);
    assert.match(says('https://github.com/ada/shop', 'commit').text, /whole repository/);
    assert.match(says('https://github.com/ada/shop/commits/main', 'commit').text, /list of commits/);
    assert.match(says('https://github.com/ada', 'repo').text, /profile/);
    assert.equal(says('https://github.com/ada/shop', 'repo').text, 'ada/shop');
    assert.match(says('https://github.com/ada/shop', 'page').text, /opens the code/);
    assert.match(says('https://www.linkedin.com/in/ada', 'post').text, /your profile/);
    assert.equal(says('https://www.linkedin.com/posts/ada_x', 'post').ok, true);
    assert.match(says('https://colab.research.google.com/drive/1', 'notebook').text, /Anyone with the link/);
    assert.equal(says('https://shop.vercel.app/', 'page').text, 'shop.vercel.app');
});
test('words are counted as a person counts them, and the four parts need words of their own', () => {
    assert.equal(L.words("I cleaned 1,250 rows - it's done."), 6);
    assert.equal(L.words(null), 0);
    assert.deepEqual(L.partsIn('What I did: cleaned the table with Python. What I found\nWhat it means: the shop can order less.'), ['done', 'open', 'done', 'none']);
    assert.equal(L.partsIn('What I would do next: check the prices of last year too')[3], 'done');
});
test('days until a date', () => {
    const today = new Date(2026, 11, 30, 23, 50);
    assert.deepEqual(['2026-12-30', '2026-12-31', '2027-01-02', '2026-12-01'].map((d) => L.waits(d, today)), ['today', 'tomorrow', 'in 3 days', 'today']);
});
test('the pathway with most answers fits best; equal ones are all named', () => {
    const quiz = [{ question: '1', options: [{ text: 'A', pathways: ['web'] }, { text: 'B', pathways: ['game', 'web'] }] }, { question: '2', options: [{ text: 'C', pathway: 'game' }, { text: 'D', pathway: 'web' }] }];
    assert.deepEqual(L.fitOf(quiz, [1, 1], ['web', 'game']), { scores: { web: 2, game: 1 }, best: ['web'], why: ['B', 'D'] });
    assert.deepEqual(L.fitOf(quiz, [1, 0], ['web', 'game']).best, ['game']);
    assert.deepEqual(L.fitOf(quiz, [0, 0], ['web', 'game']).best, ['web', 'game']);
    assert.deepEqual(L.fitOf(quiz, [null, undefined], ['web', 'game']).best, []);
});
test('what a run gave back', () => {
    assert.equal(L.gave({ columns: ['a', 'b'], total: 1 }), 'Your query gave 1 row with 2 columns.');
    assert.equal(L.gave({ columns: ['a'], total: 0 }), 'Your query gave no rows.');
    assert.equal(L.gave({ value: ' 42\n' }), 'Your answer is 42.');
    assert.equal(L.gave(null), '');
});
test('words of the job are heard as whole words', () => {
    assert.deepEqual(L.heard('I committed twice while debugging the APIs.', ['commit', 'bug', 'debug', 'API']), ['commit', 'debug', 'API']);
    assert.deepEqual(L.heard('We use C++ here', ['C++']), ['C++']);
});
test('clocks and long waits', () => {
    assert.deepEqual([L.clock(247), L.clock(3847), L.clock(-3)], ['4:07', '1:04:07', '0:00']);
    assert.deepEqual(L.parted(90061).map((x) => `${x.n} ${x.unit}`), ['1 day', '1 hour', '1 minute']);
    assert.deepEqual(L.parted(65).map((x) => `${x.n} ${x.unit}`), ['0 hours', '1 minute', '5 seconds']);
    assert.deepEqual([L.stepAt(0, 60, 3), L.stepAt(59, 60, 3), L.stepAt(80, 60, 3), L.stepAt(5, 60, 0)], [0, 2, 2, -1]);
});
test('an output beside the sample: the first line that differs and why', () => {
    const sample = 'Case #1: 1200\nCase #2: yes';
    assert.equal(L.sampleSays('', sample), null);
    assert.equal(L.sampleSays('case #1:   1200\r\nCase #2: yes\n', sample).ok, true);
    assert.match(L.sampleSays('Case #1: 1 200\nCase #2: yes', sample).text, /without spaces or commas/);
    assert.match(L.sampleSays('Case #1: 1200\nCase #2: YES', sample).text, /capitals count/);
    assert.match(L.sampleSays('Case #1: 1200', sample).text, /Line 2 is missing/);
    assert.match(L.sampleSays('1200\nCase #2: yes', sample).text, /must start with "Case #1:"/);
    assert.match(L.sampleSays(`${sample}\ndebug`, sample).text, /too much/);
    assert.equal(L.sampleSays('0.3333', '0.33334', 0.001).ok, true);
});
test('an output that cannot be right is caught before it costs minutes', () => {
    const sample = 'Case #1: 3\nCase #2: 5', input = '3\na\nb\nc';
    assert.match(L.outputSays('', sample), /nothing in it/);
    assert.match(L.outputSays(input, sample, input), /input you downloaded/);
    assert.match(L.outputSays(sample, sample, input), /answer to the sample/);
    assert.match(L.outputSays('Case #1: 1\nCase #3: 1', sample, input), /Line 2 should start/);
    assert.match(L.outputSays('Case #1: 1\nCase #2: 1', sample, input), /3 cases, this output has 2/);
    assert.equal(L.outputSays('Case #1: 1\nCase #2: 1\nCase #3: 9', sample, input), '');
});
test('months of a goal', () => {
    assert.equal(L.monthName('2027-05'), 'May 2027');
    assert.deepEqual(L.finishMonth(20, 2, new Date(2026, 11, 23)), { key: '2027-03', label: 'March 2027' });
    assert.deepEqual([L.monthsApart('2026-11', '2027-02'), L.monthsApart('2027-02', '2026-11')], [3, -3]);
});
test('what a link to a talk shows', () => {
    assert.deepEqual(['https://docs.google.com/presentation/d/1', 'https://youtu.be/x', 'https://github.com/a/b', 'https://example.com', 'slides'].map(L.proofKind), ['slides', 'recording', 'repository', 'other', null]);
});
test('a name alone becomes the address of the own page', () => {
    assert.equal(L.pageOf('', 'github'), null);
    assert.equal(L.pageOf('@ada', 'github').fix, 'github.com/ada');
    assert.equal(L.pageOf('github.com/ada/shop', 'github').fix, 'github.com/ada');
    assert.equal(L.pageOf('github.com/ada', 'github').ok, true);
    assert.equal(L.pageOf('https://cm.linkedin.com/in/ada', 'linkedin').ok, true);
    assert.match(L.pageOf('https://www.linkedin.com/feed', 'linkedin').text, /not your own page/);
    assert.match(L.pageOf('gitlab.com/ada', 'github').text, /not GitHub/);
});
test('adverts near home come first', () => assert.deepEqual(L.nearest([{ near: 'Remote' }, { near: 'Cameroon' }, { near: 'Remote' }]), [{ name: 'Cameroon', n: 1 }, { name: 'Remote', n: 2 }]));
test('an amount that cannot be paid online says why', () => {
    assert.match(L.payProblem(50, 1000, 100), /smallest online payment is 100 FCFA/);
    assert.match(L.payProblem(1500, 1000, 100), /more than you owe/);
    assert.match(L.payProblem(950, 1000, 100), /leave only 50 FCFA/);
    assert.deepEqual([L.payProblem(1000, 1000, 100), L.payProblem(500, 1000, 100)], ['', '']);
});
test('questions show code as code and stay safe', () => {
    assert.equal(L.coded('Which prints `<b>`? **Two**'), 'Which prints <code>&lt;b&gt;</code>? <b>Two</b>');
    assert.equal(L.coded(undefined), '');
});

test('a question is answered when something is written, and a rating has its number too', () => {
    assert.equal(L.answered('answer', { text: "I don't know yet." }), true);
    assert.equal(L.answered('answer', { text: '  \n' }), false);
    assert.equal(L.answered('answer', undefined), false);
    assert.equal(L.answered('rating', { text: 'I use it at work', rate: null }), false);
    assert.equal(L.answered('rating', { text: '', rate: 4 }), false);
    assert.equal(L.answered('rating', { text: 'I use it at work', rate: 4 }), true);
});

test('text that never arrived comes back, but does not write over something newer', () => {
    const server = { text: 'It fell by 25%', rate: null };
    assert.equal(L.whichText(server, { text: 'It fell by 25%', rate: null, from: '{}' }), false); // it did arrive
    assert.equal(L.whichText(server, { text: 'No', rate: null, from: JSON.stringify(server) }), true); // changed here, from what the server has
    assert.equal(L.whichText(server, { text: 'It fell', rate: null, from: '{"text":"","rate":null}' }), false); // longer on the other device
    assert.equal(L.whichText(server, { text: 'It fell by 25%, from 40 to 30', rate: null, from: '{"text":"","rate":null}' }), true);
    assert.equal(L.whichText(server, null), false);
});
