/* The fellow portal's frame: dark or light, menus, quick search, the phone sheet, small tips on things,
   meters that fill when they are seen, and Kick. Pages work without it; it makes them pleasant. */
import { $, $$, calm, whenSeen, watchKicks } from './landing/stage.js';
import { search, marked, newlyDone, fit, isQuestion, coded } from './portal/logic.js';
import { lesson } from './portal/lesson.js';
import { send } from './portal/send.js';
import { road } from './portal/road.js';
import { hi } from './portal/hi.js';
import { firstday } from './portal/first-day.js';
import { fork } from './portal/fork.js';
import { asks, cards, skills } from './portal/ask.js';
import { typer, arena } from './portal/keys.js';
import { labs, challenge, detective } from './portal/practice.js';
import { talk, moment, words, paper, bank } from './portal/speak.js';
import { aboutme, letter, mypage, pace, shown, answer, paying, receipt } from './portal/me.js';
import { askperson } from './portal/people.js';
import { until, round, guide, ticks } from './portal/rounds.js';
import { jobs } from './portal/jobs.js';
import { workshop } from './portal/workshop.js';

const token = $('meta[name=csrf-token]').content;
const post = (url, data = {}) => fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(data) });
const keep = {
    get(k) { try { return localStorage.getItem(k); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch { /* private mode: it is asked again next time */ } },
};
const base = $('link[rel=manifest]')?.href.replace(/app\.webmanifest.*$/, '') ?? '/';

watchKicks();
whenSeen($$('.meter, .dial, [data-seen]'), (el) => el.classList.add('is-seen'), '0px');

/* ---------- Dark, light, or like the device ---------- */
function look(pick, from) {
    const change = () => {
        window.iksLook(pick);
        $$('[data-look-set]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.lookSet === pick)));
    };
    const r = from?.getBoundingClientRect();
    document.documentElement.style.setProperty('--px', `${r ? r.left + r.width / 2 : innerWidth / 2}px`);
    document.documentElement.style.setProperty('--py', `${r ? r.top + r.height / 2 : 0}px`);
    if (document.startViewTransition && !calm) document.startViewTransition(change); else change();
    post(`${base}portal/look`, { look: pick });
}
document.addEventListener('click', (e) => { const b = e.target.closest('[data-look-set]'); if (b) look(b.dataset.lookSet, b); });

/* ---------- Menus in the header: one open at a time ---------- */
const menus = $$('[data-menu]').map((el) => ({ el, button: $('button', el), box: $('.menu__box', el) }));
const shut = (but) => menus.forEach((m) => { if (m !== but && !m.box.hidden) { m.box.hidden = true; m.button.setAttribute('aria-expanded', 'false'); } });
menus.forEach((m) => m.button.addEventListener('click', () => { shut(m); m.box.hidden = !m.box.hidden; m.button.setAttribute('aria-expanded', String(!m.box.hidden)); }));
document.addEventListener('click', (e) => { if (!e.target.closest('[data-menu]')) shut(); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { const open = menus.find((m) => !m.box.hidden); if (open) { shut(); open.button.focus(); } } });

/* ---------- Windows ---------- */
const open = (d) => { if (d && !d.open) { shut(); d.showModal(); } };
$$('[data-open]').forEach((b) => b.addEventListener('click', () => open(document.getElementById(b.dataset.open))));
$$('dialog.win').forEach((d) => {
    if (d.dataset.stay !== undefined) { d.addEventListener('cancel', (e) => e.preventDefault()); return; } // waits for an answer
    d.addEventListener('click', (e) => { if (e.target === d || e.target.closest('[data-close]')) d.close(); });
});

/* ---------- Quick search ---------- */
const find = $('#find');
if (find) {
    const data = JSON.parse($('#find-data').textContent), box = $('input', find), list = $('.find__list', find);
    let items = data.pages, shown = [], at = 0, asked = false;
    const talk = $('.find__talk', find);
    const draw = () => {
        shown = search(items, box.value);
        // A sentence is a question for the mentor; one or two words are a search, with the question as a last resort.
        if (data.ask && box.value.trim().length > 2) {
            const own = { t: box.value.trim(), n: `Ask ${data.ask.name}`, i: 'spark', q: box.value.trim(), g: `Ask ${data.ask.name}` };
            shown = isQuestion(box.value) ? [own, ...shown.filter((x) => !x.q)] : [...shown.filter((x) => !x.q), own];
        }
        at = Math.min(at, Math.max(0, shown.length - 1));
        list.replaceChildren();
        let group = '';
        shown.forEach((x, n) => {
            if (x.g !== group) { group = x.g; const h = document.createElement('h4'); h.textContent = group; list.append(h); }
            const a = document.createElement(x.u ? 'a' : 'button');
            if (x.u) a.href = x.u; else if (x.q) { a.type = 'button'; a.addEventListener('click', () => ask(x.q)); } else { a.type = 'button'; a.dataset.lookSet = x.k; a.addEventListener('click', () => find.close()); }
            a.className = 'row'; a.id = `find-${n}`; a.setAttribute('role', 'option'); a.tabIndex = -1;
            a.innerHTML = `<svg class="i" aria-hidden="true"><use href="#i-${x.i}"/></svg><span style="min-width:0"><span class="block truncate">${marked(x.t, box.value)}</span><small class="truncate"></small></span>`;
            $('small', a).textContent = x.n;
            a.addEventListener('pointermove', () => { if (at !== n) { at = n; mark(false); } });
            list.append(a);
        });
        if (!shown.length) { const p = document.createElement('p'); p.className = 'muted'; p.style.padding = '24px 12px'; p.textContent = `Nothing is called "${box.value}". Try one word of the title.`; list.append(p); }
        mark();
    };
    const mark = (scroll = true) => {
        $$('.row', list).forEach((a, n) => { a.classList.toggle('is-on', n === at); a.setAttribute('aria-selected', String(n === at)); if (n === at && scroll) a.scrollIntoView({ block: 'nearest' }); });
        box.setAttribute('aria-activedescendant', shown.length ? `find-${at}` : '');
    };
    const flip = (on) => { if (talk) talk.hidden = !on; list.hidden = on; };
    const ask = async (q) => {
        const answer = $('.find__a', talk);
        flip(true); $('.find__q', talk).textContent = q; answer.innerHTML = '<span class="dots"><i></i><i></i><i></i></span>';
        try {
            const r = await post(data.ask.url, { message: q, context_type: 'general' }), d = await r.json().catch(() => ({}));
            if (r.ok && d.ok) answer.innerHTML = d.html; // cleaned on the server (LessonMarkdown)
            else answer.textContent = d.error ?? (r.status === 429 ? 'Many questions in one minute. Take a breath and ask again.' : 'That did not work. Try again in a moment.');
        } catch { answer.textContent = 'No connection. Check your internet and ask again.'; }
    };
    if (talk) $('[data-back]', talk).addEventListener('click', () => { flip(false); box.focus(); });
    const show = async () => {
        open(find); flip(false); box.value = ''; at = 0; draw(); box.focus();
        if (asked) return;
        asked = true;
        try { const r = await fetch(data.lessons, { headers: { Accept: 'application/json' } }); if (r.ok) { items = [...data.pages, ...await r.json()]; if (box.value) draw(); } else asked = false; } catch { asked = false; }
    };
    $$('[data-find]').forEach((b) => b.addEventListener('click', show));
    box.addEventListener('input', () => { at = 0; flip(false); draw(); });
    box.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); at = (at + (e.key === 'ArrowDown' ? 1 : -1) + shown.length) % (shown.length || 1); mark(); }
        if (e.key === 'Enter') { e.preventDefault(); $$('.row', list)[at]?.click(); }
    });
    document.addEventListener('keydown', (e) => {
        const typing = e.target.closest?.('input, textarea, select, [contenteditable]');
        if ((e.key.toLowerCase() === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey)) {
            if (document.querySelector('[data-exam]')) return; // not during an interview or a race
            e.preventDefault(); if (find.open) find.close(); else show();
        }
    });
}

