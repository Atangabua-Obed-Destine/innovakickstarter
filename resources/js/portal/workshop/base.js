/* The database of a workshop: a real SQLite in the browser (sql.js), the same engine as in the lesson's notebook.
   Every question is also asked to a second table with other sales, so a query that is right only by luck shows itself. */

let loading = null;
/** Loads the engine once. The packed file is half the size; a browser that can't unpack it takes the plain one. */
export function engine({ js, wasm }, tell = () => {}) {
    return (loading ??= (async () => {
        const script = window.initSqlJs ? null : new Promise((ok, no) => { const s = document.createElement('script'); s.src = js; s.onload = ok; s.onerror = () => { s.remove(); no(new Error('script')); }; document.head.append(s); });
        const [bytes] = await Promise.all([file(wasm, tell), script]);
        return window.initSqlJs({ wasmBinary: bytes });
    })().catch((e) => { loading = null; throw e; }));
}
async function file(url, tell) {
    const pack = typeof DecompressionStream === 'function', r = await fetch(pack ? `${url}.gz` : url, { quiet: true });
    if (!r.ok) throw new Error(`${r.status}`);
    const size = Number(r.headers.get('Content-Length')) || 0, parts = [];
    if (r.body?.getReader) { const from = r.body.getReader(); let got = 0; for (;;) { const { done, value } = await from.read(); if (done) break; parts.push(value); got += value.length; if (size) tell(Math.min(99, Math.round((got / size) * 100))); } }
    else parts.push(new Uint8Array(await r.arrayBuffer()));
    const all = new Uint8Array(await new Blob(parts).arrayBuffer());
    if (all[0] === 0 && all[1] === 0x61) return all; // some servers unpack it on the way
    return new Uint8Array(await new Response(new Blob([all]).stream().pipeThrough(new DecompressionStream('gzip'))).arrayBuffer());
}

/**
 * The same shop on another day. What must be looked for by its value stands in other rows: whoever writes the numbers of
 * today's rows into the query, or the answer itself, is right today only.
 *
 * @param {'rows'|'prices'} how other rows, or the same rows with other prices
 */
export function otherDay(table, how) {
    const c = Object.fromEntries(table.columns.map((x, i) => [x.name, i])), n = table.rows.length;
    if (how === 'prices') return table.rows.map((r) => r.map((v, i) => (i === c[table.sum] ? v + 100 * r[c[table.times]] : v)));
    const turned = (names, by) => (r, i) => names.forEach((name) => { r[c[name]] = table.rows[(i + by) % n][c[name]]; });
    const rows = table.rows.map((r) => [...r]);
    table.together.forEach((names, k) => rows.forEach(turned(names, 5 + 6 * k)));
    for (const [name, value, at] of table.other ?? []) rows[at][c[name]] = value;
    return rows;
}

/** One table to ask. */
export function base(SQL, table, rows) {
    const db = new SQL.Database(), kept = new Map();
    db.run(`CREATE TABLE ${table.name} (${table.columns.map((c) => `${c.name} ${c.type === 'number' ? 'INTEGER' : 'TEXT'}`).join(', ')})`);
    const put = db.prepare(`INSERT INTO ${table.name} VALUES (${table.columns.map(() => '?').join(', ')})`);
    rows.forEach((r) => put.run(r));
    put.free();
    const names = table.columns.map((c) => c.name);
    return {
        rows, size: rows.length, row: (id) => Object.fromEntries(names.map((name, i) => [name, rows[id - 1][i]])), values: (col) => [...new Set(rows.map((r) => r[names.indexOf(col)]))].filter((v) => v !== null),
        /** @returns {{columns: string[], rows: any[][], more: boolean}} */
        run(sql, max = 500) {
            const st = db.prepare(sql), out = [];
            try {
                const columns = st.getColumnNames();
                let more = false;
                while (st.step()) { if (out.length >= max) { more = true; break; } out.push(st.get()); }
                return { columns, rows: out, more };
            } finally { st.free(); }
        },
        /** An answer that is known beforehand: asked once. */
        know(sql) { if (!kept.has(sql)) kept.set(sql, this.run(sql).rows); return kept.get(sql); },
    };
}

/**
 * The answer to what is written, with the number of the row that every line comes from.
 * @param {Object} r from query.js read()
 */
export function ask(db, r) {
    const code = r.code.replace(/;\s*$/, '');
    if (!r.plain) { const a = db.run(code); return { columns: a.columns, rows: a.rows.map((cells) => ({ id: null, cells })), more: a.more }; }
    const a = db.run(`${code.slice(0, r.from.at)}, rowid AS __id ${code.slice(r.from.at)}`);
    return { columns: a.columns.slice(0, -1), rows: a.rows.map((cells) => ({ id: cells.at(-1), cells: cells.slice(0, -1) })), more: a.more };
}
/** The rows that fit the WHERE, whatever is shown of them. @returns {number[]} */
export function fitting(db, r) {
    if (!r.where || r.deep) return db.rows.map((x, i) => i + 1);
    const w = r.clauses.where, code = r.code.slice(w.t.at, w.body.at(-1).end);
    return db.run(`SELECT rowid FROM ${r.name} ${code}`).rows.map((x) => x[0]);
}
