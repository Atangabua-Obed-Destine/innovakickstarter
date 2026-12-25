/* The front door: small helps while typing, the application steps, and Kick, who follows what you write
   and shuts his eyes when it is a password. Sign-in, sign-up and passwords also work without this script. */
import { $, $$, calm, whenSeen, watchKicks, lookAt } from './landing/stage.js';
import { lengthFields, payload } from './door/answers.js';

whenSeen($$('[data-in]'), (el) => el.classList.add('in'), '0px');
watchKicks();
if (calm) $('.stem')?.pauseAnimations(); // the atom moves by SMIL, which no stylesheet can stop

/* ---------- An email typed on the landing page is waiting in this browser: put it in, once ---------- */
try {
    const along = location.hash.startsWith('#email=') ? decodeURIComponent(location.hash.slice(7)) : ''; // from the landing page at its own address
    if (along) history.replaceState(null, '', location.pathname + location.search);
    const saved = along || sessionStorage.getItem('iks_email'), box = $('form[action$="/register"] [name=email]');
    if (box) { if (saved && !box.value) box.value = saved; sessionStorage.removeItem('iks_email'); }
} catch { /* private mode: the person types it again */ }

/* ---------- Kick ---------- */
const kick = $('.perched .kick'), perched = $('.perched');
const react = (name, on = true) => {
    if (!perched) return;
    perched.classList.remove(name); perched.getBoundingClientRect(); perched.classList.toggle(name, on);
};
if (kick) {
    const pen = document.createElement('canvas').getContext('2d');
    const follow = (box) => {
        const r = box.getBoundingClientRect();
        pen.font = getComputedStyle(box).font;
        lookAt(r.left + 14 + Math.min(r.width - 28, pen.measureText(box.value.slice(0, 60)).width), r.top + r.height / 2);
    };
    const shy = () => {
        const box = document.activeElement, secret = box?.name === 'password';
        kick.classList.toggle('is-shy', secret);
        kick.classList.toggle('is-peek', secret && box.type === 'text');
        if (box?.matches?.('input:not([type=checkbox]), textarea')) follow(box);
    };
    document.addEventListener('focusin', shy);
    document.addEventListener('focusout', () => setTimeout(shy));
    document.addEventListener('input', shy);
    if ($('.perched .err:not([hidden])')) setTimeout(() => react('is-no'), calm ? 0 : 1900);
}
$('[aria-invalid=true]')?.focus();

/* ---------- Show / hide a password ---------- */
$$('[data-eye]').forEach((b) => b.addEventListener('click', () => {
    const box = document.getElementById(b.dataset.eye), show = box.type === 'password';
    box.type = show ? 'text' : 'password';
    b.textContent = show ? 'Hide' : 'Show';
    b.setAttribute('aria-pressed', String(show));
    box.focus();
}));

/* ---------- "8 characters or more" turns green when it is true ---------- */
$$('[data-long]').forEach((tip) => {
    const box = $('input, textarea', tip.closest('.field')), least = Number(tip.dataset.long), text = tip.textContent;
    const check = () => {
        const left = least - [...box.value.trim()].length;
        tip.classList.toggle('is-ok', left <= 0);
        if (least > 20) tip.textContent = left > 0 && left < least ? `${left} more ${left === 1 ? 'character' : 'characters'}` : (left <= 0 ? 'Long enough' : text);
    };
    box.addEventListener('input', check); check();
});

/* ---------- An error goes away as soon as the answer changes ---------- */
const problem = (form, name, text) => {
    const line = $(`[data-err="${name}"]`, form); if (!line) return false;
    line.textContent = text || ''; line.hidden = !text;
    $$(`[name="${name}"], [name="${name}[]"]`, form).forEach((el) => { if (text) el.setAttribute('aria-invalid', 'true'); else el.removeAttribute('aria-invalid'); });
    return true;
};
document.addEventListener('input', (e) => {
    const form = e.target.form; if (!form || !e.target.name) return;
    problem(form, e.target.name.replace('[]', ''), '');
});

/* ---------- Normal forms: one press is enough ---------- */
const busy = (button, text) => { button.dataset.text ||= button.textContent; button.disabled = !!text; button.classList.toggle('is-busy', !!text); button.textContent = text || button.dataset.text; };
$$('form[data-send]').forEach((f) => f.addEventListener('submit', () => {
    const b = $('button[type=submit]', f);
    react('is-yes');
    setTimeout(() => busy(b, f.dataset.send)); // after the browser has read the form
}));
addEventListener('pageshow', (e) => { if (e.persisted) { $$('form[data-send] .is-busy').forEach((b) => busy(b)); react('is-yes', false); } });