/* ---------- Install the app ---------- */
const app = window.iksApp, how = $('#install-how');
if (app && how) {
    const draw = () => $$('[data-app-install]').forEach((b) => { b.hidden = app.installed; });
    $('[data-for-ios]', how).hidden = !app.ios; $('[data-for-rest]', how).hidden = !!app.ios;
    $$('[data-app-install]').forEach((b) => b.addEventListener('click', () => {
        const asked = app.prompt;
        if (!asked) { $('#more')?.close(); open(how); return; }
        app.prompt = null; asked.prompt(); asked.userChoice.then((c) => { if (c.outcome === 'accepted') app.installed = true; app.changed(); });
    }));
    addEventListener('iks-app', draw); draw();
}

/* ---------- Small tips on squares and icons: on hover, on focus, and on tap for touch screens ---------- */
let tip = null, tipFor = null;
const hush = () => { tip?.remove(); tip = tipFor = null; };
const tell = (el) => {
    if (tipFor === el) return;
    hush(); tipFor = el;
    tip = document.createElement('div'); tip.className = 'tip'; tip.setAttribute('role', 'tooltip'); tip.textContent = el.dataset.tip;
    document.body.append(tip);
    const r = el.getBoundingClientRect(), w = tip.offsetWidth / 2 + 8;
    const low = r.top < tip.offsetHeight + 70; // under the header there is no room above
    tip.style.left = `${Math.max(w, Math.min(innerWidth - w, r.left + r.width / 2))}px`;
    tip.style.top = `${low ? r.bottom + tip.offsetHeight + 16 : r.top}px`;
};
document.addEventListener('pointerover', (e) => { const el = e.target.closest?.('[data-tip]'); if (el) tell(el); else if (tip) hush(); });
document.addEventListener('focusin', (e) => { const el = e.target.closest?.('[data-tip]'); if (el && el.matches(':focus-visible')) tell(el); });
document.addEventListener('focusout', hush); addEventListener('scroll', hush, { passive: true, capture: true });

