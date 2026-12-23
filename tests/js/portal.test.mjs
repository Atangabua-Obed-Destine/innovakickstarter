import test from 'node:test';
import assert from 'node:assert/strict';
import { search, marked, newlyDone, fit, isQuestion } from '../../resources/js/portal/logic.js';

const items = [
    { t: 'Curriculum', n: 'Your chapters and lessons', g: 'Pages' }, { t: 'Key words', n: 'The words of your job', g: 'Pages' }, { t: 'Light look', n: 'Dark text on a light page', g: 'Actions' },
    { t: 'Clean messy phone numbers', n: 'Chapter 3', g: 'Lessons' }, { t: 'Présenter un résultat', n: 'Chapter 4', g: 'Lessons' },
];
test('without words the pages and actions show, not hundreds of lessons', () => assert.deepEqual(search(items, '  ').map((x) => x.t), ['Curriculum', 'Key words', 'Light look']));
test('every word must match, in the title or the line under it', () => {
    assert.deepEqual(search(items, 'phone chapter').map((x) => x.t), ['Clean messy phone numbers']);
    assert.deepEqual(search(items, 'phone chapter 9'), []);
});
test('accents don\'t matter', () => assert.equal(search(items, 'presenter resultat')[0].t, 'Présenter un résultat'));
test('groups stay together and the best title comes first', () => {
    const list = [{ t: 'My words', n: '', g: 'Pages' }, { t: 'Words today', n: '', g: 'Pages' }, { t: 'words lesson', n: '', g: 'Lessons' }];
    assert.deepEqual(search(list, 'words').map((x) => x.t), ['Words today', 'My words', 'words lesson']);
});
test('typed words are marked and titles stay safe', () => {
    assert.equal(marked('Use <b> & "SQL"', 'sql'), 'Use &lt;b&gt; &amp; &quot;<mark>SQL</mark>&quot;');
    assert.equal(marked('a+b', '+'), 'a<mark>+</mark>b');
});
test('only what was finished since the last look is celebrated', () => {
    assert.deepEqual(newlyDone(null, ['learn']), []);
    assert.deepEqual(newlyDone('[]', ['learn', 'review']), ['learn', 'review']);
    assert.deepEqual(newlyDone('["learn"]', ['learn', 'review']), ['review']);
    assert.deepEqual(newlyDone('broken', ['learn']), []);
});

test('time chooser: whole tasks that fit, and the lesson takes what is left over', () => {
    const tasks = [{ key: 'learn', minutes: 20 }, { key: 'review', minutes: 2 }, { key: 'practice', minutes: 10 }, { key: 'talk', minutes: 3 }];
    assert.deepEqual(fit(tasks, 5), { keys: ['review', 'talk'], minutes: 5, part: 0 });
    assert.deepEqual(fit(tasks, 15), { keys: ['learn', 'review', 'talk'], minutes: 15, part: 10 });
    assert.equal(fit(tasks, 30).keys.includes('learn'), true);
    assert.deepEqual(fit([{ key: 'learn', minutes: 20 }], 5), { keys: [], minutes: 0, part: 0 });
});

test('questions go to the mentor, words are searched', () => {
    for (const q of ['What should I fix first', 'why?', "I don't understand joins", 'explain VPC peering please']) assert.equal(isQuestion(q), true, q);
    for (const s of ['sql', 'my growth', 'what', 'joins and keys', '']) assert.equal(isQuestion(s), false, s);
});
