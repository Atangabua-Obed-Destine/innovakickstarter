/* What opens inside the bubble. Each view gets the row it belongs to and a small set of helpers (see bubble.js):
   get, post, urls, open, done(text), away(key), seen(key), cheer, draft(key), leave(event, detail), mentor(). It returns { title, body }. */
import { h, icon, said, dots } from './dom.js';
import { chat } from './logic.js';

/** A field that keeps what was written, also when the page changes before it is sent. */
function writing(kit, key, { label, hint = '', start = '', rows = 4 }) {
    const kept = kit.draft(key), area = h('textarea.kb-field', { rows: String(rows), maxlength: '3000', placeholder: hint });
    area.value = kept.get() ?? start;
    const fit = () => { area.style.height = 'auto'; area.style.height = `${Math.min(260, area.scrollHeight + 2)}px`; };
    area.addEventListener('input', () => { kept.set(area.value); fit(); });
    requestAnimationFrame(fit);
    return { box: h('label.kb-label', {}, h('b', {}, label), area), area, fit, text: () => area.value.trim(), forget: () => kept.set(null) };
}

/** A button that waits for the server and says what went wrong right under itself. */
function act(name, run, { main = false, ic = null } = {}) {
    const tells = h('p.kb-tells', { role: 'alert', hidden: true });
    const b = h(`button.kb-b${main ? '.is-main' : ''}`, { type: 'button', onclick: async () => {
        if (b.disabled) return;
        b.disabled = true; b.classList.add('is-busy'); tells.hidden = true;
        try { await run(); } catch (e) { tells.textContent = e.message; tells.hidden = false; }
        b.disabled = false; b.classList.remove('is-busy');
    } }, ic && icon(ic), name);
    return { b, tells };
}
const acts = (...list) => { const all = list.filter(Boolean); return [h('div.kb-acts', {}, all.map((a) => a.b ?? a)), ...all.map((a) => a.tells).filter(Boolean)]; };
const plain = (name, run, main = false) => h(`button.kb-b${main ? '.is-main' : ''}`, { type: 'button', onclick: run }, name);
const link = (name, url, main = false) => h(`a.kb-b${main ? '.is-main' : ''}`, { href: url }, name);
const need = (field, least, words) => { if (field.text().length < least) { field.area.focus(); throw new Error(words); } };
const failed = (e) => h('p.kb-tells', { role: 'alert' }, e.message);

/** First the buttons; one of them opens a field below in their place. */
function unfold(before, after, field) {
    before.hidden = true; after.hidden = false; field.fit(); field.area.focus();
}

/* ---------- For fellows ---------- */

/** A message from the team: read it, or write back. */
export function message(row, kit) {
    const d = row.data, field = writing(kit, row.key, { label: `Write back to ${d.from.split(' ')[0]}`, hint: 'Your answer goes to the team.' });
    const read = act(d.open ? d.open.name : 'I have read this', async () => {
        await kit.post(d.read);
        if (d.open) location.href = d.open.url; else kit.done('The team can see that you read it.');
    }, { main: true });
    const send = act('Send', async () => {
        need(field, 2, 'Write your answer first.');
        await kit.post(kit.urls.help, { question: `Answer to the message "${row.title}":\n\n${field.text()}` });
        await kit.post(d.read); field.forget(); kit.done('Sent. The team answers you here.');
    }, { main: true });
    const after = h('div', { hidden: true }, field.box, acts(send));
    const before = h('div', {}, acts(read, plain('Write back', () => unfold(before, after, field))));
    if (row.write) setTimeout(() => unfold(before, after, field), 50);
    return { title: row.title, body: h('div.kb-view', {}, h('p.kb-by', {}, `${d.from}, ${d.when}`), d.important ? h('p.kb-note', {}, icon('alert'), 'This one is important. Read it to the end.') : null, said(d.body), before, after) };
}

/** The team's answer to a question. */
export function answer(row, kit) {
    const d = row.data, first = d.by.split(' ')[0];
    kit.seen(row.key);
    const field = writing(kit, row.key, { label: 'What is still open?', hint: 'What you tried now, and what you see' });
    const thanks = act('Thank you, that helps', async () => { await kit.post(d.thanks); kit.cheer(); kit.done(`${first} will hear that it helped.`); }, { main: true, ic: 'heart' });
    const send = act('Send', async () => {
        need(field, 5, 'Say in a few words what is still open.');
        await kit.post(kit.urls.help, { question: `I still need help with "${d.question.replace(/\s+/g, ' ').slice(0, 160)}":\n\n${field.text()}`, activity_id: d.activity });
        await kit.away(row.key); field.forget(); kit.done('Sent. The team looks at it again.');
    }, { main: true });
    const after = h('div', { hidden: true }, field.box, acts(send));
    const before = h('div', {}, acts(thanks, plain('I still need help', () => unfold(before, after, field))));
    return { title: 'Your question', body: h('div.kb-view', {}, h('blockquote.kb-ask', {}, d.lesson ? h('small', {}, d.lesson) : null, said(d.question)), h('p.kb-by', {}, `${d.by}, ${d.when}`), h('div.kb-answer', {}, said(d.answer)), before, after) };
}

