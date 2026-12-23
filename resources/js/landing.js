/* The public landing page: entrances, the moving demo, the pixel band and the project board.
   Everything that moves by itself stops when it is off screen, when its pause button is pressed,
   and when the visitor asks for less motion. */
import { countAt, decodeAt, neighbours, share, bar, clock } from './landing/motion.js';

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const COLOURS = ['#7c3aed', '#c4a7ff', '#0ea5e9', '#7dd3fc', '#10b981', '#f59e0b', '#ff80c8', 'linear-gradient(20deg,#ff80c8,#c4a7ff 55%,#fcd34d)', 'linear-gradient(200deg,#7dd3fc,#c4a7ff 60%,#ff80c8)'];
const pick = (list) => list[Math.floor(Math.random() * list.length)];

window.iksReady = true;

/* ---------- seen / on screen ---------- */
function whenSeen(items, run, margin = '0px 0px -12% 0px') {
    const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { io.unobserve(e.target); run(e.target); } }), { rootMargin: margin });
    items.forEach((el) => io.observe(el));
}
/** A frame loop that only runs while its element is on screen. */
function loop(el, step) {
    let id = 0, last = 0;
    const frame = (now) => { step(Math.min(100, now - last), now); last = now; id = requestAnimationFrame(frame); };
    new IntersectionObserver(([e]) => {
        cancelAnimationFrame(id);
        if (e.isIntersecting) { last = performance.now(); id = requestAnimationFrame(frame); }
    }).observe(el);
}
function runFor(ms, step, done) {
    const from = performance.now();
    const frame = (now) => { const t = now - from; step(t); if (t < ms) requestAnimationFrame(frame); else if (done) done(); };
    requestAnimationFrame(frame);
}

whenSeen($$('[data-in]'), (el) => el.classList.add('in'));

/* ---------- numbers that count up ---------- */
if (!calm) {
    const numbers = $$('[data-count]');
    numbers.forEach((el) => { el.style.minWidth = `${el.textContent.length}ch`; el.style.display = 'inline-block'; });
    whenSeen(numbers, (el) => {
        const end = Number(el.dataset.count);
        runFor(1400, (t) => { el.textContent = countAt(end, t).toLocaleString('en-US'); });
    }, '0px');
}

/* ---------- the label that types itself ---------- */
whenSeen($$('[data-typed]'), (el) => {
    const text = el.textContent, box = el.parentElement;
    if (calm) return box.classList.add('done');
    el.setAttribute('aria-label', text);
    runFor(text.length * 70, (t) => { el.textContent = text.slice(0, Math.ceil(share(t, 0, text.length * 70) * text.length)); }, () => box.classList.add('done'));
});

/* ---------- pause buttons on the moving lists ---------- */
function press(button, paused) {
    button.setAttribute('aria-pressed', String(paused));
    button.setAttribute('aria-label', button.getAttribute('aria-label').replace(/^(Pause|Play)/, paused ? 'Play' : 'Pause'));
}
$$('[data-pause]').forEach((b) => b.addEventListener('click', () => {
    const box = b.closest('.ticker'), paused = !box.hasAttribute('data-paused');
    box.toggleAttribute('data-paused', paused);
    press(b, paused);
}));

/* ---------- navigation ---------- */
{
    const tops = $$('.nav__top[aria-controls]');
    const megaOf = (b) => document.getElementById(b.getAttribute('aria-controls'));
    let timer = 0;
    const show = (b) => { clearTimeout(timer); tops.forEach((x) => { const on = x === b; x.setAttribute('aria-expanded', String(on)); megaOf(x).classList.toggle('is-open', on); }); };
    const later = (ms) => { clearTimeout(timer); timer = setTimeout(() => show(null), ms); };
    const mouse = matchMedia('(hover: hover) and (pointer: fine)').matches;
    tops.forEach((b) => {
        b.addEventListener('click', () => show(b.getAttribute('aria-expanded') === 'true' && !mouse ? null : b));
        if (!mouse) return;
        b.addEventListener('mouseenter', () => { clearTimeout(timer); timer = setTimeout(() => show(b), 80); });
        b.addEventListener('mouseleave', () => later(220));
        megaOf(b).addEventListener('mouseenter', () => clearTimeout(timer));
        megaOf(b).addEventListener('mouseleave', () => later(220));
    });
    const btn = $('#menu-btn'), drawer = $('#drawer');
    const toggle = (on) => { drawer.classList.toggle('is-open', on); btn.setAttribute('aria-expanded', String(on)); };
    btn.addEventListener('click', () => toggle(!drawer.classList.contains('is-open')));
    const closeAll = () => { show(null); toggle(false); };
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { const open = tops.find((b) => b.getAttribute('aria-expanded') === 'true'); closeAll(); open?.focus(); } });
    document.addEventListener('click', (e) => { if (!e.target.closest('.nav') || e.target.closest('.mega a, .mega button, .drawer a, .drawer [data-track]')) closeAll(); });
    $('.nav').addEventListener('focusout', (e) => { if (e.relatedTarget && !e.relatedTarget.closest('.nav')) closeAll(); });
}

