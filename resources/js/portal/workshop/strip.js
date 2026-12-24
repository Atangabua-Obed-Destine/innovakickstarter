/* The whole table on one line of time: a small square for every row, those that the question is about bright and the
   others dim. So a pattern can be seen that no single row shows: a knock every half hour, or fourteen in seven minutes. */
const minutes = (t) => { const [h, m] = String(t).split(':').map(Number); return h * 60 + m; };
const clock = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
const some = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`;

/**
 * @param {{columns: Object[], rows: any[][], when: string, one: string, many: string, strip: {from: string, to: string, each: number, bad: string[], says: string[]}}} table bad: [column, value] that has the other colour
 * @returns {{at: string, rows: any[][], bad: number}[]} the rows of every few minutes, in their order
 */
export function bins(table) {
    const { from, to, each, bad: [col, value] } = table.strip, c = (name) => table.columns.findIndex((x) => x.name === name), start = minutes(from);
    const out = Array.from({ length: Math.ceil((minutes(to) - start) / each) }, (x, i) => ({ at: clock(start + i * each), to: clock(start + (i + 1) * each), rows: [], bad: 0 }));
    for (const r of table.rows) { const b = out[Math.floor((minutes(r[c(table.when)]) - start) / each)]; b.rows.push({ id: r[0], bad: r[c(col)] === value }); if (r[c(col)] === value) b.bad++; }
    return out;
}
/** @param {?Set<number>} lit the rows that stand out; null: all of them */
export function strip(table, all, lit) {
    return all.map((b, i) => `<i data-bin="${i}">${b.rows.map((r) => `<b class="${r.bad ? 'is-bad' : ''}${!lit || lit.has(r.id) ? ' is-lit' : ''}"></b>`).join('')}</i>`).join('');
}
/** Whole hours below it. */
export const hours = (table, all) => all.map((b, i) => (b.at.endsWith(':00') ? `<span style="left:${(i / all.length) * 100}%">${b.at.slice(0, 2)}</span>` : '')).join('');
/** One stretch of time in words: what a tap on it says. */
export const tells = (table, b) => `${b.at} to ${b.to}: ${b.rows.length ? `${some(b.rows.length, table.one, table.many)}${b.bad ? `, ${some(b.bad, ...table.strip.says)}` : ''}` : `no ${table.many}`}`;
/** The picture in a sentence, for whoever can't see it. */
export function spoken(table, all, lit) {
    const n = lit ? lit.size : table.rows.length, most = [...all].map((b) => ({ ...b, n: b.rows.filter((r) => !lit || lit.has(r.id)).length })).sort((a, b) => b.n - a.n)[0];
    return `${some(n, table.one, table.many)} on a line of time${n ? `. Most of them between ${most.at} and ${most.to}: ${most.n}` : ''}.`;
}