/** Work that came back with advice. */
export function fix(row, kit) {
    const d = row.data, name = kit.mentor();
    kit.seen(row.key);
    const mentor = name ? plain(`Ask ${name} where to begin`, () => kit.leave('mentor-ask', { message: `My work "${d.title}" came back with this advice: "${(d.notes ?? '').slice(0, 1000)}". What should I do first?` })) : null;
    return { title: 'Make it better', body: h('div.kb-view', {}, h('h3', {}, d.title), h('p.kb-by', {}, [d.by ?? 'The reviewer', d.when].filter(Boolean).join(', ')), h('div.kb-answer', {}, said(d.notes || 'Open your work to see what the reviewer marked.')),
        h('p.kb-low', {}, 'Work that comes back is a normal part of the job. Follow the advice, then send it again.'), acts(link('Open my work', d.open, true), mentor)) };
}

/** Today's review questions, one after the other. */
export function cards(row, kit) {
    const body = h('div.kb-view', {}, dots());
    let list = [], n = 0, right = 0;
    const steps = () => h('div.kb-steps', { role: 'img', 'aria-label': `Question ${Math.min(n + 1, list.length)} of ${list.length}` }, list.map((c, i) => h(`i${c.was === undefined ? (i === n ? '.is-on' : '') : c.was ? '.is-ok' : '.is-no'}`)));
    const end = () => {
        if (right) kit.cheer();
        const go = plain('Go on', () => kit.done(null), true);
        body.replaceChildren(steps(), h('div.kb-end', {}, h('b', {}, `${right} of ${list.length} right`), h('p', {}, right === list.length ? 'All of them. Each one comes back later, before you forget it.' : 'The ones you missed come back soon. That is how they stay in your head.')), h('div.kb-acts', {}, go));
        go.focus({ preventScroll: true });
    };
    const show = () => {
        const c = list[n], tells = h('p.kb-tells', { role: 'alert', hidden: true }), after = h('div', { role: 'status' });
        const options = c.options.map((o, i) => h('button.kb-option', { type: 'button', html: o, onclick: async () => {
            if (options[0].disabled) return;
            options.forEach((b) => { b.disabled = true; }); tells.hidden = true;
            try {
                const d = await kit.post(c.url, { option: i });
                c.was = d.correct; right += d.correct ? 1 : 0;
                options[d.answer_index]?.classList.add('is-ok'); if (!d.correct) options[i].classList.add('is-no');
                const go = plain(n + 1 < list.length ? 'Next question' : 'See how it went', () => { n += 1; if (n < list.length) show(); else end(); }, true);
                after.replaceChildren(h(`p.kb-verdict.${d.correct ? 'is-ok' : 'is-no'}`, {}, icon(d.correct ? 'check' : 'back'), d.correct ? 'Right!' : 'Not this one.'), d.explanation_html ? h('div.kb-why', { html: d.explanation_html }) : '', h('div.kb-acts', {}, go));
                body.querySelector('.kb-steps')?.replaceWith(steps());
                go.focus({ preventScroll: true }); after.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            } catch (e) { tells.textContent = e.message; tells.hidden = false; options.forEach((b) => { b.disabled = false; }); }
        } }));
        body.replaceChildren(steps(), h('div.kb-q', { html: c.question }), h('div.kb-options', {}, options), tells, after);
        body.parentElement?.scrollTo(0, 0);
    };
    kit.get(kit.urls.cards).then((d) => {
        list = d.cards;
        if (list.length) show(); else body.replaceChildren(h('p', {}, 'You answered everything for today. New questions come tomorrow.'), h('div.kb-acts', {}, plain('Go on', () => kit.done(null), true)));
    }).catch((e) => body.replaceChildren(failed(e)));
    return { title: 'Daily review', body };
}

/* ---------- For the team ---------- */

/** Answer a fellow's question. */
export function reply(row, kit) {
    const d = row.data, first = d.name.split(' ')[0], field = writing(kit, d.draft ?? row.key, { label: `Your answer to ${first}`, hint: d.chat ? 'It goes to their WhatsApp at once.' : 'What to try first, in simple words' });
    const send = act('Send the answer', async () => {
        need(field, d.min ?? 5, 'Write your answer first.');
        const r = await kit.post(d.send, { text: field.text() }); field.forget(); kit.done(r.said);
    }, { main: true });
    return { title: d.chat ? `${first} on WhatsApp` : `${first} asks`, body: h('div.kb-view', {}, h('p.kb-by', {}, `${d.name}, ${d.when}`), h('blockquote.kb-ask', {}, d.lesson ? h('small', {}, `About: ${d.lesson}`) : null, said(d.question)), field.box, acts(send, link(d.chat ? 'The whole chat' : `Page of ${first}`, d.open))) };
}