/* ---------- Messages after an action ---------- */
$$('.say').forEach((s) => {
    const go = () => { s.classList.add('is-gone'); setTimeout(() => s.remove(), 300); };
    $('[data-gone]', s).addEventListener('click', go);
    if (Number(s.dataset.stay)) setTimeout(go, Number(s.dataset.stay) * 1000);
});

/* ---------- Claps ---------- */
$$('[data-clap]').forEach((b) => b.addEventListener('click', async () => {
    if (b.disabled) return;
    b.disabled = true;
    try {
        const d = await (await post(b.dataset.clap)).json();
        b.setAttribute('aria-pressed', String(d.given)); $('b', b).textContent = d.count || '';
        b.classList.toggle('pop', d.given);
    } finally { b.disabled = false; }
}));

/* ---------- Kick: click him, and he hops and says something useful ---------- */
const cheer = (el, spread = 70) => {
    if (calm || !window.confetti || !el) return;
    const win = el.closest('dialog[open]'); // a window lies above the page, so its confetti needs a sheet of its own
    let fire = window.confetti, box = { left: 0, top: 0, width: innerWidth, height: innerHeight };
    if (win) {
        let sheet = $('.confetti-in', win);
        if (!sheet) { sheet = document.createElement('canvas'); sheet.className = 'confetti-in'; sheet.setAttribute('aria-hidden', 'true'); win.append(sheet); sheet.fire = window.confetti.create(sheet, { resize: true }); }
        fire = sheet.fire; box = sheet.getBoundingClientRect();
    }
    const r = el.getBoundingClientRect();
    fire({ particleCount: 60, spread, startVelocity: 26, scalar: .8, ticks: 120, colors: ['#7c3aed', '#c4a7ff', '#0ea5e9', '#ff80c8', '#10b981', '#f59e0b'], origin: { x: (r.left + r.width / 2 - box.left) / box.width, y: (r.top + r.height / 2 - box.top) / box.height } });
};
$$('[data-kick-says]').forEach((b) => {
    const lines = JSON.parse(b.dataset.kickSays), body = $('span', b), kick = $('.kick', b);
    let n = 0, bubble = null, timer = 0;
    const say = (text, stay = 7000) => {
        clearTimeout(timer); bubble?.remove();
        bubble = document.createElement('p'); bubble.className = 'bubble'; bubble.setAttribute('role', 'status'); bubble.textContent = text;
        b.parentElement.append(bubble);
        timer = setTimeout(() => { bubble.classList.add('is-gone'); setTimeout(() => bubble?.remove(), 300); }, stay);
    };
    b.say = say;
    b.hop = () => {
        const inner = body.firstElementChild;
        inner.classList.remove('hop'); inner.getBoundingClientRect(); inner.classList.add('hop');
        kick.classList.add('is-happy'); setTimeout(() => kick.classList.remove('is-happy'), 1600);
    };
    b.addEventListener('click', () => { b.hop(); if (lines.length) say(lines[n++ % lines.length]); });
});

