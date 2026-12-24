/* What the activity bubble decides by itself: what is new, what the badge says, where the button stands. No page needed. */

/** All rows with the group they are in. */
export const rowsOf = (data) => (data?.groups ?? []).flatMap((g) => g.rows.map((r) => ({ ...r, group: g.key })));

/** "pile:work:3" is the pile "pile:work" with 3 in it; every other key is itself. */
const pile = (key) => { const m = /^(pile:[\w-]+):(\d+)$/.exec(key); return m ? { name: m[1], n: Number(m[2]) } : null; };

/**
 * What this device has not shown yet. The first time there is nothing to compare with, so nothing counts as new.
 * Today's list is never new: the fellow knows it. A pile is new only when it has grown.
 */
export function fresh(seen, rows) {
    if (!seen) return [];
    const had = new Map(seen.map((k) => pile(k)).filter(Boolean).reverse().map((p) => [p.name, p.n]));
    return rows.filter((r) => {
        if (r.done || r.group === 'today' || seen.includes(r.key)) return false;
        const p = pile(r.key);
        return !p || p.n > (had.get(p.name) ?? 0);
    });
}

/** The keys to keep: the ones of now first; an older size of the same pile is dropped. */
export function remember(seen, rows, most = 200) {
    const now = rows.map((r) => r.key), names = new Set(now.map((k) => pile(k)?.name).filter(Boolean));
    return [...new Set([...now, ...(seen ?? []).filter((k) => !names.has(pile(k)?.name))])].slice(0, most);
}

/** The most useful of the new things: what needs somebody goes before good news. */
export const loudest = (rows) => ['now', 'good', 'reach', 'new'].flatMap((g) => rows.filter((r) => r.group === g))[0] ?? null;

/** The number on the button. */
export const badge = (d) => (d.needs ? { text: d.needs > 9 ? '9+' : String(d.needs), hot: true } : d.left ? { text: String(d.left), hot: false } : null);

/** One sentence at the top: what to do with this visit. Made here, so that it is right the moment something is done. */
export function line(d, side) {
    const n = d.needs;
    if (side === 'admin') return n === 0 ? 'Nothing waits for you.' : n === 1 ? 'One thing waits for you.' : `${n} things wait for you.`;
    const minutes = rowsOf(d).filter((r) => r.group === 'today' && !r.done).reduce((sum, r) => sum + (r.minutes ?? 0), 0);
    const today = d.left ? `${d.left === 1 ? 'one task' : `${d.left} tasks`} for today${minutes ? `, about ${minutes} minutes` : ''}` : '';
    if (n) return `${n === 1 ? 'One thing needs you.' : `${n} things need you.`}${today ? ` After that: ${today}.` : ''}`;
    if (today) return `${today[0].toUpperCase()}${today.slice(1)}.`;
    return d.total ? 'You did everything for today. Well done!' : 'Nothing needs you right now.';
}

/** How much of today is done, 0 to 1; null when there is no list. */
export const share = (d) => (d.total ? d.done / d.total : null);

const between = (v, a, b) => Math.min(Math.max(v, a), Math.max(a, b));

/** Where the button stands: at the left or the right edge, as high as it was left, always whole on the screen. */
export function spot(place, { w, h, size, edge, top, low }) {
    return { left: place.side === 'l' ? edge : w - size - edge, top: place.y === null ? Math.max(top, h - size - low) : between(place.y * h, top, h - size - low) };
}

/** Let go at x, y: it goes to the nearer side. */
export const land = (x, y, { w, h, size }) => ({ side: x + size / 2 < w / 2 ? 'l' : 'r', y: between(y / h, 0, 1) });

/** Seconds until the next question: longer after each failure, never more than five minutes. */
export const wait = (poll, fails) => Math.min(300, poll * 2 ** Math.min(fails, 6));

/** A WhatsApp chat with these words already in it. */
export const chat = (link, text) => `${link}?text=${encodeURIComponent(text.trim())}`;
