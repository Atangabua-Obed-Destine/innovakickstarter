/* Small pure helpers behind the landing page's motion, kept apart so they can be tested. */

/** The value shown while counting up: fast at first, settling on the target after `length` ms. */
export function countAt(target, t, length = 1400) {
    if (t >= length) return target;
    if (t <= 0) return 0;
    return Math.min(target, Math.floor(target * (1 - Math.pow(2, (-10 * t) / length))));
}

const NOISE = '!@#$%^&*()+=-[]/?';

/** Text that becomes readable from left to right; the part still to come is random signs. */
export function decodeAt(text, share, random = Math.random) {
    const done = Math.floor(text.length * Math.min(1, Math.max(0, share)));
    let out = text.slice(0, done);
    for (let i = done; i < text.length; i++) out += text[i] === ' ' ? ' ' : NOISE[Math.floor(random() * NOISE.length)];
    return out;
}

/** The cells above, below, left and right of cell `i` in a grid of `total` cells. */
export function neighbours(i, columns, total) {
    const out = [];
    if (i >= columns) out.push(i - columns);
    if (i % columns > 0) out.push(i - 1);
    if (i % columns < columns - 1 && i + 1 < total) out.push(i + 1);
    if (i + columns < total) out.push(i + columns);
    return out;
}

/** How much of a timed piece has passed: 0 before it starts, 1 when it is over. */
export function share(t, start, length) {
    return Math.min(1, Math.max(0, (t - start) / length));
}

/** Height of one bar of the voice picture at time t: calm at the edges, lively in the middle. */
export function bar(i, count, t) {
    const edge = Math.sin((Math.PI * (i + 0.5)) / count);
    const talk = Math.abs(Math.sin(i * 1.7 + t / 90) * Math.sin(i * 0.6 - t / 210));
    return 0.08 + 0.92 * talk * (0.35 + 0.65 * edge);
}

export const clock = (seconds) => `${Math.floor(seconds / 60)}:${String(Math.floor(seconds % 60)).padStart(2, '0')}`;