/* ---------- Today: what was finished since the last look draws its tick while you watch ---------- */
const today = $('[data-today]');
if (today) {
    const key = `iks-ticks-${today.dataset.today}`, rows = $$('.do', today), kick = $('[data-kick-says]');
    const done = rows.filter((r) => r.classList.contains('is-done')).map((r) => r.dataset.key);
    const fresh = newlyDone(keep.get(key), done);
    keep.set(key, JSON.stringify(done));
    rows.filter((r) => fresh.includes(r.dataset.key)).forEach((r, n) => setTimeout(() => { r.classList.add('is-new'); cheer($('.do__tick', r), 50); }, 700 + n * 450));
    if (fresh.length && kick) setTimeout(() => {
        kick.hop();
        const all = done.length === rows.length;
        kick.say(all ? 'That was the last one. Your day is complete!' : `${fresh.length === 1 ? 'One' : fresh.length} more done. ${rows.length - done.length} to go.`, 6000);
        if (all) { cheer(kick, 120); setTimeout(() => cheer(kick, 160), 350); }
    }, 900 + fresh.length * 450);
}

/* ---------- "I have 15 minutes": Kick picks what fits ---------- */
if (today) {
    const rows = $$('.do:not(.is-done)', today), says = $('[data-today-says]', today), usual = says?.textContent, kick = $('[data-kick-says]');
    const names = { learn: 'your lesson', review: 'the daily review', practice: 'one challenge', talk: 'the talk with your team', words: 'the words', base_camp: 'Base Camp', peer: "your classmate's work" };
    $$('[data-time]', today).forEach((b) => b.addEventListener('click', () => {
        const on = b.getAttribute('aria-pressed') !== 'true';
        $$('[data-time]', today).forEach((x) => x.setAttribute('aria-pressed', String(on && x === b)));
        today.classList.toggle('is-timed', on);
        const plan = on ? fit(rows.map((r) => ({ key: r.dataset.key, minutes: Number(r.dataset.minutes) })), Number(b.dataset.time)) : { keys: [] };
        rows.forEach((r) => { r.classList.toggle('is-pick', plan.keys.includes(r.dataset.key)); r.classList.toggle('is-later', on && !plan.keys.includes(r.dataset.key)); });
        if (!on) { says.textContent = usual; return; }
        const list = plan.keys.map((k) => (k === 'learn' && plan.part ? `about ${Math.floor(plan.part / 5) * 5} minutes of your lesson` : names[k] ?? 'one more task'));
        const text = list.length > 1 ? `${list.slice(0, -1).join(', ')} and ${list.at(-1)}` : list[0] ?? 'one step of your lesson';
        says.textContent = `In ${b.dataset.time} minutes: ${text}`;
        kick?.hop(); kick?.say(`${text[0].toUpperCase()}${text.slice(1)}. The rest can wait.`, 5000);
    }));
}

