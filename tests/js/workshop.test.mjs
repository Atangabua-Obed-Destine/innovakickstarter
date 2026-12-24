import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { read, find, paint, tidy, place, straight } from '../../resources/js/portal/workshop/html.js';
import { look, met, next, rounds, hardIdeas } from '../../resources/js/portal/workshop/checks.js';

const dir = new URL('../../database/data/workshops/', import.meta.url);
const workshops = readdirSync(dir).filter((f) => f.endsWith('.json')).map((f) => [f, JSON.parse(readFileSync(new URL(f, dir), 'utf8'))]).filter(([, w]) => w.language === 'html');
const kinds = (code) => read(code).faults.map((f) => f.kind);
const first = (code) => { const f = read(code).faults[0]; return f ? `${f.kind} ${f.line}` : null; };

/** Do a step the way it is shown. */
function solve(step, code) {
    if (step.swap) return tidy(step.swap.reduce((c, [from, to]) => { assert.ok(c.includes(from), `${step.key}: "${from}" is not in the code`); return c.replace(from, to); }, code));
    const at = place(code, step.put);
    assert.ok(at, `${step.key}: no place found`);
    return tidy(at.code.slice(0, at.caret) + step.show.join('\n') + at.code.slice(at.caret));
}

for (const [file, w] of workshops) {
    test(`${file}: every step is open before it is done, done after it, and spoils nothing`, () => {
        let code = w.start.join('\n');
        assert.deepEqual(kinds(code), []);
        w.steps.forEach((step, n) => {
            assert.equal(met(step, read(code)), false, `${step.key} is done before it began`);
            const before = look(step, code, w.steps.slice(0, n));
            assert.ok(before.hint?.say, `${step.key} has a hint`);
            code = solve(step, code);
            const after = look(step, code, w.steps.slice(0, n));
            assert.equal(after.hint, null, `${step.key}: ${after.hint?.say}\n${code}`);
            assert.equal(tidy(code), code);
        });
        assert.equal(next(w.steps, -1, code), w.steps.findIndex((s) => s.alone), 'who has written everything goes to the step that is done alone');
    });

    test(`${file}: the empty line stands where the next thing goes`, () => {
        let code = w.start.join('\n');
        for (const step of w.steps) {
            if (step.put) {
                const at = place(code, step.put), row = at.code.slice(at.code.lastIndexOf('\n', at.caret - 1) + 1).split('\n')[0];
                assert.equal(row.trim(), '', `${step.key}: ${row}`);
                assert.deepEqual(place(at.code, step.put), at, `${step.key}: a second visit adds no second line`);
                assert.deepEqual(kinds(at.code), []);
            }
            code = solve(step, code);
        }
    });

    test(`${file}: ideas, examples and hints are complete`, () => {
        const ideas = new Set(Object.keys(w.ideas));
        assert.equal(new Set(w.steps.map((s) => s.key)).size, w.steps.length);
        for (const s of w.steps) {
            assert.ok(ideas.has(s.idea), s.key);
            assert.ok(s.alone || s.example, `${s.key} shows an example`);
            if (s.example) assert.deepEqual(kinds(s.example.join('\n')).filter((k) => !['home'].includes(k)), [], s.key);
            // the example is not the answer
            if (s.example) assert.notEqual(s.example.join('\n'), s.show.join('\n'), s.key);
            s.goals.forEach((g) => assert.ok(g.say && g.hint, `${s.key}: ${g.say}`));
        }
        for (const r of w.game.pool) { assert.ok(ideas.has(r.idea) && r.lines[r.bad] && r.why, r.why); assert.ok(r.lines.length >= 3); (r.also ?? []).forEach((i) => assert.ok(r.lines[i] && i !== r.bad, r.why)); }
        assert.ok(w.game.pool.length >= w.game.rounds);
        for (const k of Object.keys(w.cards)) assert.ok(ideas.has(k), k);
    });
}

