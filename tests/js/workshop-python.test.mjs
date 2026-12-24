import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { run, kindOf, repr } from '../../resources/js/portal/workshop/python/run.js';
import { look, next, place, part, printed } from '../../resources/js/portal/workshop/program.js';
import { words, paint } from '../../resources/js/portal/workshop/python/say.js';

const file = (path) => JSON.parse(readFileSync(new URL(path, import.meta.url), 'utf8'));
const w = file('../../database/data/workshops/odette-receipt.json');

// python-cases.json: programs (typical slips, special questions, random ones) and what real Python 3.13 says to them.
const plain = (x) => JSON.stringify(x, null, 1).replace(/ at 0x[\da-fA-F]+/g, ''); // without places in the memory of a computer
test('the page says to a program what Python says: the output, the values, the message and its line', () => {
    for (const [code, real] of file('./python-cases.json')) {
        const r = run(code), error = r.error && [r.error.type, r.error.text, r.error.line];
        const mine = error && ['SyntaxError', 'IndentationError'].includes(error[0]) ? { error }
            : { out: r.out, names: Object.fromEntries([...r.names].map(([k, v]) => [k, [kindOf(v), kindOf(v) === 'builtin_function_or_method' ? '' : repr(v)]])), ...(error ? { error } : {}) };
        assert.equal(plain(mine), plain(real), code);
    }
});

/** The program after a step, as a fellow writes it: the lines of the step in the place the page opens for them. */
function put(s, code, lines = s.show) {
    if (s.change) { const rows = code.split('\n'); rows.splice(part(code, s.change, s.pick).line - 1, 1, ...lines); return rows.join('\n'); }
    if (s.put) { const p = place(code, s.put); return p.code.slice(0, p.at) + lines.join('\n') + p.code.slice(p.at); }
    return code.replace('print(f"Total', `${lines.join('\n')}\n$&`); // the last step opens no place: finding it is the task
}
const at = (key) => { const done = []; let code = ''; for (const s of w.steps) { if (s.key === key) return { s, code, done }; code = put(s, code); done.push(s); } return { code, done }; };
/** What the page says to these lines in this step. */
const says = (key, lines) => { const { s, code, done } = at(key), x = look(s, put(s, code, lines), done); return x.ok ? 'ok' : `${x.hint.line}: ${x.hint.say}`; };

test('every step is open before, and done with the lines that it shows', () => {
    const done = []; let code = '';
    for (const [n, s] of w.steps.entries()) {
        const before = look(s, code, done);
        assert.equal(before.ok, false, `${s.key} is open`);
        assert.ok(before.hint.say.length > 10, s.key);
        code = put(s, code); done.push(s);
        const x = look(s, code, done.slice(0, -1));
        assert.equal(x.ok, true, `${s.key}: ${x.hint?.say}`);
        assert.equal(next(w.steps, n, code), n + 1, `${s.key}: the next one is still open`);
        assert.ok(s.key === 'more' ? x.r.error : !x.r.error);
    }
    assert.deepEqual(printed(run(code)).map((l) => l.text), ['NKWEN TRADERS', 'Served by Grace', 'For Odette Nfor', '5 bags of Rice 50kg', 'Discount: 8,000 FCFA', '2.5 kg of beans: 2,250 FCFA', 'Delivery: 1,500 FCFA', 'Total: 155,750 FCFA', 'Change: 44,250 FCFA', 'Paid in full: True']);
});

test('one more question: open at first, done with its own lines', () => {
    for (const s of w.more) {
        const code = (s.start ?? []).join('\n'), done = s.idea === 'order' ? s.show.join('\n') : s.change ? put(s, code) : put({ ...s, put: { end: true } }, code);
        assert.equal(look(s, code).ok, false, s.key);
        const x = look(s, done);
        assert.equal(x.ok, true, `${s.key}: ${x.hint?.say}`);
    }
});

test('the game: the right answer is what the program really prints', () => {
    for (const p of w.game.pool) {
        const r = run(p.code.join('\n')), right = p.lines[p.bad];
        assert.equal(right, r.error ? `It stops with a ${r.error.type}` : r.out.trimEnd(), p.code.join(' / '));
        assert.equal(new Set(p.lines).size, 3);
        assert.ok(!p.after || w.steps.some((s) => s.key === p.after));
        assert.ok(w.ideas[p.idea]);
    }
});