/* ---------- The window of this visit: the welcome, a guide, or the plan of the day ---------- */
const auto = $('dialog[data-auto]');
if (auto) { open(auto); if (auto.id === 'hi') hi(auto, { post, cheer: (el) => cheer(el, 120) }); }

/* ---------- Good news is celebrated once ---------- */
$$('[data-cheer]').forEach((el) => {
    const key = `iks-cheer-${el.dataset.cheer}`;
    if (keep.get(key)) return;
    keep.set(key, '1'); setTimeout(() => { el.hop?.(); cheer(el, 120); }, 1300);
});

/* ---------- Pages with a component of their own ---------- */
document.addEventListener('alpine:init', () => { window.Alpine.magic('code', () => coded); window.Alpine.data('lesson', lesson({ keep, cheer, token })); window.Alpine.data('send', send({ keep, token })); window.Alpine.data('road', road()); window.Alpine.data('fork', fork());
    window.Alpine.data('asks', asks({ post, cheer: (el) => cheer(el, 120) })); window.Alpine.data('cards', cards({ post })); window.Alpine.data('skills', skills({ post }));
    window.Alpine.data('typer', typer({ post, cheer: (el) => cheer(el, 120) })); window.Alpine.data('arena', arena({ post, cheer: (el) => cheer(el, 120) })); 
    window.Alpine.data('labs', labs({ keep })); window.Alpine.data('challenge', challenge({ keep, post, cheer: (el) => cheer(el, 120) })); window.Alpine.data('detective', detective({ keep, post, cheer: (el) => cheer(el, 120) }));
    window.Alpine.data('lessonTalk', talk({ post, token })); window.Alpine.data('moment', moment({ post, token, cheer: (el) => cheer(el, 120) })); window.Alpine.data('dailywords', words({ post, cheer: (el) => cheer(el, 120) })); window.Alpine.data('paper', paper()); window.Alpine.data('bank', bank({ keep }));
    window.Alpine.data('askperson', askperson({ open }));
    window.Alpine.data('jobs', jobs({ keep })); window.Alpine.data('answer', answer({ keep })); window.Alpine.data('paying', paying()); window.Alpine.data('receipt', receipt()); window.Alpine.data('mypage', mypage({ post, cheer: (el) => cheer(el, 120) })); window.Alpine.data('aboutme', aboutme()); window.Alpine.data('pace', pace()); window.Alpine.data('shown', shown()); window.Alpine.data('letter', letter({ post, cheer: (el) => cheer(el, 120) }));
    window.Alpine.data('until', until()); window.Alpine.data('round', round({ keep, cheer: (el) => cheer(el, 120) })); window.Alpine.data('guide', guide()); window.Alpine.data('ticks', ticks({ keep })); window.Alpine.data('workshop', workshop({ keep, token, cheer: (el) => cheer(el, 120) }));
    window.Alpine.data('firstday', firstday({ token, calm, cheer: (el) => cheer(el, 120) })); });

export { post, keep, cheer, open };

/* ---------- Code in lesson text can be copied ---------- */
$$('.lesson-md pre').forEach((pre) => {
    const box = document.createElement('div'), b = document.createElement('button');
    box.className = 'codebox'; b.type = 'button'; b.className = 'code-copy'; b.textContent = 'Copy';
    pre.replaceWith(box); box.append(pre, b);
    b.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(pre.innerText); b.textContent = 'Copied'; } catch { b.textContent = 'Press Ctrl + C'; getSelection().selectAllChildren(pre); }
        setTimeout(() => { b.textContent = 'Copy'; }, 1600);
    });
});
