import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import { read, faultSays, sentence, tidy, paint, tokens } from '../../resources/js/portal/workshop/query.js';
import { base, otherDay } from '../../resources/js/portal/workshop/base.js';
import { look, seed, finding, funnel, remark, twins } from '../../resources/js/portal/workshop/answers.js';
import { bins, strip, tells, spoken } from '../../resources/js/portal/workshop/strip.js';

const vendor = new URL('../../public/vendor/', import.meta.url), require = createRequire(import.meta.url);
const engine = { exports: {} };
new Function('module', 'exports', 'require', '__dirname', readFileSync(new URL('sql-wasm-1.10.3.js', vendor), 'utf8'))(engine, engine.exports, require, '');
const SQL = await engine.exports({ wasmBinary: readFileSync(new URL('sql-wasm-1.10.3.wasm', vendor)) });
const dir = new URL('../../database/data/workshops/', import.meta.url);
const workshops = readdirSync(dir).filter((f) => f.endsWith('.json')).map((f) => [f, JSON.parse(readFileSync(new URL(f, dir), 'utf8'))]).filter(([, w]) => w.language === 'sql');
const world = (w) => ({ table: w.table, today: base(SQL, w.table, w.table.rows), moved: base(SQL, w.table, otherDay(w.table, 'rows')), prices: base(SQL, w.table, otherDay(w.table, 'prices')), picked: [] });
const T = workshops.find(([f]) => f === 'nkwen-till.json')[1], W = world(T), by = (key) => [...T.steps, ...T.more].find((s) => s.key === key);
const M = workshops.find(([f]) => f === 'nkwen-mail-log.json')[1], N = world(M), step = (key) => [...M.steps, ...M.more].find((s) => s.key === key);
const fault = (code) => read(code, T.table).faults[0]?.kind ?? null;