/* ---------- what's inside a track ---------- */
$$('[data-track]').forEach((b) => b.addEventListener('click', () => {
    const sheet = document.getElementById(`track-${b.dataset.track}`);
    sheet.showModal();
    sheet.scrollTop = 0;
}));
$$('.sheet').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));

/* ---------- questions, one at a time ---------- */
$$('[data-slides]').forEach((box) => {
    const slides = $$('.talk__slides > div', box), dots = $$('.talk__dots button', box);
    let at = 0;
    const go = (i, way = Math.sign(i - at) || 1) => {
        const next = (i + slides.length) % slides.length;
        if (next === at) return;
        slides[next].style.setProperty('--off', `${24 * way}px`);
        slides[at].style.setProperty('--off', `${-24 * way}px`);
        slides[next].getBoundingClientRect();
        slides[at].classList.remove('on'); slides[next].classList.add('on');
        dots[at].removeAttribute('aria-current'); dots[next].setAttribute('aria-current', 'true');
        at = next;
    };
    $('[data-prev]', box).addEventListener('click', () => go(at - 1, -1));
    $('[data-next]', box).addEventListener('click', () => go(at + 1, 1));
    dots.forEach((d, i) => d.addEventListener('click', () => go(i)));
    $$('[data-faq]').forEach((a) => a.addEventListener('click', () => go(Number(a.dataset.faq))));
    let from = null;
    box.addEventListener('touchstart', (e) => { from = e.touches[0].clientX; }, { passive: true });
    box.addEventListener('touchend', (e) => { const d = e.changedTouches[0].clientX - from; if (Math.abs(d) > 50) go(at + (d < 0 ? 1 : -1), d < 0 ? 1 : -1); }, { passive: true });
});

/* ---------- the email travels to the sign-up page inside the browser ---------- */
$$('[data-join]').forEach((f) => f.addEventListener('submit', () => {
    const v = $('input', f).value.trim();
    try { if (v) sessionStorage.setItem('iks_email', v); } catch { /* private mode: the person types it again */ }
}));

/* ---------- light that follows the pointer around a picture's edge ---------- */
$$('[data-shine]').forEach((el) => el.addEventListener('pointermove', (e) => {
    const r = el.getBoundingClientRect(), s = $('.pic__shine', el).style;
    s.setProperty('--mx', `${e.clientX - r.left}px`); s.setProperty('--my', `${e.clientY - r.top}px`);
}));