test('the hint fits the mistake', () => {
    for (const [key, lines, want] of [
        ['shop', ['print(NKWEN TRADERS)'], /^1: Text needs quotes: `"NKWEN TRADERS"`/],
        ['seller', ['seller = Grace', 'print("Served by", seller)'], /^2: Python does not know the name `Grace`.*quotes/],
        ['seller', ['seller = "Grace"', 'print("Served by", "seller")'], /^3: `seller` stands inside the quotes/],
        ['numbers', ['price = 32,000', 'bags = 2'], /^4: The comma makes several values/],
        ['numbers', ['price = "32000"', 'bags = 2'], /^4: `price` is text, because of the quotes/],
        ['total', ['total = 64000', 'print("Total:", total)'], /worked it out yourself/],
        ['rice', ['print("{bags} bags of Rice 50kg")'], /The `f` before the quotes is missing/],
        ['commas', ['print("Total:", total)', 'print(f"Total: {total:,} FCFA")'], /two of these lines/],
        ['int', ['bags = bags + int("more")'], /`more` is only a word/],
        ['strip', ['customer.strip()'], /makes `'odette NFOR'`, but does not keep it\. Write `customer =`/],
        ['strip', ['customer = customer.strip'], /brackets are missing/],
        ['strip', ['customer = "odette NFOR"'], /typed it yourself/],
        ['cash', ['cash = 200 000 F'], /goes in quotes/],
        ['change', ['int(cash)', 'change = cash - total'], /^16: This line makes a whole number of `cash`, but does not keep it/],
        ['discount', ['discount = total * 5 / 100', 'total = total - discount', 'print(f"Discount: {discount:,} FCFA")'], /A single `\/` always gives one/],
        ['discount', ['discount = 5% * total'], /does not mean percent/],
        ['beans', ['beans = 2,5 * 900', 'total = total + beans'], /^16: The comma makes several values of `beans`/],
        ['beans', ['print("beans")'], /^null: Write `beans = 2.5 \* 900`/], // not: "you called it bags"
        ['whole', ['beans = int(2.5) * 900'], /`beans` is `1800` now/],
        ['paid', ['paid = True', 'print("Paid in full:", paid)'], /Let Python compare/],
    ]) assert.match(says(key, lines), want, `${key}: ${lines.join(' / ')}`);
    for (const [key, lines] of [['shop', ["print('NKWEN TRADERS')"]], ['total', ['total = price * bags', 'print(f"Total: {total:,} FCFA")']], ['seller', ['seller = "Ndip"', 'print(f"Served by {seller}")']], ['int', ['bags += int(more)']], ['title', ['customer = customer.title().strip()']], ['discount', ['discount = price * bags * 5 // 100', 'total -= discount', 'print(f"Discount: {discount:,} FCFA")']], ['paid', ['paid = total <= cash', 'print("Paid in full:", paid)']]]) assert.equal(says(key, lines), 'ok', key);
});

test('in the last step, the place matters', () => {
    const { s, code, done } = at('delivery'), rows = code.split('\n');
    const try1 = (after) => { const r = [...rows]; r.splice(r.findLastIndex((l) => l.startsWith(after)) + 1, 0, ...s.show); return look(s, r.join('\n'), done); };
    assert.match(try1('print("Paid').hint.say, /still shows the old total/);
    assert.match(try1('total = price').hint.say, /5 percent off the delivery, too/);
    assert.equal(try1('print(f"2.5').ok, true);
});

test('whatever stands there, half a word or a slip: the page never breaks, and it always has something to say', () => {
    for (const s of w.steps) {
        const { code, done } = at(s.key), whole = s.show.join('\n');
        for (let n = 0; n < whole.length; n++) for (const t of [whole.slice(0, n), whole.slice(0, n) + whole.slice(n + 1), `${whole.slice(0, n)}"${whole.slice(n)}`]) {
            const all = put(s, code, t.split('\n')), x = look(s, all, done);
            assert.equal(paint(all).length, all.split('\n').length);
            if (!x.ok) { assert.ok(x.hint.say.length > 12, t); assert.doesNotMatch(x.hint.say, /undefined|NaN|null|\[object|``/, t); }
            x.r.steps.forEach((step, i) => { const names = new Map(x.r.steps.slice(0, i).flatMap((y) => y.made.map((m) => [m.name, m.value]))); assert.doesNotMatch(words(step, names, all), /undefined|\[object/); });
        }
    }
});