test('the mistakes of a beginner are named, with their line', () => {
    assert.equal(first('<h1>Hello</h1>\n<p>Our shop'), 'unclosed 2');
    assert.equal(first('<h1>Hello<h1>\n<p>Our shop</p>'), 'slash 1');
    assert.equal(first('<ul>\n  <li>Rice<li>\n  <li>Oil</li>\n</ul>'), 'slash 2');
    assert.equal(first('<ul>\n  <li>Rice\n  <li>Oil</li>\n</ul>'), 'unclosed 2');
    assert.equal(first('<h2>Hours</h3>'), 'mismatch 1');
    assert.equal(first('<p>Text</p>\n</div>'), 'stray 2');
    assert.equal(first('<p><b>Text</p></b>'), 'crossed 1');
    assert.equal(first('<p Our shop</p>'), 'noend 1');
    assert.equal(first('<p>Our shop</p\n<h2>Hours</h2>'), 'noend 1');
    assert.equal(first('<img src="shop.svg alt="The shop">'), 'quote 1');
    assert.equal(first('<a href="#hours>Hours</a>\n<p id="x">Text</p>'), 'quote 1');
    assert.equal(first('<img src=“shop.svg” alt="The shop">'), 'curly 1');
    assert.equal(first('<img src "shop.svg">'), 'equals 1');
    assert.equal(first('<input type="tel"id="phone">'), 'gap 1');
    assert.equal(first('< h1>Hello</h1>'), 'space 1');
    assert.equal(first('<h1>Hello< /h1>'), 'space 1');
    assert.equal(first('<h1>Hello<\\h1>'), 'backslash 1');
    assert.equal(first('<img src="a.svg" alt="A shop"></img>'), 'void 1');
    assert.equal(first('<p>One</p>\n<ul>\n  Rice\n</ul>'), 'loose 3');
    assert.equal(first('<li>Rice</li>'), 'home 1');
    assert.equal(first('<p>Text\n<ul><li>Rice</li></ul></p>'), 'inside 2');
    assert.equal(first('<main>\n<h1>Hi</h1>'), 'unclosed 1');
    assert.equal(first('<h1>Hi</h1>\n<!-- note'), 'comment 2');
    for (const [wrote, meant] of [['hedaer', 'header'], ['mian', 'main'], ['lable', 'label'], ['captoin', 'caption'], ['tabel', 'table'], ['buton', 'button'], ['foter', 'footer']]) {
        const f = read(`<${wrote}>x</${wrote}>`).faults[0];
        assert.deepEqual([f.kind, f.like], ['unknown', meant]);
    }
});

test('correct code has no mistakes, however it is written', () => {
    for (const code of ['<h1>Hi</h1>', '<H1 class=big>Hi</H1>', "<img src='a.svg' alt='The shop'/>", '<br>', '<p>3 < 5 is said with &lt;</p>'.replace('3 < 5', '3 and 5'), '<a href="?a=1&b=2">x</a>',
        '<input type="text" required>', '<ul><li>a<ul><li>b</li></ul></li></ul>', '<p>One <b>two <i>three</i></b></p>', '<table><tbody><tr><td>1</td></tr></tbody></table>', '<my-thing>x</my-thing>', '<style>a > b { color: red }</style>', '<h1\n  id="a">Hi</h1>', '<!-- <p> --><p>x</p>'])
        assert.deepEqual(kinds(code), [], code);
});

test('small selectors find what they name', () => {
    const doc = read('<main><ul><li id="a">1</li></ul><ol><li>2</li></ol></main><a href="#a">x</a>');
    const n = (s) => find(doc, s).length;
    assert.deepEqual([n('li'), n('ul > li'), n('main li'), n('main > li'), n('#a'), n('a[href]'), n('a[href^=#]'), n('a[href=#b]'), n('main > ol > li')], [2, 1, 2, 0, 1, 1, 1, 0, 1]);
});

