/* The activity bubble: one round button on every page, for fellows and for the team. It asks the server for news while
   somebody looks at the page, tells a new thing once, and lets people act without leaving the page they are on. */
import { rowsOf, fresh, remember, loudest, badge, line as sentence, share, spot, land, wait } from './bubble/logic.js';
import { h, icon, dots } from './bubble/dom.js';
import * as views from './bubble/views.js';

const root = document.getElementById('kb');
if (root) start(JSON.parse(document.getElementById('kb-conf').textContent));

function start(conf) {
    const $ = (s, el = root) => el.querySelector(s);
    const panel = document.getElementById('kb-panel'), button = $('.kb__btn'), num = $('.kb__num'), peek = $('.kb__peek'), aloud = $('[role=status]');
    const head = $('.kb-head', panel), title = $('.kb-title', panel), line = $('.kb-line', panel), body = $('.kb-body', panel), foot = $('.kb-foot', panel), backTo = $('[data-kb-back]', panel), sound = $('[data-kb-sound]', panel);
    const phone = matchMedia('(max-width: 639px)'), calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    // Private windows and full storage: only this page remembers then.
    const store = (box) => ({
        get: (k) => { try { return JSON.parse(window[box].getItem(k)); } catch { return null; } },
        set: (k, v) => { try { if (v === null) window[box].removeItem(k); else window[box].setItem(k, JSON.stringify(v)); } catch { /* not kept */ } },
    });
    const ls = store('localStorage'), ss = store('sessionStorage'), name = `iks-kb-${conf.side}-${conf.me}`;
    let data = null, view = null, fails = 0, timer = 0, busy = false, again = false, moved = Date.now(), asked = 0;

    /* ---------- Talking to the server ---------- */
    async function talk(url, options = {}) {
        let r;
        try { r = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(options.headers ?? {}) } }); } catch { throw new Error('No connection. What you wrote is still here: try again.'); }
        const d = r.redirected ? null : await r.json().catch(() => null);
        if (r.ok && d && d.ok !== false) return d;
        const out = r.redirected || r.status === 419 || r.status === 401;
        const e = new Error(d?.error ?? (d?.errors ? Object.values(d.errors).flat()[0] : out ? 'You were signed out. Load the page again.' : r.status === 429 ? 'That was a lot in a short time. Wait a minute.' : 'That did not work. Try again.'));
        e.closed = out || r.status === 403 || r.status === 404;
        throw e;
    }
    const get = (url) => talk(url), post = (url, sent = {}, quiet = false) => talk(url, { quiet, method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': conf.token }, body: JSON.stringify(sent) });

    const latest = () => talk(conf.urls.news, { quiet: true }); // quiet: the loading line at the top (partials/going) stays away

    /** Nothing may disturb during an interview, a test or a race. */
    const quiet = () => Boolean(document.querySelector('[data-exam]'));
    /** Nobody touched the page for ten minutes: stop asking until somebody does. */
    const watched = () => !document.hidden && Date.now() - moved < 600000;

    async function news() {
        clearTimeout(timer);
        if (busy) { again = true; return; } // something was done while the last answer was on its way: ask once more
        if (quiet() || !watched()) { timer = setTimeout(news, 15000); return; }
        busy = true; asked = Date.now();
        try {
            const d = await latest();
            if (!again) take(d);
            fails = 0;
        } catch (e) {
            fails += 1;
            if (e.closed) { root.hidden = true; if (panel.open && !view) shut(); busy = false; return; } // signed out, or the portal is closed to them
        }
        busy = false;
        if (again) { again = false; news(); return; }
        timer = setTimeout(news, wait(data?.poll ?? 45, fails) * 1000);
    }
    const awake = () => { const slept = !watched(); moved = Date.now(); if (slept) news(); };
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { moved = Date.now(); if (Date.now() - asked > 10000) news(); } });
    ['pointerdown', 'keydown', 'scroll'].forEach((e) => addEventListener(e, awake, { passive: true, capture: true }));
    addEventListener('bubble-news', news); // another part of the page did something that changes the list

    /* ---------- What came ---------- */
    let drawn = '';
    function take(d, kept = false) {
        data = d; root.hidden = quiet();
        const b = badge(d), part = share(d);
        num.hidden = !b; if (b) num.textContent = b.text;
        root.classList.toggle('is-hot', Boolean(d.needs)); root.classList.toggle('has-ring', part !== null); root.classList.toggle('is-whole', part === 1);
        root.style.setProperty('--part', part ?? 0);
        button.setAttribute('aria-label', `${conf.side === 'admin' ? 'What waits for you' : 'What needs you'}. ${sentence(d, conf.side)}`);
        if (!kept) {
            ss.set(name, { at: Date.now(), d });
            const seen = ls.get(`${name}-seen`), rows = rowsOf(d), more = fresh(seen, rows);
            ls.set(`${name}-seen`, remember(seen, rows));
            if (more.length) tell(more);
            else if (d.hello && !ss.get(`${name}-hello`)) hello();
        }
        met();
        if (panel.open && !view && JSON.stringify(d) !== drawn) list();
    }
    const mayTalk = () => !panel.open && !quiet() && !document.querySelector('dialog[open]');
    function tell(more) {
        const r = loudest(more);
        if (!r || !mayTalk()) return;
        hint(r.title, more.length > 1 ? `and ${more.length - 1} more` : r.text, r);
        chime();
        button.classList.remove('is-hop'); button.getBoundingClientRect(); button.classList.add('is-hop');
    }
    /** Once, until they have opened it: what this new button is. */
    function hello() {
        if (!mayTalk()) return;
        ss.set(`${name}-hello`, true);
        if (conf.side === 'admin') hint('Everything that waits for you is in here', 'Answer, write and follow up from any page.'); else hint("I'm Nova, and I'm on every page now", 'Press me to see what needs you, or to ask something.');
    }
    let hintTimer = 0;
    const unhint = () => { peek.hidden = true; clearTimeout(hintTimer); };
    function hint(big, small, row = null) {
        clearTimeout(hintTimer);
        $('b', peek).textContent = big; $('span', peek).textContent = small ?? '';
        peek.onclick = () => { unhint(); show(); if (row?.view && views[row.view]) open(row); };
        peek.hidden = false; aloud.textContent = `${big}. ${small ?? ''}`;
        hintTimer = setTimeout(unhint, 9000);
    }

    /* One soft sound, never repeated; it can be switched off. */
    const mute = () => ls.get(`${name}-mute`) === true;
    function chime() {
        if (mute() || !navigator.userActivation?.hasBeenActive) return;
        try {
            const a = new (window.AudioContext || window.webkitAudioContext)();
            [[660, 0], [880, .13]].forEach(([f, at]) => {
                const o = a.createOscillator(), g = a.createGain(), t = a.currentTime + at;
                o.frequency.value = f; g.gain.setValueAtTime(.0001, t); g.gain.exponentialRampToValueAtTime(.09, t + .02); g.gain.exponentialRampToValueAtTime(.0001, t + .32);
                o.connect(g); g.connect(a.destination); o.start(t); o.stop(t + .34);
            });
            setTimeout(() => a.close(), 900);
        } catch { /* no sound on this device */ }
    }
    const loud = () => { const text = mute() ? 'Sound is off. Turn it on' : 'Sound is on. Turn it off'; sound.classList.toggle('is-off', mute()); sound.setAttribute('aria-label', text); sound.title = text; };
    sound.addEventListener('click', () => { ls.set(`${name}-mute`, !mute()); loud(); chime(); }); loud();

    /* ---------- Open and close ---------- */
    function show() {
        if (panel.open) return;
        unhint(); view = null; list();
        if (phone.matches) { panel.showModal(); document.documentElement.classList.add('kb-lock'); } else panel.show();
        place(); button.setAttribute('aria-expanded', 'true'); title.focus({ preventScroll: true });
        met();
        if (Date.now() - asked > 15000) news();
    }
    /** They have opened it: the greeting is not needed any more. */
    function met() { if (panel.open && data?.hello) { data.hello = false; post(conf.urls.away, { key: 'hello' }, true).catch(() => {}); } }
    function shut(focus = false) { if (panel.open) panel.close(); if (focus) button.focus({ preventScroll: true }); }
    panel.addEventListener('close', () => { button.setAttribute('aria-expanded', 'false'); document.documentElement.classList.remove('kb-lock'); view = null; });
    panel.addEventListener('click', (e) => { if (e.target === panel) shut(); }); // beside the sheet, on a phone
    panel.addEventListener('cancel', (e) => { if (view) { e.preventDefault(); back(); } }); // the back button of a phone
    panel.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (view) back(); else shut(true); } });
    $('[data-kb-shut]', panel).addEventListener('click', () => shut(true));
    document.addEventListener('pointerdown', (e) => { if (panel.open && !phone.matches && !panel.contains(e.target) && !root.contains(e.target)) shut(); });

    /* ---------- The list ---------- */
    function list() {
        const at = body.scrollTop, on = document.activeElement?.closest?.('.kb-body [data-key]')?.dataset.key;
        drawn = JSON.stringify(data);
        title.textContent = conf.hello; line.textContent = data ? sentence(data, conf.side) : ''; backTo.hidden = true; panel.classList.remove('is-view');
        const parts = [];
        if (!data) { body.replaceChildren(dots()); return; } // opened before the first answer came
        if (data.pulse) parts.push(h('p.kb-pulse', {}, data.pulse));
        if (data?.here?.length) parts.push(h('section.kb-here', {}, h('h3', {}, 'Here now'), h('div', {}, data.here.map((p) => h('button.kb-face', { type: 'button', 'aria-label': `Write to ${p.name}`, title: p.name, onclick: () => open({ key: `reach:${p.id}`, view: 'write', data: p }) }, h('span.kb-sign.is-here', {}, p.sign), h('small', {}, p.first))))));
        if (data?.team) parts.push(h('button.kb-team', { type: 'button', onclick: () => leave('ask-human', { activity_id: conf.activity }) }, h('i'), h('span', {}, data.team), icon('right')));
        let first = true;
        (data?.groups ?? []).forEach((g) => {
            const count = g.key === 'today' ? `${data.done} of ${data.total} done` : g.key === 'reach' && data.support > g.rows.length ? `${g.rows.length} of ${data.support}` : g.rows.length > 1 ? String(g.rows.length) : null;
            const rows = g.rows.map((r) => { const el = g.key === 'today' ? task(r) : thing(r, first && g.key === 'now'); if (g.key === 'now') first = false; return el; });
            parts.push(h(`section.kb-g.is-${g.key}`, {}, h('h3', {}, g.name, count ? h('span', {}, count) : null), h('ul', { role: 'list' }, rows)));
        });
        if (!data?.groups?.length) parts.push(h('div.kb-empty', {}, h('b', {}, 'All clear'), h('p', {}, conf.side === 'admin' ? 'I tell you when a fellow needs you.' : 'I tell you when something happens.')));
        body.replaceChildren(...parts); body.scrollTop = at;
        if (on) body.querySelector(`[data-key="${CSS.escape(on)}"] :is(a, button)`)?.focus({ preventScroll: true });
        feet();
    }
    const go = (r) => (r.view === 'clap' ? clap(r) : open(r));
    /** Something with a title, a few words and what to do about it. */
    function thing(r, first) {
        const cls = first ? '.is-main' : '';
        return h(`li.kb-row${r.hot ? '.is-hot' : ''}`, { 'data-key': r.key }, h('span.kb-ic', {}, icon(r.icon)), h('div.kb-t', {}, h('b', {}, r.title), r.since ? h('small.kb-since', {}, r.since) : null, r.text ? h('p', {}, r.text) : null,
            h('div.kb-acts', {}, r.view ? h(`button.kb-b${cls}`, { type: 'button', onclick: () => go(r) }, r.cta) : h(`a.kb-b${cls}`, { href: r.url }, r.cta),
                r.all ? h('a.kb-b', { href: r.all }, 'See all') : null, r.later ? h('button.kb-later', { type: 'button', onclick: () => put(r) }, r.later) : null)));
    }
    /** One line of today's list. */
    function task(r) {
        const inside = [h('span.kb-tick', {}, r.done ? icon('check') : null), h('span.kb-t', {}, h('b', {}, r.title), r.minutes ? h('small', {}, `${r.minutes} minutes`) : null), r.done ? h('span.sr', {}, 'Done') : icon('right')];
        return h(`li.kb-task${r.done ? '.is-done' : ''}`, { 'data-key': r.key }, r.view && !r.done ? h('button', { type: 'button', onclick: () => go(r) }, inside) : h('a', { href: r.url }, inside));
    }
    /** The bottom: ask, search, write. It is made once, so a question somebody is typing stays. */
    let bottom = null;
    function feet() {
        if (!data) return;
        const b = (text, ic, run) => h('button.kb-chip', { type: 'button', onclick: run }, icon(ic), text), a = (text, ic, url) => h('a.kb-chip', { href: url }, icon(ic), text);
        if (!bottom && conf.side === 'admin') bottom = [h('div.kb-chips', {}, b('Find a fellow', 'search', () => open({ key: 'find', view: 'find' })), a('Write to many', 'mail', conf.urls.many), a('Support', 'heart', conf.urls.support))];
        if (!bottom) {
            const box = h('input', { type: 'text', maxlength: '1500', placeholder: `Ask ${data.mentor} anything`, 'aria-label': `Ask ${data.mentor}, the AI mentor`, autocomplete: 'off' });
            const ask = (e) => { e.preventDefault(); const q = box.value.trim(); box.value = ''; leave(q.length > 1 ? 'mentor-ask' : 'mentor-open', { message: q }); };
            bottom = [data.mentor ? h('form.kb-mentor', { onsubmit: ask }, box, h('button', { type: 'submit', 'aria-label': 'Ask' }, icon('arrow'))) : null,
                h('div.kb-chips', {}, data.mentor ? b('Ask a person', 'talk', () => leave('ask-human', { activity_id: conf.activity })) : null, b('Search', 'search', () => { shut(); document.querySelector('[data-find]')?.click(); }), a('All news', 'bell', conf.urls.bell))].filter(Boolean);
        }
        if (foot.firstChild !== bottom[0]) foot.replaceChildren(...bottom);
    }

    /* ---------- One thing opened inside ---------- */
    const kit = {
        get, post, urls: conf.urls, mentor: () => data?.mentor, open, leave, cheer,
        away: (key) => post(conf.urls.away, { key }),
        seen: (key) => { post(conf.urls.seen, { key }, true).catch(() => {}); }, // read in here: the bell need not say it again
        draft: (key) => ({ get: () => ss.get(`${name}-d-${key}`), set: (v) => ss.set(`${name}-d-${key}`, v) }),
        /** Finished: back to the list, with one sentence about what happened. */
        done(text) { const r = view; back(); if (r) drop(r.key); if (text) say(text); news(); },
    };
    function open(r) {
        const made = views[r.view](r, kit);
        $('.kb-confetti', panel)?.fire?.reset(); // the joy was about the row before this one
        view = r; panel.classList.add('is-view'); title.textContent = made.title; line.textContent = ''; backTo.hidden = false; foot.replaceChildren(); $('.kb-says', panel)?.remove();
        body.replaceChildren(made.body); body.scrollTop = 0; (made.focus ?? title).focus({ preventScroll: true });
    }
    function back() { view = null; body.scrollTop = 0; list(); title.focus({ preventScroll: true }); }
    backTo.addEventListener('click', back);
    /** Close, and let another part of the page take over: the mentor's window, or the question to a person. */
    function leave(event, detail = {}) { shut(); setTimeout(() => window.dispatchEvent(new CustomEvent(event, { detail })), 30); }

    /** "Write back" in the window with a message from the team: the same message opens in here, with the field ready. */
    document.addEventListener('click', async (e) => {
        const b = e.target.closest('[data-write-back]');
        if (!b) return;
        const find = () => rowsOf(data).find((r) => r.key === b.dataset.writeBack);
        b.disabled = true;
        if (!find()) { try { take(await latest(), true); } catch { /* the window stays, with its own button */ } }
        b.disabled = false;
        const r = find();
        if (r) { b.closest('dialog')?.close(); show(); open({ ...r, write: true }); }
    });

    let sayTimer = 0;
    function say(text) {
        $('.kb-says', panel)?.remove(); clearTimeout(sayTimer);
        head.after(h('p.kb-says', { role: 'status' }, icon('check'), text)); sayTimer = setTimeout(() => $('.kb-says', panel)?.remove(), 6000);
    }
    /** The row goes at once; the next news says how it really is. */
    function drop(key) {
        const now = (g) => g.rows.map((r) => (r.key === key && g.key === 'today' ? { ...r, done: true } : r)).filter((r) => r.key !== key || g.key === 'today');
        const groups = data.groups.map((g) => ({ ...g, rows: now(g) })).filter((g) => g.rows.length);
        const done = groups.find((g) => g.key === 'today')?.rows.filter((r) => r.done).length ?? data.done;
        take({ ...data, groups, needs: groups.find((g) => g.key === 'now')?.rows.length ?? 0, done, left: data.total - done }, true);
    }
    /** "Tomorrow", "No, thanks", "Nice!" */
    async function put(r) {
        if (r.cheer) cheer();
        drop(r.key); title.focus({ preventScroll: true });
        try { await post(conf.urls.away, { key: r.key, tomorrow: ['Tomorrow', 'Not today', 'Not now'].includes(r.later) }, true); } catch (e) { say(e.message); }
        news();
    }
    /** One tap: well done. The route turns it on and off, so it is pressed again when it went off. */
    async function clap(r) {
        try { const d = await post(r.data.url); if (!d.given) await post(r.data.url); cheer(); drop(r.key); say(`${r.data.name} will see it.`); news(); } catch (e) { say(e.message); }
    }
    function cheer() {
        const k = $('.kick', panel); k?.classList.add('is-happy'); setTimeout(() => k?.classList.remove('is-happy'), 1600);
        if (calm || !window.confetti || conf.side === 'admin') return;
        let sheet = $('.kb-confetti', panel); // on a phone the sheet lies above the page, so its confetti does too
        if (!sheet) { sheet = h('canvas.kb-confetti', { 'aria-hidden': 'true' }); panel.append(sheet); sheet.fire = window.confetti.create(sheet, { resize: true }); }
        sheet.fire({ particleCount: 50, spread: 80, startVelocity: 24, scalar: .75, ticks: 110, origin: { x: .5, y: .35 }, colors: ['#1b5fb4', '#8fb5f0', '#0ea5e9', '#ff9a4d', '#10b981', '#f59e0b'] });
    }

    /* ---------- Where it stands ---------- */
    const size = 58, small = matchMedia('(max-width: 1023px)');
    let where = ls.get('iks-kb-at') ?? { side: 'r', y: null };
    const screen = () => ({ w: document.documentElement.clientWidth, h: innerHeight, size, edge: small.matches ? 10 : 20, top: 64, low: small.matches && conf.side === 'fellow' ? 92 : 20 });
    function place() {
        const s = screen(), at = spot(where, s), left = where.side === 'l';
        root.style.left = `${at.left}px`; root.style.top = `${at.top}px`; root.classList.toggle('is-left', left);
        if (!panel.open || phone.matches) { panel.style.left = panel.style.top = ''; return; }
        // Above the button when there is room, otherwise beside it. (offset*: its size without the opening movement)
        const box = { width: panel.offsetWidth, height: panel.offsetHeight }, above = at.top - 12 - box.height;
        const x = above >= 12 ? (left ? at.left : at.left + size - box.width) : (left ? at.left + size + 12 : at.left - box.width - 12);
        panel.style.left = `${Math.max(12, Math.min(x, s.w - box.width - 12))}px`;
        panel.style.top = `${above >= 12 ? above : Math.max(12, Math.min(at.top + size - box.height, s.h - box.height - 12))}px`;
    }
    addEventListener('resize', place);
    if (window.ResizeObserver) new ResizeObserver(() => { if (panel.open && !phone.matches) place(); }).observe(panel);
    let drag = null, dragged = false;
    button.addEventListener('pointerdown', (e) => { if (e.button) return; const r = root.getBoundingClientRect(); drag = { x: e.clientX, y: e.clientY, dx: e.clientX - r.left, dy: e.clientY - r.top }; dragged = false; button.setPointerCapture(e.pointerId); });
    button.addEventListener('pointermove', (e) => {
        if (!drag || (!dragged && Math.hypot(e.clientX - drag.x, e.clientY - drag.y) < 8)) return;
        if (!dragged) { dragged = true; root.classList.add('is-drag'); unhint(); shut(); }
        root.style.left = `${e.clientX - drag.dx}px`; root.style.top = `${e.clientY - drag.dy}px`;
    });
    const letGo = (e) => {
        if (drag && dragged) { where = land(e.clientX - drag.dx, e.clientY - drag.dy, screen()); ls.set('iks-kb-at', where); root.classList.remove('is-drag'); place(); }
        drag = null;
    };
    button.addEventListener('pointerup', letGo); button.addEventListener('pointercancel', letGo);
    button.addEventListener('click', () => { if (dragged) { dragged = false; return; } if (panel.open) shut(true); else show(); });

    /* The sheet of a phone goes down with the finger. */
    let pull = null;
    head.addEventListener('pointerdown', (e) => { if (phone.matches && !e.target.closest('button')) { pull = e.clientY; head.setPointerCapture(e.pointerId); } });
    head.addEventListener('pointermove', (e) => { if (pull !== null) panel.style.transform = `translateY(${Math.max(0, e.clientY - pull)}px)`; });
    const pulled = (e) => { if (pull === null) return; const far = e.clientY - pull; pull = null; panel.style.transform = ''; if (far > 90) shut(true); };
    head.addEventListener('pointerup', pulled); head.addEventListener('pointercancel', pulled);

    /* What was known on the last page stands there at once; the news follows. */
    const kept = ss.get(name);
    root.hidden = quiet();
    if (kept && Date.now() - kept.at < 600000) take(kept.d, true);
    place(); setTimeout(news, kept ? 400 : 900);
}
