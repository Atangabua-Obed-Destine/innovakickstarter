/* Shared by the public pages: things that start when they are seen, frame loops that stop off screen,
   and Nova, the mascot, who looks at the pointer (or at the field somebody is typing in). */
export const $ = (sel, root = document) => root.querySelector(sel);
export const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
export const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

window.iksReady = true;

/* ---------- seen / on screen ---------- */
export function whenSeen(items, run, margin = '0px 0px -12% 0px') {
    const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { io.unobserve(e.target); run(e.target); } }), { rootMargin: margin });
    items.forEach((el) => io.observe(el));
}
/** A frame loop that only runs while its element is on screen. */
export function loop(el, step) {
    let id = 0, last = 0;
    const frame = (now) => { step(Math.min(100, now - last), now); last = now; id = requestAnimationFrame(frame); };
    new IntersectionObserver(([e]) => {
        cancelAnimationFrame(id);
        if (e.isIntersecting) { last = performance.now(); id = requestAnimationFrame(frame); }
    }).observe(el);
}
export function runFor(ms, step, done) {
    const from = performance.now();
    const frame = (now) => { const t = now - from; step(t); if (t < ms) requestAnimationFrame(frame); else if (done) done(); };
    requestAnimationFrame(frame);
}

/* ---------- Nova looks at the pointer ---------- */
const pointer = { x: innerWidth / 2, y: innerHeight * 0.4, moved: -1e9 };
/** Point at something else than the mouse, e.g. the letters being typed. */
export const lookAt = (x, y) => { pointer.x = x; pointer.y = y; pointer.moved = performance.now(); };
export function watchKicks() {
    if (calm) return;
    addEventListener('pointermove', (e) => lookAt(e.clientX, e.clientY), { passive: true });
    $$('.kick').map((el) => ({ el, x: 0, y: 0 })).forEach((k, n) => loop(k.el, (dt, now) => {
        const r = k.el.getBoundingClientRect();
        const watching = now - pointer.moved < 4000;
        // with no pointer about, it looks around by itself now and then
        const tx = watching ? (pointer.x - r.left - r.width / 2) / (innerWidth * 0.35) : Math.sin(now / 1900 + n) * Math.sin(now / 5300) * 1.1;
        const ty = watching ? (pointer.y - r.top - r.height * 0.6) / (innerHeight * 0.4) : -0.15 + Math.sin(now / 2700 + n) * 0.25;
        const pull = 1 - Math.pow(0.004, dt / 1000);
        k.x += (Math.max(-1, Math.min(1, tx)) - k.x) * pull;
        k.y += (Math.max(-1, Math.min(1, ty)) - k.y) * pull;
        k.el.style.setProperty('--gx', k.x.toFixed(3)); k.el.style.setProperty('--gy', k.y.toFixed(3));
    }));
}