/* ---------- Copy ---------- */
$$('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
    const text = b.textContent;
    try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'Copied'; } catch { b.textContent = b.dataset.copy; }
    setTimeout(() => { b.textContent = text; }, 2500);
}));

/* ---------- Sign-in inside the installed app ---------- */
if ($('[data-stale]')) {
    if (window.iksApp?.installed) $('[data-remember]').checked = true;
    // An app left open for hours keeps an old security token; take a fresh page when it comes back.
    let away = 0;
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) away = Date.now(); else if (away && Date.now() - away > 3600000) location.reload();
    });
}
{
    const card = $('#install-card'), app = window.iksApp, KEY = 'iks-install-later';
    if (card && app) {
        const button = $('[data-install]', card);
        const later = () => { try { return Date.now() < Number(localStorage.getItem(KEY) || 0); } catch { return false; } };
        const hide = () => { try { localStorage.setItem(KEY, String(Date.now() + 30 * 86400000)); } catch { /* fine */ } card.hidden = true; };
        const draw = () => {
            button.hidden = !app.prompt;
            $('[data-ios-steps]', card).hidden = !app.ios || !!app.prompt;
            card.hidden = app.installed || later() || !(app.prompt || app.ios);
        };
        $('[data-later]', card).addEventListener('click', hide);
        button.addEventListener('click', () => {
            const asked = app.prompt; if (!asked) return;
            app.prompt = null; // the browser lets each event be used once
            asked.prompt();
            asked.userChoice.then((c) => { if (c.outcome === 'accepted') app.installed = true; else hide(); app.changed(); });
        });
        addEventListener('iks-app', draw); draw();
    }
}

/* ---------- The menu under the name closes when you click elsewhere ---------- */
{
    const me = $('.me');
    if (me) {
        document.addEventListener('click', (e) => { if (!me.contains(e.target)) me.open = false; });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && me.open) { me.open = false; $('summary', me).focus(); } });
    }
}

/* ---------- Skills: tap the ones you have, or write your own ---------- */
$$('[data-skills]').forEach((box) => {
    const list = $('[data-ideas]', box), text = $('#f-skill', box);
    const add = () => {
        const name = text.value.replace(/[,;]/g, ' ').replace(/\s+/g, ' ').trim(); text.value = '';
        if (!name) return;
        const same = $$('input', list).find((i) => i.value.toLowerCase() === name.toLowerCase());
        if (same) same.checked = true;
        else {
            const chip = document.createElement('label'), tick = document.createElement('input'), word = document.createElement('span');
            chip.className = 'chip'; tick.type = 'checkbox'; tick.name = 'skills[]'; tick.value = name; tick.checked = true; word.textContent = name;
            chip.append(tick, word); list.append(chip);
        }
        problem(box.closest('form'), 'skills', '');
    };
    $('[data-add]', box).addEventListener('click', () => { add(); text.focus(); });
    text.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); add(); } });
    box.closest('form').addEventListener('submit', add);
});