test('the coloured code has the same letters as the code', () => {
    const back = (html) => html.replace(/<\/?i[^>]*>/g, '').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
    for (const code of ['<h1>Hello</h1>\n  <p class="a b">x & y</p>', '<img src="shop.svg alt="The shop">\n<p', '<!-- a\nb --><p>x</p>', '<a href="#x"', '', '\n\n', '< h1>x<\\h1>', "it's <b>5 > 3</b>", '<!DOCTYPE html>\n<html lang="en">'])
        assert.equal(paint(code).map(back).join('\n'), code);
});

test('a hint says what is missing now, not everything at once', () => {
    const w = workshops.find(([f]) => f === 'limbe-page.json')[1], step = (k) => w.steps.find((s) => s.key === k);
    const page = (body) => `<!DOCTYPE html>\n<html lang="en">\n<head><title>Nkwen Traders Limbe</title></head>\n<body>\n${body}\n</body>\n</html>`;
    const say = (k, body) => { const h = look(step(k), page(body)).hint; return h && `${h.line ?? '-'} ${h.say}`; };
    assert.match(say('picture', '<h1>x</h1>\n<p>a</p>\n<img alt="The new shop">'), /^7 .*src="shop\.svg"/);
    assert.match(say('picture', '<h1>x</h1>\n<p>a</p>\n<img src="shop.svg">'), /^7 .*alt/);
    assert.match(say('picture', '<h1>x</h1>\n<p>a</p>\n<img src="shop.svg" alt="shop">'), /two words/);
    assert.match(say('list', '<h2>Buy</h2>\n<ul>\n<li>Rice</li>\n</ul>'), /three points/);
    assert.match(say('list', '<h2>Buy</h2>\n<ul>\n<li>Rice</li>\n<li></li>\n<li>Oil</li></ul>'), /^8 .*empty/);
    assert.match(say('link', '<p>a b</p>\n<a href="hours">See hours</a>\n<ul></ul><h2 id="hours">Hours</h2>'), /# and the name/);
    assert.match(say('link', '<p>a b</p>\n<a href="#hours">See hours</a>\n<ul></ul><h2>Hours</h2>'), /No element has this name/);
    assert.match(say('label', '<form>\n<label for="tel">Your number</label>\n<input type="tel" id="phone" name="phone"></form>'), /same word/);
    assert.match(say('main', '<main>\n<h1>x</h1></main><table></table><form></form>'), /table is still outside/);
    assert.match(say('header', '<header><nav><a href="#hours">Hours</a></nav></header><main><a href="#hours">Hours</a><h2 id="hours">x</h2></main>'), /twice/);
    assert.equal(say('footer', '<main></main><footer>Nkwen Traders Ltd., Bamenda</footer>'), null);
});

test('what was right before has to stay right, wherever it stands', () => {
    const w = workshops.find(([f]) => f === 'limbe-page.json')[1];
    let code = w.start.join('\n');
    w.steps.slice(0, 6).forEach((s) => { code = solve(s, code); });
    const broken = code.replace(/\s*<p>.*<\/p>/, '');
    assert.match(look(w.steps[5], broken, w.steps.slice(0, 5)).hint.say, /something from before is gone.*A paragraph/);
});

test('games ask first about what was hard', () => {
    const pool = ['a', 'b', 'c', 'd', 'e', 'f', 'g'].map((idea) => ({ idea }));
    for (let i = 0; i < 30; i++) assert.ok(rounds(pool, { g: 2, f: 5 }, 3).map((r) => r.idea).filter((x) => 'gf'.includes(x)).length === 2);
    const steps = [{ key: '1', idea: 'x' }, { key: '2', idea: 'y' }, { key: '3', idea: 'x' }];
    assert.deepEqual(hardIdeas(steps, { 1: { wrong: 1 }, 2: { wrong: 0, shown: true }, 3: { wrong: 3 } }, ['z']), { y: 2, x: 3, z: 2 });
});

test('curly quotes of a phone become straight ones', () => assert.equal(straight('alt=“The shop” ‘x’'), 'alt="The shop" \'x\''));