/** Write to one fellow, with words to begin with. */
export function write(row, kit) {
    const body = h('div.kb-view', {}, dots()), { id, back } = row.data;
    kit.get(`${kit.urls.people}/${id}${back ? '?back=1' : ''}`).then((p) => {
        const first = p.name.split(' ')[0], field = writing(kit, `write-${id}`, { label: 'Your message', start: p.draft, rows: 6 });
        const remind = h('input', { type: 'checkbox' });
        const send = (how) => async () => {
            need(field, 10, 'Write a few words first.');
            const text = field.text();
            if (how === 'whatsapp') window.open(chat(p.whatsapp, text), '_blank', 'noopener');
            const r = await kit.post(p.send, { text, how, remind: remind.checked });
            if (back) await kit.away(row.key);
            field.forget(); kit.done(r.said);
        };
        body.replaceChildren(
            h('div.kb-who', {}, h(`span.kb-sign${p.here ? '.is-here' : ''}`, {}, p.sign), h('div', {}, h('b', {}, p.name), h('small', {}, [p.track, p.here ? 'Here now' : p.last].filter(Boolean).join(' · ')))),
            p.why.length ? h('ul.kb-signs', {}, p.why.map((w) => h('li', {}, w))) : '', field.box, h('label.kb-check', {}, remind, h('span', {}, 'Remind me in 3 days')),
            ...acts(act(`Send to ${first}`, send('portal'), { main: true }), p.whatsapp ? act('WhatsApp', send('whatsapp'), { ic: 'phone' }) : null, link(`Page of ${first}`, p.open)),
            h('p.kb-low', {}, `${p.here ? `${first} is here now and sees it within a minute.` : p.notices ? `${first} sees it on the next visit to the portal, and WhatsApp says that there is a message.` : `${first} sees it on the next visit to the portal.`} It is also kept in the notes on their page.`));
        field.fit();
    }).catch((e) => body.replaceChildren(failed(e)));
    return { title: row.data.name ? `Write to ${row.data.name.split(' ')[0]}` : 'Write', body };
}

/** A follow-up that is due. */
export function follow(row, kit) {
    const d = row.data, first = d.name.split(' ')[0], field = writing(kit, row.key, { label: 'What came out of it? (you can leave this empty)', rows: 2 });
    const send = (what) => async () => { const r = await kit.post(d.send, { what, text: field.text() || null }); if (what === 'done') field.forget(); kit.done(r.said); };
    return { title: `Follow up: ${first}`, body: h('div.kb-view', {}, h('p.kb-by', {}, `${d.by ?? 'The team'} wrote on ${d.when}`), h('blockquote.kb-ask', {}, said(d.body)),
        d.active ? h('p.kb-note.is-good', {}, icon('check'), `${first} did something in the portal since then (last: ${d.active}).`) : h('p.kb-note', {}, icon('clock'), `${first} has not done anything in the portal since then.`),
        field.box, acts(act('Done', send('done'), { main: true }), act('In 3 days', send('later')), plain('Write', () => kit.open({ key: `reach:${d.id}`, view: 'write', data: { id: d.id, name: d.name } })), link('Page', d.open))) };
}

/** Find a fellow by a part of the name. */
export function find(row, kit) {
    const start = 'Type a part of the name or the email address.', list = h('ul.kb-people', { role: 'list' }), hint = h('p.kb-low', { role: 'status' }, start);
    let timer = 0, turn = 0;
    const look = async () => {
        const q = box.value.trim(), mine = ++turn;
        if (q.length < 2) { list.replaceChildren(); hint.textContent = start; return; }
        try {
            const d = await kit.get(`${kit.urls.people}?q=${encodeURIComponent(q)}`);
            if (mine !== turn) return; // an older answer that came late
            hint.textContent = d.people.length ? '' : `Nobody is called "${q}".`;
            list.replaceChildren(...d.people.map((p) => h('li', {}, h('button.kb-person', { type: 'button', onclick: () => kit.open({ key: `reach:${p.id}`, view: 'write', data: p }) }, h('span.kb-sign', {}, p.sign), h('span', {}, h('b', {}, p.name), h('small', {}, p.track))))));
        } catch (e) { hint.textContent = e.message; }
    };
    const box = h('input.kb-field', { type: 'search', placeholder: 'Name or email', 'aria-label': 'Name or email', autocomplete: 'off', oninput: () => { clearTimeout(timer); timer = setTimeout(look, 220); } });
    return { title: 'Find a fellow', body: h('div.kb-view', {}, box, hint, list), focus: box };
}