/* ---------- The application, step by step ---------- */
const apply = $('[data-apply]');
if (apply) {
    const forms = $$('.step', apply), order = forms.map((f) => f.dataset.key), road = $$('[data-road] li', apply), banner = $('[data-problem]', apply);
    const editing = 'editing' in apply.dataset, home = apply.dataset.home;
    let at = order.indexOf(apply.dataset.step);
    if (!history.state?.step) history.replaceState({ step: at }, '');

    const say = (text) => { banner.textContent = text || ''; banner.hidden = !text; if (text) banner.scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' }); };
    const show = (i, keep = false) => {
        if (i < 0 || i >= forms.length) return;
        const way = i >= at ? 1 : -1;
        forms.forEach((f, n) => { f.hidden = n !== i; f.classList.remove('is-in'); });
        forms[i].style.setProperty('--way', way); forms[i].getBoundingClientRect(); forms[i].classList.add('is-in');
        road.forEach((li, n) => { li.className = n < i ? 'is-done' : (n === i ? 'is-now' : ''); if (n === i) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current'); });
        at = i; say('');
        if (!keep) history.pushState({ step: i }, '');
        scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' });
        const title = $('h1', forms[i]); title.tabIndex = -1; title.style.outline = 'none'; title.focus({ preventScroll: true });
    };
    // The phone's back button goes to the step before, not out of the application.
    addEventListener('popstate', (e) => { if (e.state && Number.isInteger(e.state.step) && !editing) show(e.state.step, true); });
    $$('[data-back]', apply).forEach((b) => b.addEventListener('click', () => show(at - 1)));

    /* Questions that depend on how they join */
    const setType = (type) => { apply.dataset.type = type; $$('[data-for]', apply).forEach((el) => { el.hidden = el.dataset.for !== type; }); };
    setType(apply.dataset.type);
    const details = forms[order.indexOf('details')], dates = $('[data-dates]', details);
    const setDates = () => { dates.hidden = $('[name=length]:checked', details)?.value !== 'custom'; };
    $$('[name=length]', details).forEach((r) => r.addEventListener('change', () => { setDates(); problem(details, 'predefined_duration_months', ''); }));
    setDates();

    /* The letter */
    const file = $('[name=internship_letter]', details), drop = $('[data-drop]', details), name = $('[data-file]', details);
    file.addEventListener('change', () => {
        const f = file.files[0];
        if (f && f.size > 5 * 1024 * 1024) { file.value = ''; problem(details, 'internship_letter', 'This file is bigger than 5 MB. Take a smaller photo or a PDF.'); drop.classList.remove('is-full'); name.textContent = name.dataset.empty; return; }
        drop.classList.toggle('is-full', !!f); name.textContent = f ? f.name : name.dataset.empty;
    });
    ['dragenter', 'dragover'].forEach((e) => drop.addEventListener(e, () => drop.classList.add('is-over')));
    ['dragleave', 'drop'].forEach((e) => drop.addEventListener(e, () => drop.classList.remove('is-over')));

    /* Goals: "which one matters most" only offers what was chosen, and "still exploring" stands alone */
    const goals = forms[order.indexOf('goals')], first = $('[data-first]', goals), explore = $('[name=exploring]', goals), picks = $$('[name="goals[]"]', goals);
    const setGoals = () => {
        const on = picks.filter((i) => i.checked).map((i) => i.value);
        first.hidden = on.length < 2;
        $$('[name=primary_goal]', first).forEach((r) => { const ok = on.includes(r.value); r.closest('.chip').hidden = !ok; if (!ok) r.checked = false; });
    };
    picks.forEach((i) => i.addEventListener('change', () => { if (i.checked) explore.checked = false; problem(goals, 'goals', ''); setGoals(); }));
    explore.addEventListener('change', () => { if (explore.checked) picks.forEach((i) => { i.checked = false; }); problem(goals, 'goals', ''); setGoals(); });
    setGoals();

    /* Saving a step */
    const post = async (url, body) => {
        let r;
        try { r = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name=csrf-token]').content } }); }
        catch { throw { message: 'No connection. Your answers are still here: check your internet and press the button again.' }; }
        if (r.status === 419 || r.status === 401) { throw { message: 'This page was open for a long time, so it needs a refresh. Your earlier steps are saved.', refresh: true }; }
        if (r.status === 413) throw { errors: { internship_letter: ['This file is too big. Take a smaller photo or a PDF.'] } };
        const data = await r.json().catch(() => ({ message: 'Something went wrong on our side. Please try again in a minute.' }));
        if (!r.ok) throw data;
        return data;
    };
    forms.forEach((f, i) => f.addEventListener('submit', async (e) => {
        e.preventDefault();
        const button = $('button[type=submit]', f); if (button.disabled) return;
        say(''); $$('[data-err]', f).forEach((l) => problem(f, l.dataset.err, ''));
        const body = payload(new FormData(f), f.dataset.key, apply.dataset.type);
        busy(button, 'Saving…');
        try {
            await post(f.action, body);
            if (f.dataset.key === 'type') setType(body.get('fellow_type'));
            if (editing && f.dataset.key === 'details') { location.href = home; return; }
            const last = $('[data-finish]', f);
            if (last) { location.href = (await post(last.dataset.finish, new FormData())).redirect; return; }
            busy(button); show(i + 1);
        } catch (err) {
            busy(button);
            const shown = Object.entries(err.errors || {}).filter(([key, [text]]) => problem(f, lengthFields(key), text));
            if (!shown.length) say(err.message || Object.values(err.errors || {})[0]?.[0] || 'Something went wrong. Please try again.');
            else ($('[aria-invalid=true]:not([type=radio], [type=checkbox])', f) || $('.err:not([hidden])', f)).scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' });
            $('[aria-invalid=true]:not([type=radio], [type=checkbox], [type=file])', f)?.focus({ preventScroll: true });
            if (err.refresh) setTimeout(() => location.reload(), 3500);
        }
    }));
}