/* ---------- Kick looks at the pointer ---------- */
const kicks = $$('.kick').map((el) => ({ el, x: 0, y: 0 }));
const pointer = { x: innerWidth / 2, y: innerHeight * 0.4, moved: -1e9 };
addEventListener('pointermove', (e) => { pointer.x = e.clientX; pointer.y = e.clientY; pointer.moved = performance.now(); }, { passive: true });
if (!calm) {
    kicks.forEach((k, n) => loop(k.el, (dt, now) => {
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

/* ---------- the moving demo ---------- */
$$('[data-demo]').forEach((demo) => {
    const win = $('.win', demo), panes = $$('.pane', demo), pills = $$('.pill', demo), hand = $('.pointer', demo), playBtn = $('[data-play]', demo);
    const area = $('.panes', demo), menu = $$('[data-menu]', demo);
    const lengths = pills.length ? pills.map((p) => Number(p.dataset.ms)) : [Number(demo.dataset.loop)];

    const scenes = panes.map((pane) => ({
        pane,
        timed: $$('[data-at]', pane).map((el) => ({ el, at: Number(el.dataset.at), to: el.dataset.to ? Number(el.dataset.to) : Infinity })),
        moves: $$('[data-cur]', pane).map((el) => ({ el, at: Number(el.dataset.cur), tap: Number(el.dataset.tap || 0) })).sort((a, b) => a.at - b.at),
        typed: $$('[data-type]', pane).map((el) => {
            const [at, length] = el.dataset.type.split(',').map(Number);
            const nodes = []; const walk = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
            while (walk.nextNode()) nodes.push({ node: walk.currentNode, text: walk.currentNode.data });
            const caret = Object.assign(document.createElement('span'), { className: 'caret' });
            return { el, at, length, nodes, caret, total: nodes.reduce((n, x) => n + x.text.length, 0), shown: -1 };
        }),
        waves: $$('[data-wave]', pane).map((el) => {
            const [at, length] = el.dataset.wave.split(',').map(Number);
            el.innerHTML = '<i></i>'.repeat(44);
            return { bars: $$('i', el), at, length };
        }),
        clocks: $$('[data-clock]', pane).map((el) => { const [at, length, seconds] = el.dataset.clock.split(',').map(Number); return { el, at, length, seconds }; }),
    }));

    let at = 0, t = 0, playing = !calm;

    const type = (x, part) => {
        const n = Math.round(x.total * part);
        if (part === 0 || part === 1) x.caret.remove();
        if (n === x.shown) return;
        x.shown = n;
        let left = n;
        for (const { node, text } of x.nodes) { const take = Math.min(text.length, Math.max(0, left)); if (node.data.length !== take || take < text.length) node.data = text.slice(0, take); left -= take; }
        if (part > 0 && part < 1) { let spot = x.nodes[0], used = 0; for (const y of x.nodes) { spot = y; used += y.text.length; if (used >= n) break; } spot.node.parentNode.insertBefore(x.caret, spot.node.nextSibling); }
    };
    const draw = () => {
        const s = scenes[at];
        s.timed.forEach((x) => x.el.classList.toggle('go', t >= x.at && t < x.to));
        s.typed.forEach((x) => type(x, share(t, x.at, x.length)));
        s.waves.forEach((w) => { const on = t > w.at && t < w.at + w.length; w.bars.forEach((b, i) => { b.style.transform = `scaleY(${on && !calm ? bar(i, w.bars.length, t) : 0.08})`; }); });
        s.clocks.forEach((c) => { const v = clock(share(t, c.at, c.length) * c.seconds); if (c.el.textContent !== v) c.el.textContent = v; });
        const move = s.moves.filter((m) => t >= m.at).pop();
        const box = area.getBoundingClientRect();
        let x = box.width * 0.72, y = box.height * 0.78;
        if (move) { const r = move.el.getBoundingClientRect(); if (r.width) { x = r.left - box.left + Math.min(r.width * 0.6, 120); y = r.top - box.top + r.height * 0.55; } }
        hand.style.transform = `translate(${x.toFixed(1)}px, ${y.toFixed(1)}px)`;
        hand.classList.toggle('tap', !!move && move.tap > 0 && t >= move.tap && t < move.tap + 160);
        if (pills[at]) $('i', pills[at]).style.transform = `scaleX(${Math.min(1, t / lengths[at])})`;
    };
    const go = (i) => {
        if (pills[at]) { pills[at].removeAttribute('aria-current'); $('i', pills[at]).style.transform = 'scaleX(0)'; }
        panes[at].classList.remove('on');
        at = i; t = calm ? lengths[i] - 1 : 0;
        panes[at].classList.add('on');
        const on = panes[at].dataset.menuOn;
        if (on) menu.forEach((m) => m.classList.toggle('on', m.dataset.menu === on));
        const pill = pills[at];
        if (pill) {
            pill.setAttribute('aria-current', 'step');
            const strip = pill.closest('.steps__scroll');
            strip.scrollTo({ left: pill.offsetLeft - (strip.clientWidth - pill.offsetWidth) / 2, behavior: calm ? 'auto' : 'smooth' });
        }
        draw();
    };
    const play = (on) => { playing = on; if (playBtn) press(playBtn, !on); };
    pills.forEach((p, i) => p.addEventListener('click', () => { go(i); if (!calm) play(true); }));
    playBtn?.addEventListener('click', () => play(!playing));

    go(0);
    if (calm) return;
    // hold the first picture until the window is really in view
    let ready = false;
    whenSeen([win], () => setTimeout(() => { ready = true; }, 500), '0px 0px -25% 0px');
    loop(win, (dt) => {
        if (!playing || !ready) return;
        t += dt;
        if (t >= lengths[at]) return go((at + 1) % scenes.length);
        draw();
    });
});

/* ---------- the pixel band: Kick flies after the pointer and lights the squares it passes ---------- */
$$('[data-band]').forEach((band) => {
    const grid = $('.band__grid', band), kick = $('.band__kick', band), W = 25, H = 8;
    const greys = ['transparent', 'transparent', 'transparent', 'rgba(109,40,217,.03)', 'rgba(60,40,110,.05)', 'rgba(60,40,110,.075)', 'rgba(60,40,110,.11)'];
    grid.innerHTML = Array.from({ length: W * H }, () => `<i style="--b:${pick(greys)};--p:${pick(COLOURS)};--o:${pick([1, 1, .7])};--d:${(1 + Math.random() * .3).toFixed(2)}s"></i>`).join('');
    const cells = [...grid.children], me = { x: 0, y: 90, tilt: 0 };
    let lit = [], inside = false, target = { x: 0, y: 90 };
    const paint = () => {
        const g = grid.getBoundingClientRect(), b = band.getBoundingClientRect();
        const cw = g.width / W, ch = g.height / H, cx = (me.x + b.left - g.left) / cw, cy = me.y / ch;
        const now = [];
        for (let y = Math.max(0, Math.floor(cy - 2.6)); y <= Math.min(H - 1, cy + 2.6); y++) for (let x = Math.max(0, Math.floor(cx - 1.4)); x <= Math.min(W - 1, cx + 1.4); x++) {
            const i = y * W + x;
            if ((x * 7 + y * 5) % 3 !== 0) now.push(cells[i]); // leave gaps, so it looks like scattered pixels
        }
        lit.forEach((c) => { if (!now.includes(c)) c.classList.remove('lit'); });
        now.forEach((c) => c.classList.add('lit'));
        lit = now;
    };
    const place = () => { kick.style.transform = `translate(${me.x.toFixed(1)}px, ${me.y.toFixed(1)}px) rotate(${me.tilt.toFixed(1)}deg)`; };
    me.x = band.clientWidth * 0.7; place(); paint();
    if (calm) return;
    band.addEventListener('pointermove', (e) => { const r = band.getBoundingClientRect(); inside = e.pointerType === 'mouse'; target = { x: e.clientX - r.left, y: e.clientY - r.top }; });
    band.addEventListener('pointerleave', () => { inside = false; });
    let since = 0;
    loop(band, (dt, now) => {
        if (!inside) { const w = band.clientWidth; target = { x: w * (0.5 + 0.38 * Math.sin(now / 3400)), y: 90 + 36 * Math.sin(now / 1300) }; }
        const pull = 1 - Math.pow(inside ? 0.01 : 0.12, dt / 1000), dx = (target.x - me.x) * pull;
        me.x += dx; me.y += (target.y - me.y) * pull;
        me.tilt += (Math.max(-28, Math.min(28, (dx / dt) * 60)) - me.tilt) * (1 - Math.pow(0.02, dt / 1000));
        place();
        if ((since += dt) > 60) { since = 0; paint(); }
    });
});

/* ---------- the project board: cards decode one by one, and light up their neighbours ---------- */
$$('[data-board]').forEach((board) => {
    const tiles = $$('.tile', board);
    const visible = () => [...board.children].filter((c) => c.offsetParent !== null);
    if (calm) tiles.forEach((t) => t.classList.add('go'));
    else {
        const titles = tiles.map((t) => { const b = $('[data-decode]', t), text = b.textContent; t.setAttribute('aria-label', `${text}. Open the track.`); return { b, text }; });
        whenSeen([board], () => {
            const order = tiles.map((_, i) => i).sort(() => Math.random() - 0.5);
            order.forEach((i, n) => setTimeout(() => {
                const { b, text } = titles[i], ms = Math.max(420, text.length * 26);
                tiles[i].classList.add('go');
                let last = -1e9;
                runFor(ms, (t) => { if (t - last > 45 || t >= ms) { last = t; b.textContent = decodeAt(text, t / ms); } }, () => { b.textContent = text; });
            }, 90 * n));
        }, '0px 0px -30% 0px');
    }
    const light = (tile, on) => {
        const all = visible(), columns = getComputedStyle(board).gridTemplateColumns.split(' ').length;
        neighbours(all.indexOf(tile), columns, all.length).map((i) => all[i]).filter((c) => !c.classList.contains('tile')).forEach((c) => { if (on) c.style.setProperty('--p', pick(COLOURS)); c.classList.toggle('lit', on); });
    };
    tiles.forEach((t) => { ['pointerenter', 'focus'].forEach((e) => t.addEventListener(e, () => light(t, true))); ['pointerleave', 'blur'].forEach((e) => t.addEventListener(e, () => light(t, false))); });
    // plain squares answer too
    $$('.t1, .t2', board).forEach((c) => { c.addEventListener('pointerenter', () => { c.style.setProperty('--p', pick(COLOURS)); c.classList.add('lit'); }); c.addEventListener('pointerleave', () => c.classList.remove('lit')); });
});