for (const [file, w] of workshops) {
    const x = world(w);
    test(`${file}: every step is open before it is done, and done after it`, () => {
        const codes = {};
        for (const step of [...w.steps, ...w.more]) {
            const from = seed(step, w.steps, codes, x), before = look(step, from.code, { ...x, picked: [] });
            assert.equal(before.ok, false, `${step.key} is done before it began`);
            assert.ok(before.hint.say, `${step.key} has a hint`);
            const code = step.show.join('\n'), after = look(step, code, { ...x, picked: twins(step, x), said: step.verdict?.right });
            assert.ok(after.ok, `${step.key}: ${after.hint?.say}`);
            assert.deepEqual(after.done, step.goals.map(() => true), step.key);
            if (step.kind !== 'message') { assert.equal(tidy(code), code, `${step.key} is shown tidy`); assert.ok(sentence(after.r, w.table), `${step.key} can be said in words`); assert.equal(remark(after.r, after.answer, x), null, step.key); if (!step.tip?.always) assert.equal(after.tip, null); } // "always": the tip is an extra look for everybody
            codes[step.key] = code;
        }
    });
    test(`${file}: texts, examples and ideas are complete`, () => {
        const ideas = Object.keys(w.ideas), people = Object.keys(w.people), orders = { name: 'orders', columns: ['id', 'customer', 'town', 'price', 'phone'].map((name) => ({ name, type: name === 'price' ? 'number' : 'text' })) };
        assert.equal(new Set([...w.steps, ...w.more].map((s) => s.key)).size, w.steps.length + w.more.length);
        for (const s of w.steps) {
            assert.ok(ideas.includes(s.idea) && s.text && s.task && s.name, s.key);
            assert.ok(s.alone || s.example, `${s.key} shows an example`);
            if (s.example) { assert.deepEqual(read(s.example.join('\n'), orders).faults, [], s.key); assert.equal(tidy(s.example.join('\n')), s.example.join('\n')); }
            for (const m of [s.ask, s.reply]) if (m) assert.ok(people.includes(m[0]) && m[1], s.key);
            if (s.carry) assert.ok(w.steps.findIndex((y) => y.key === s.carry) < w.steps.indexOf(s), s.key);
            s.goals.forEach((g) => assert.ok(g.say && g.hint, `${s.key}: ${g.say}`));
            assert.doesNotMatch(finding(s, x, 'Ada').found, /NaN|undefined|\{/, s.key);
        }
        for (const s of w.more) assert.ok(ideas.includes(s.idea), s.key);
        assert.deepEqual([...new Set(w.steps.map((s) => s.idea))].filter((i) => i !== 'tell' && !w.more.some((m) => m.idea === i)), [], 'every idea has one more question');
        for (const k of Object.keys(w.cards)) assert.ok(ideas.includes(k), k);
    });
    if (w.game.kind === 'log') test(`${file}: every log of the game has its suspicious line`, () => {
        for (const p of w.game.pool) assert.ok(w.ideas[p.idea] && p.says && p.why && p.lines.length > 3 && p.lines[p.bad] && p.lines.every((l) => l.length === p.lines[0].length && l.length < 5), p.why);
        assert.ok(w.game.pool.length >= w.game.rounds * 2);
    });
    else test(`${file}: in the game exactly one number is wrong, and the reason names the right one`, () => {
        for (const p of w.game.pool) {
            const db = base(SQL, { name: 't', columns: p.columns.map((name, i) => ({ name, type: typeof p.rows.find((r) => r[i] !== null)[i] === 'number' ? 'number' : 'text' })) }, p.rows);
            p.lines.forEach((l, i) => {
                const n = db.run(/^SELECT/.test(l) ? `${l} FROM t` : `SELECT * FROM t ${l}`).rows.length;
                assert.equal(p.gives[i] === n, i !== p.bad, `${l} gives ${n}`);
                if (i === p.bad) assert.match(p.why, new RegExp(`\\b${n}\\b`), p.why);
            });
            assert.ok(w.ideas[p.idea] && p.why); if (p.after) assert.ok(w.steps.some((s) => s.key === p.after));
        }
        assert.ok(w.game.pool.filter((p) => !p.after).length >= w.game.rounds);
    });
}

test('the story of the Nkwen till adds up', () => {
    const one = (sql) => W.today.run(sql).rows[0][0], mm = "FROM sales WHERE paid_with = 'Mobile Money'";
    assert.equal(W.today.size, 46);
    assert.equal(one(`SELECT SUM(total) ${mm}`), 214000);
    assert.equal(one(`SELECT SUM(total) ${mm} AND id NOT IN (25, 29)`), 187800);
    assert.equal(one(`SELECT COUNT(*) ${mm}`) - 2, 14);
    assert.equal(one('SELECT COUNT(*) FROM sales WHERE total = 26200'), 0);
    assert.deepEqual(W.today.run(`SELECT id, time, product, total ${mm} AND reference IS NULL`).rows, [[25, '12:27', 'Vegetable Oil 5L', 7200]]);
    assert.deepEqual(W.today.run(`SELECT group_concat(id) ${mm} AND reference IS NOT NULL GROUP BY reference HAVING COUNT(*) > 1`).rows, [['27,29']]);
    assert.deepEqual(W.today.run("SELECT paid_with, COUNT(*) FROM sales GROUP BY 1").rows, [['Cash', 23], ['Mobile Money', 16], ['Orange Money', 7]]);
    assert.deepEqual(W.today.run(`SELECT product, total ${mm} ORDER BY total DESC LIMIT 5`).rows.map(String), ['Rice 50kg,36000', 'Rice 50kg,36000', 'Palm Oil 5L,19800', 'Rice 25kg,19000', 'Rice 25kg,19000']);
    assert.equal(one("SELECT COUNT(DISTINCT product) FROM sales WHERE product LIKE 'Rice%'"), 3);
    assert.deepEqual(W.today.run('SELECT MIN(time), MAX(time) FROM sales').rows, [['07:38', '19:46']]);
    assert.equal(W.today.run("SELECT 1 FROM sales WHERE time IN ('12:00', '13:00')").rows.length, 2, 'both ends of BETWEEN are in the table');
    assert.ok(T.table.rows.every((r, i) => r[0] === i + 1 && (!i || r[1] > T.table.rows[i - 1][1])));
    // the step numbers in the sentence about dbt
    assert.deepEqual(['distinct', 'null', 'twice'].map((k) => T.steps.findIndex((s) => s.key === k) + 1), [4, 14, 15]);
});

test('every way that gives the right sales is right', () => {
    const right = (key, ...codes) => codes.forEach((c) => { const l = look(by(key), c, { ...W, picked: [27, 29] }); assert.ok(l.ok, `${key}: ${c}\n${l.hint?.say}`); });
    right('table', 'select * from sales', 'SELECT * FROM sales;', 'SELECT id, time, cashier, product, quantity, total, paid_with, reference FROM sales', 'SELECT * FROM Sales WHERE id > 0');
    right('columns', 'SELECT paid_with, total, product, time FROM sales');
    right('where', "SELECT * FROM sales WHERE paid_with LIKE 'Mobile%'", "SELECT time, product, total, paid_with FROM sales WHERE paid_with <> 'Cash' AND paid_with <> 'Orange Money'", "SELECT total FROM sales WHERE 'Mobile Money' = paid_with", "SELECT time FROM sales WHERE paid_with IN ('Mobile Money')");
    right('and', "SELECT * FROM sales WHERE total > 10000 AND paid_with = 'Mobile Money'", "SELECT * FROM sales WHERE total >= 10001 AND paid_with = 'Mobile Money'");
    right('between', "SELECT * FROM sales WHERE time >= '12:00' AND time <= '13:00'");
    right('in', "SELECT * FROM sales WHERE paid_with = 'Mobile Money' OR paid_with = 'Orange Money'", "SELECT * FROM sales WHERE paid_with <> 'Cash'", "SELECT * FROM sales WHERE NOT paid_with = 'Cash'", "SELECT * FROM sales WHERE paid_with LIKE '%Money'");
    right('like', "SELECT * FROM sales WHERE product LIKE 'rice%'", "SELECT * FROM sales WHERE product IN ('Rice 5kg', 'Rice 25kg', 'Rice 50kg')");
    right('order', "SELECT * FROM sales WHERE paid_with = 'Mobile Money' ORDER BY total DESC, time", "SELECT time, total AS t FROM sales WHERE paid_with = 'Mobile Money' ORDER BY t DESC", "SELECT time, total FROM sales WHERE paid_with = 'Mobile Money' ORDER BY 2 DESC");
    right('count', "SELECT COUNT(id) AS n FROM sales WHERE paid_with = 'Mobile Money'", "SELECT COUNT(*) how_many FROM sales WHERE paid_with = 'Mobile Money'");
    right('twice', "SELECT * FROM sales WHERE paid_with = 'Mobile Money' ORDER BY reference DESC");
    right('right', "SELECT SUM(total) AS x FROM sales WHERE paid_with = 'Mobile Money' AND id <> 25 AND id <> 29", "SELECT SUM(total) AS x FROM sales WHERE paid_with = 'Mobile Money' AND id NOT IN (25, 27)", "SELECT SUM(total) AS x FROM (SELECT DISTINCT reference, total FROM sales WHERE paid_with = 'Mobile Money' AND reference IS NOT NULL)", "SELECT SUM(total) AS x FROM sales WHERE paid_with = 'Mobile Money' AND NOT (id = 25 OR id = 29)", "SELECT SUM(total) AS x FROM sales WHERE reference LIKE 'MM%' AND id != 29");
    // the same with an idea that says it shorter
    assert.match(look(by('in'), "SELECT * FROM sales WHERE paid_with <> 'Cash'", W).tip, /With `IN`/);
    assert.match(look(by('between'), "SELECT * FROM sales WHERE time >= '12:00' AND time <= '13:00'", W).tip, /BETWEEN/);
});

test('what is still missing goes down to nothing, by the sums of the table', () => {
    const one = (sql) => W.today.run(sql).rows[0][0], till = one("SELECT SUM(total) FROM sales WHERE paid_with = 'Mobile Money'");
    let left = till - one(by('right').show.join(' '));
    assert.equal(left, T.case.sum);
    left -= one(by('null').show.join(' ').replace(/^SELECT .*? FROM/, 'SELECT total FROM')); assert.equal(left, by('null').left);
    left -= one('SELECT total FROM sales WHERE id = 29'); assert.equal(left, by('twice').left); assert.equal(left, 0);
});

test('right today by luck is not right', () => {
    const luck = (key, code) => { const l = look(by(key), code, W); assert.equal(l.ok, false, `${key}: ${code}`); assert.match(l.hint.key, /luck/, `${l.hint.key}: ${l.hint.say}`); };
    luck('where', 'SELECT * FROM sales WHERE id IN (3, 5, 7, 9, 13, 15, 17, 20, 24, 25, 27, 29, 32, 36, 40, 42)');
    luck('number', 'SELECT * FROM sales WHERE total = 26201');
    luck('number', 'SELECT * FROM sales WHERE total > 90000');
    luck('null', "SELECT * FROM sales WHERE id = 25");
    luck('sum', 'SELECT 214000 AS x, 1 FROM sales LIMIT 1'.replace(', 1', '').replace('SELECT 214000', 'SELECT MAX(214000)'));
    luck('right', "SELECT SUM(total) - 26200 AS x FROM sales WHERE paid_with = 'Mobile Money'");
});

test('what is wrong is said with a sale, or with the words of the table', () => {
    const says = (key, code, re) => { const l = look(by(key), code, W); assert.equal(l.ok, false, code); assert.match(l.hint.say, re, code); return l; };
    says('where', "SELECT * FROM sales WHERE paid_with = 'mobile money'", /written `'Mobile Money'`.*capital/);
    says('where', "SELECT * FROM sales WHERE paid_with = 'MobileMoney'", /spaces/);
    says('where', "SELECT * FROM sales WHERE paid_with = 'Mobil Money'", /Did you mean `'Mobile Money'`/);
    says('where', "SELECT * FROM sales WHERE paid_with = 'MTN'", /The table has: 'Cash', 'Mobile Money', 'Orange Money'/);
    says('where', "SELECT * FROM sales WHERE paid_with = 'Orange Money'", /7 sales are too many.*08:29.*'Orange Money'/);
    says('where', 'SELECT * FROM sales', /still there/);
    const both = says('between', "SELECT * FROM sales WHERE time > '12:00' AND time < '13:00'", /2 sales are missing, like the sale of 12:00.*Both ends/);
    assert.deepEqual(both.missing, [22, 30]);
    const or = says('and', "SELECT * FROM sales WHERE paid_with = 'Mobile Money' OR total > 10000", /10 sales are too many. Look at the sale of 07:52: `total` is 2800\. .*has to fit both/);
    assert.ok(or.extra.includes(3));
    says('like', "SELECT * FROM sales WHERE product = 'Rice%'", /needs `LIKE`/);
    says('like', "SELECT * FROM sales WHERE product LIKE 'Rice'", /Without `%`/);
    says('like', "SELECT * FROM sales WHERE product LIKE 'Rice 5%'", /missing/);
    says('order', "SELECT * FROM sales WHERE paid_with = 'Mobile Money' ORDER BY total", /smallest stands first/);
    says('limit', "SELECT * FROM sales WHERE paid_with = 'Mobile Money' LIMIT 5", /largest five/);
    says('limit', "SELECT * FROM sales ORDER BY total DESC LIMIT 10", /more than five/);
    says('limit', "SELECT * FROM sales WHERE paid_with = 'Mobile Money' AND total > 19500 ORDER BY total DESC", /write `LIMIT`/);
    says('count', "SELECT COUNT(*) FROM sales WHERE paid_with = 'Mobile Money'", /`AS`/);
    says('count', 'SELECT COUNT(*) AS n FROM sales', /counts all sales/);
    says('sum', "SELECT COUNT(total) AS n FROM sales WHERE paid_with = 'Mobile Money'", /`SUM` is the one/);
    says('sum', "SELECT SUM(quantity) AS n FROM sales WHERE paid_with = 'Mobile Money'", /column `total`/);
    says('right', "SELECT SUM(total) AS x FROM sales WHERE paid_with = 'Mobile Money'", /both mistakes/);
    says('right', "SELECT SUM(total) AS x FROM sales WHERE paid_with = 'Mobile Money' AND reference IS NOT NULL", /206,800/);
    says('right', "SELECT SUM(total) AS x FROM sales WHERE paid_with = 'Mobile Money' AND id <> 27", /195,000/);
    says('right', "SELECT SUM(total) AS x FROM sales WHERE paid_with = 'Mobile Money' AND id NOT IN (25, 27, 29)", /168,800/);
    says('null', "SELECT * FROM sales WHERE reference IS NULL", /too many/);
    says('columns', 'SELECT time, product, total FROM sales', /`paid_with` is missing/);
    says('columns', 'SELECT time, product, total, paid_with, id FROM sales', /`id` is not asked for/);
    says('distinct', 'SELECT paid_with FROM sales', /again and again/);
    assert.match(look(by('twice'), by('twice').show.join('\n'), { ...W, picked: [7, 32] }).hint.say, /different references/);
});

test('the mistakes of a beginner are named', () => {
    const S = 'SELECT * FROM sales';
    for (const [code, kind] of [
        ['', 'empty'], ['SELET * FROM sales', 'word'], ['SELECT * FORM sales', 'word'], ['SELECT * FROM sale', 'table'], ['SELECT time product FROM sales', 'comma'], ['SELECT time, FROM sales', 'commafrom'], ['SELECT prodcut FROM sales', 'column'], ['SELECT * sales', 'nofrom'],
        [`${S} WERE total > 5`, 'word'], [`${S} WHERE paid_with = Mobile Money`, 'bare'], [`${S} WHERE paid_with = "Mobile Money"`, 'double'], [`${S} WHERE paid_with = 'Mobile Money`, 'open'], [`${S} WHERE paid_with = ’Cash’`, 'curly'],
        [`${S} WHERE total > 10,000`, 'thousands'], [`${S} WHERE total > 10 000`, 'thousands'], [`${S} WHERE total > 10.000`, 'thousands'], [`${S} WHERE time BETWEEN 12:00 AND 13:00`, 'time'], [`${S} WHERE paid_with = 'Cash' OR 'Orange Money'`, 'alone'],
        [`${S} WHERE paid_with IN 'Cash'`, 'inlist'], [`${S} WHERE paid_with IN ('Cash' 'Orange Money')`, 'incomma'], [`${S} WHERE paid_with IN ('Cash', 'Orange Money'`, 'bracket'], [`${S} ORDER total`, 'by'], [`${S} ORDER BY DESC total`, 'turn'], [`${S} ORDER BY total, DESC`, 'turn'],
        [`${S} ORDER BY total WHERE total > 5`, 'order'], [`${S} LIMIT`, 'limit'], [`${S} LIMIT five`, 'limit'], ['SELECT COUNT * FROM sales', 'fn'], ['SELECT SUM(*) FROM sales', 'star'], ['SELECT COUNT(*) AS how many FROM sales', 'asgap'], ['SELECT COUNT(*) AS FROM sales', 'askey'],
        [`${S} WHERE reference = NULL`, 'null'], [`${S} WHERE total > 5 paid_with = 'Cash'`, 'andmissing'], [`${S} WHERE total > 5, paid_with = 'Cash'`, 'andcomma'], [`${S} WHERE total > 5 WHERE id = 1`, 'where'], [`${S} WHERE total > 5 AND`, 'half'], [`${S} WHERE`, 'nocond'],
        [`${S} WHERE paid_with 'Cash'`, 'nosignin'], [`${S} WHERE SUM(total) > 5`, 'agg'], [`${S} WHERE total => 5`, 'sign'], [`${S} paid_with = 'Cash'`, 'nowhere'], [`${S} AND total > 5`, 'after'], ['DELETE FROM sales', 'look'], [`${S}; ${S}`, 'two'], [`${S}, sales`, 'one'], ["SELECT 'time' FROM sales", 'strcol'], ["SELECT * FROM 'sales'", 'tabquote'],
    ]) { const f = read(code, T.table).faults[0]; assert.equal(f?.kind ?? null, kind, code); assert.ok(faultSays(f, T.table).length > 15, code); }
    for (const code of [S, `${S};`, `select total*quantity as x from sales`, 'SELECT total AS sum_of_it FROM sales s', `${S} -- all of them`, 'SELECT COUNT(DISTINCT paid_with) AS n FROM sales', `${S} WHERE (total + 100) * 2 > 500`, `${S} WHERE product LIKE '%''%'`, `${S} ORDER BY paid_with, total DESC LIMIT 3 OFFSET 2`, `${S} WHERE total > (SELECT AVG(total) FROM sales)`]) assert.equal(fault(code), null, code);
    assert.equal(read(`SELECT *\nFROM sales\nWHERE paid_with = Cash`, T.table).faults[0].line, 3);
});

test('a query is said in plain words', () => {
    const say = (c) => sentence(read(c, T.table), T.table);
    assert.equal(say("SELECT time, total FROM sales WHERE paid_with = 'Mobile Money' AND total > 10000 ORDER BY total DESC LIMIT 5"), "Show time and total of the sales where paid_with is 'Mobile Money' and total is more than 10,000. The largest total first. Only the first 5.");
    assert.equal(say("SELECT * FROM sales WHERE time BETWEEN '12:00' AND '13:00'"), 'Show every column of the sales where time is from 12:00 to 13:00, both included.');
    assert.equal(say('SELECT DISTINCT paid_with FROM sales'), 'Show every different paid_with once, from all sales.');
    assert.equal(say("SELECT SUM(total) AS x FROM sales WHERE reference IS NOT NULL"), 'Add up the total of the sales where reference is filled in. Call the number x.');
    assert.equal(say('SELECT * FORM sales'), null);
});

test('46 sales, 16 fit, 5 are shown', () => {
    const f = (c) => { const l = look(by('table'), c, W); return funnel(l.r, l.answer, W); };
    const { ids, ...rest } = f("SELECT * FROM sales WHERE paid_with = 'Mobile Money' ORDER BY total DESC LIMIT 5");
    assert.deepEqual(rest, { all: 46, fit: 16, shown: 5 }); assert.equal(ids.length, 16);
    assert.deepEqual({ ...f('SELECT * FROM sales'), ids: 0 }, { all: 46, fit: null, shown: null, ids: 0 });
    assert.deepEqual({ ...f("SELECT COUNT(*) FROM sales WHERE paid_with = 'Cash'"), ids: 0 }, { all: 46, fit: 23, shown: null, ids: 0 });
    const r = (c) => { const l = look(by('table'), c, W); return remark(l.r, l.answer, W); };
    assert.match(r("SELECT * FROM sales WHERE paid_with = 'cash'"), /written `'Cash'`/);
    assert.match(r("SELECT * FROM sales WHERE time BETWEEN '13:00' AND '12:00'"), /smaller value/);
    assert.match(r('SELECT product, SUM(total) FROM sales'), /just one of them/);
    assert.equal(r('SELECT * FROM sales'), null);
});

test('a step goes on from the own query, when it is right', () => {
    const own = "select time, total, product, paid_with, id from sales where paid_with like 'Mobile%';", s = seed(by('and'), T.steps, { where: own }, W);
    assert.equal(s.code, "SELECT time, total, product, paid_with, id\nFROM sales\nWHERE paid_with LIKE 'Mobile%'\n"); assert.equal(s.here, 4); assert.equal(s.at, s.code.length);
    assert.match(seed(by('and'), T.steps, { where: 'SELECT * FROM sales' }, W).code, /WHERE paid_with = 'Mobile Money'\n$/);
    const m = seed(by('columns'), T.steps, { table: 'SELECT * FROM sales' }, W); assert.equal(m.code.slice(m.at, m.to), '*');
});

test('the message is read for what it says', () => {
    const m = (t) => look(by('message'), t, W);
    assert.equal(m('').hint.say, 'Nothing is written yet. Begin with the result.');
    for (const n of ['187,800', '187 800', '187.800', '187800', '187,800FCFA']) assert.ok(m(`The total is ${n}.`).done[0], n);
    assert.equal(m('The total is 87,800.').done[0], false);
    const all = 'The right total is 187,800 FCFA. One sale was paid in cash and noted as Mobile Money, and one payment was saved twice because the network was slow.';
    assert.ok(m(all).ok, m(all).hint?.say);
    assert.match(m(`${all} It is the fault of Carine.`).hint.say, /Leave out "fault"/);
});

test('painting and tidying lose no letter', () => {
    const code = "select time ,product  from sales where paid_with='Mobile Money' and time between '12:00' and '13:00' order by total desc limit 5;";
    assert.equal(tidy(code), "SELECT time, product\nFROM sales\nWHERE paid_with = 'Mobile Money'\n  AND time BETWEEN '12:00' AND '13:00'\nORDER BY total DESC\nLIMIT 5;");
    for (const c of [code, "SELECT 'a\nb", '/* x\ny */ <b>&', 'é “q”', '']) { assert.equal(tokens(c).map((t) => t.v).join(''), c); assert.equal(paint(c).join('\n').replace(/<\/?i[^>]*>/g, '').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&'), c); }
});

/* ---------- the night at the mail server ---------- */
const [OLD, BAD, NEW, OFFICE] = ['198.51.100.8', '203.0.113.79', '198.51.100.126', '192.0.2.66'], E = 'SELECT time, username, src_ip, action, result FROM mail_log', G = "SELECT src_ip, COUNT(*) FROM mail_log WHERE result = 'failure' GROUP BY src_ip";

test('the story of the mail log adds up', () => {
    const run = (sql) => N.today.run(sql).rows;
    assert.deepEqual(run(`${G} ORDER BY COUNT(*) DESC, src_ip`), [[OLD, 18], [BAD, 13], [OFFICE, 2], ['203.0.113.124', 1], ['203.0.113.16', 1]]);
    assert.deepEqual(run("SELECT MIN(time), MAX(time), COUNT(*) FROM mail_log"), [['00:08:12', '08:38:12', 57]]);
    assert.deepEqual(run(`SELECT COUNT(*), COUNT(DISTINCT username), MIN(time) FROM mail_log WHERE src_ip = '${BAD}'`), [[15, 14, '02:11:07']]);
    assert.deepEqual(run(`SELECT time, action FROM mail_log WHERE src_ip IN ('${BAD}', '${NEW}') AND result = 'success' ORDER BY time`), [['02:16:17', 'login'], ['02:21:44', 'forward'], ['04:40:26', 'login'], ['04:43:10', 'export']]);
    assert.deepEqual(run(`SELECT DISTINCT username FROM mail_log WHERE src_ip = '${OLD}'`), [['s.wirba']]);
    assert.deepEqual(run("SELECT DISTINCT action FROM mail_log WHERE result = 'failure'"), [['login']], 'every failure is a wrong password');
    assert.deepEqual(run(`SELECT DISTINCT src_ip FROM mail_log WHERE username = 'accounts'`).flat().sort(), [NEW, BAD, OFFICE].sort(), 'one address without a label');
    const phone = run(`SELECT time FROM mail_log WHERE src_ip = '${OLD}'`).map(([t]) => t.split(':').reduce((a, x) => a * 60 + Number(x), 0)); assert.ok(phone.every((s, i) => !i || Math.abs(s - phone[i - 1] - 1800) < 5), 'every half hour');
    const typo = run(`SELECT time FROM mail_log WHERE username = 'g.tanyi' AND src_ip = '${OFFICE}'`).flat(); assert.deepEqual(typo, ['07:19:36', '07:20:05'], '29 seconds');
    assert.ok(M.table.rows.every((r, i) => r[0] === i + 1 && (!i || r[1] > M.table.rows[i - 1][1])));
    for (const b of M.board) assert.ok(M.steps.some((s) => s.key === b.step) && b.says);
});

test('groups are read by what they count, not by how they are written', () => {
    const right = (key, ...codes) => codes.forEach((c) => { const l = look(step(key), c, { ...N, said: step(key).verdict?.right }); assert.ok(l.ok, `${c}: ${l.hint?.say}`); });
    right('group', 'select src_ip, count(*) from mail_log where result = \'failure\' group by src_ip', "SELECT COUNT(*) AS tries, src_ip FROM mail_log WHERE result <> 'success' GROUP BY src_ip", "SELECT src_ip AS address, COUNT(id) FROM mail_log WHERE result = 'failure' GROUP BY 1".replace('GROUP BY 1', 'GROUP BY src_ip'));
    right('order', `${G} ORDER BY COUNT(*) DESC`, `${G} ORDER BY 2 DESC`, G.replace('COUNT(*)', 'COUNT(*) AS n') + ' ORDER BY n DESC, src_ip');
    right('names', "SELECT src_ip, COUNT(DISTINCT username), COUNT(*) FROM mail_log WHERE result = 'failure' GROUP BY src_ip");
    right('scope', `SELECT DISTINCT username FROM mail_log WHERE src_ip IN ('${BAD}', '${NEW}') AND result = 'success' AND action = 'login'`, `SELECT username FROM mail_log WHERE (src_ip = '${BAD}' OR src_ip = '${NEW}') AND result = 'success' GROUP BY username`);
    right('in', `${E} WHERE src_ip = '${BAD}' OR src_ip = '${NEW}'`);
    const says = (key, code, re, more = {}) => { const l = look(step(key), code, { ...N, ...more }); assert.equal(l.ok, false, code); assert.match(l.hint.say, re, code); };
    says('group', G.replace('src_ip, ', ''), /whose they are/); says('group', G.replace(' GROUP BY src_ip', ''), /one number for all/); says('group', G.replace(" WHERE result = 'failure'", ''), /counts every event/); says('group', G.replace('BY src_ip', 'BY src_ip, username'), /more than once/); says('group', G.replace(', COUNT(*)', ''), /nothing is counted/);
    says('order', `${G} ORDER BY COUNT(*)`, /smallest stands at the top/); says('order', `${G} ORDER BY src_ip DESC`, /ORDER BY COUNT/);
    says('names', G, /Two numbers/); says('names', G.replace('COUNT(*)', 'COUNT(*), COUNT(username)'), /only once/);
    says('first', `${E} WHERE src_ip = '${BAD}' LIMIT 1`, /only by luck/); says('first', `SELECT MIN(time) FROM mail_log WHERE src_ip = '${BAD}'`, /whole event/); says('first', `${E} WHERE src_ip = '${BAD}' ORDER BY time DESC LIMIT 1`, /earliest comes first/);
    says('scope', `SELECT DISTINCT username FROM mail_log WHERE src_ip IN ('${BAD}', '${NEW}')`, /Two conditions/); says('scope', "SELECT DISTINCT username FROM mail_log WHERE username = 'accounts'", /this night only/);
    says('phone', `${E} WHERE src_ip = '${OLD}'`, /choose one/); says('phone', `${E} WHERE src_ip = '${OLD}'`, /choose one/, { said: 0 });
    const own = `${E} WHERE username = 'accounts' ORDER BY time`, at = (ip) => M.table.rows.find((r) => r[2] === 'accounts' && r[3] === ip)[0];
    says('pivot', own, /one has none/); says('pivot', own, /office/, { picked: [at(OFFICE)] }); says('pivot', own, /know already/, { picked: [at(BAD)] }); assert.ok(look(step('pivot'), own, { ...N, picked: [at(NEW)] }).ok);
});

test('addresses, names with a dot and groups: the mistakes are named', () => {
    const kind = (c) => read(c, M.table).faults[0];
    for (const [code, k, re] of [[`${E} WHERE src_ip = ${BAD}`, 'address', /'203\.0\.113\.79'/], [`${E} WHERE src_ip IN (${BAD}, ${NEW})`, 'address', /quotes/], [`${E} WHERE username = p.enow`, 'bare', /'p\.enow'/], [`${E} WHERE time = 02:11:07`, 'time', /'02:11:07'/], ['SELECT src_ip COUNT(*) FROM mail_log', 'comma', /`src_ip` and `COUNT\(\*\)`/], ['SELECT src_ip, COUNT(*) COUNT(DISTINCT username) FROM mail_log', 'comma', /comma/],
        ['SELECT src_ip, DISTINCT username FROM mail_log', 'distinctin', /COUNT\(DISTINCT username\)/], ['SELECT COUNT DISTINCT username FROM mail_log', 'fn', /COUNT\(DISTINCT username\)/], ['SELECT src_ip, COUNT(*) FROM mail_log GROUP BY', 'bywhat', /GROUP BY/], ["SELECT src_ip, COUNT(*) FROM mail_log GROUP BY 'src_ip'", 'strcol', /no quotes/], ['SELECT src_ip, COUNT(*) FROM mail_log GROUP BY src_ip, COUNT(*)', 'groupagg', /by a column/], [`${G.replace(" WHERE result = 'failure'", '')} WHERE result = 'failure'`, 'order', /`WHERE` stands before `GROUP BY`/]]) {
        const f = kind(code); assert.equal(f?.kind, k, code); assert.match(faultSays(f, M.table), re, code);
    }
    const say = (c) => sentence(read(c, M.table), M.table);
    assert.equal(say(`${G} ORDER BY COUNT(*) DESC`), "For every src_ip, count the events where result is 'failure'. The largest number first.");
    assert.equal(say('SELECT src_ip, COUNT(*), COUNT(DISTINCT username) FROM mail_log GROUP BY src_ip'), 'For every src_ip, give me the number of events and the number of different usernames, from all events.');
    const l = look(step('group'), "SELECT src_ip, username, COUNT(*) FROM mail_log WHERE result = 'failure' GROUP BY src_ip", N); assert.match(remark(l.r, l.answer, N), /`username` comes from just one event/);
});

test('the ticket is read part by part', () => {
    const s = step('message'), m = (t) => look(s, t, N), good = s.show.join('\n');
    assert.deepEqual(m(s.start).done, s.goals.map(() => false), 'an empty form ticks nothing');
    assert.match(m(s.start).hint.say, /"What I did" is still open/); assert.match(m(s.start.replace('did: ', 'did: I searched the log.')).hint.say, /"What I found" is still open/); assert.match(m(good.replace('What it means: ', '')).hint.say, /"What it means"/);
    assert.match(m(good.replace(NEW, 'another one')).hint.say, /both addresses/); assert.match(m(good.replace('02:11 UTC (03:11 in Cameroon)', '02:11').replace('08:38 UTC', '08:38')).hint.say, /with its zone/);
    assert.match(m(good.replace('turn the forwarding off, ', '')).hint.say, /they stay in/); assert.match(m(`${good} They are Russian.`).hint.say, /Leave out "Russian"/);
    assert.ok(m("what i did - read the log\nWhat I found - 203.0.113.79 tried all names from 3:11 Cameroon time, got into accounts, set forwarding. 198.51.100.126 downloaded everything\nWhat it means - the mailbox was copied\nWhat Id do next - change the password, stop the forwarding").ok, 'small letters, another dash, no apostrophe');
});

test('the line of time holds every event, and says what stands where', () => {
    const all = bins(M.table), rows = all.flatMap((b) => b.rows);
    assert.equal(all.length, 54); assert.equal(rows.length, 57); assert.equal(rows.filter((r) => r.bad).length, 35);
    assert.equal(tells(M.table, all[13]), '02:10 to 02:20: 14 events, 13 wrong passwords'); assert.equal(tells(M.table, all[0]), '00:00 to 00:10: 1 event, 1 wrong password'); assert.equal(tells(M.table, all[2 * 6 + 3]), '02:30 to 02:40: 1 event, 1 wrong password'); assert.equal(tells(M.table, all[1]), '00:10 to 00:20: no events');
    assert.equal((strip(M.table, all, new Set([1, 2])).match(/is-lit/g) ?? []).length, 2); assert.equal((strip(M.table, all, null).match(/is-lit/g) ?? []).length, 57);
    assert.equal(spoken(M.table, all, null), '57 events on a line of time. Most of them between 02:10 and 02:20: 14.'); assert.equal(spoken(M.table, all, new Set()), '0 events on a line of time.');
});
