/* The parts of the portal's script that only think: no page needed, so they can be tested on their own. */
const plain = (s) => String(s ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

/** Every word must be somewhere; words at the start of the title come first. Without words: the pages and actions. */
export function search(items, text, limit = 40) {
    const words = plain(text).split(/\s+/).filter(Boolean);
    if (!words.length) return items.filter((x) => x.g !== 'Lessons');
    const order = [...new Set(items.map((x) => x.g))];
    return items
        .map((x, n) => {
            const t = plain(x.t), all = `${t} ${plain(x.n)}`;
            if (!words.every((w) => all.includes(w))) return null;
            const score = words.reduce((s, w) => s + (t.startsWith(w) ? 4 : t.includes(` ${w}`) ? 3 : t.includes(w) ? 2 : 0), 0);
            return { x, n, score };
        })
        .filter(Boolean)
        .sort((a, b) => order.indexOf(a.x.g) - order.indexOf(b.x.g) || b.score - a.score || a.n - b.n)
        .slice(0, limit).map((r) => r.x);
}

/** "What should I fix first" is a question; "sql" and "my growth" are searches. */
export function isQuestion(text) {
    const t = String(text ?? '').trim();
    return /\?$/.test(t) || (/^(what|why|how|when|where|which|who|can|could|should|do|does|did|is|are|am|will|explain|help|tell|show me|i (don'?t|cannot|can'?t|need|want|am)|i'm)\b/i.test(t) && t.split(/\s+/).length > 2) || t.split(/\s+/).length > 6;
}

const safe = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
/** The title as safe HTML with the typed words marked. */
export function marked(title, text) {
    const words = String(text ?? '').trim().split(/\s+/).filter(Boolean).map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    if (!words.length) return safe(title);
    return String(title).split(new RegExp(`(${words.join('|')})`, 'gi')).map((part, n) => (n % 2 ? `<mark>${safe(part)}</mark>` : safe(part))).join('');
}

/** Text from our own questions as safe HTML: `code` and **strong** the way the lessons write them. */
export const coded = (text) => safe(text ?? '').replace(/`([^`]+)`/g, '<code>$1</code>').replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>');

/** Tasks that are done now and were not at the last look. The first look of the day celebrates nothing. */
export function newlyDone(before, done) {
    let old = null;
    try { old = JSON.parse(before); } catch { /* unreadable: treat as a first look */ }
    return Array.isArray(old) ? done.filter((k) => !old.includes(k)) : [];
}

/** What each kind of task is worth when time is short: moving the lesson forward first, then what keeps memory and people going. */
const WORTH = { learn: 10, peer: 7, practice: 5, talk: 5, review: 4, words: 3, base_camp: 3 };
/**
 * The best use of the minutes a fellow has: whole tasks that fit, chosen by worth. A lesson can be left in the
 * middle, so it also takes what is left over when that is ten minutes or more.
 * @returns {{keys: string[], minutes: number, part: number}} part: minutes for a piece of the lesson, 0 when it fits whole
 */
export function fit(tasks, minutes) {
    const lesson = tasks.find((t) => t.key === 'learn');
    let best = { keys: [], minutes: 0, part: 0, worth: 0 };
    for (let mask = 1; mask < 1 << (tasks.length + 1); mask++) {
        const picked = tasks.filter((_, n) => mask & (1 << n));
        const left = minutes - picked.reduce((s, t) => s + t.minutes, 0);
        if (left < 0) continue;
        const part = lesson && !picked.includes(lesson) && left >= 10 ? Math.min(left, lesson.minutes) : 0;
        const worth = picked.reduce((s, t) => s + (WORTH[t.key] ?? 3), 0) + (part ? 8 : 0);
        if (worth > best.worth) best = { keys: tasks.filter((t) => picked.includes(t) || (part && t === lesson)).map((t) => t.key), minutes: minutes - left + part, part, worth };
    }
    return { keys: best.keys, minutes: best.minutes, part: best.part };
}

/**
 * The way through a lesson while the fellow works: the stages from the server (LessonShape::way) with what is
 * ticked and found by now. A stage without steps or questions keeps what the server said.
 * @param {{key: string, state: string, note: ?string, keys: string[], asks: number}[]} list
 */
export function stages(list, ticked, found = 0) {
    if (list.some((s) => s.state === 'back')) return list; // sent once: what is left is to fix it and send it again
    let now = false;
    return list.map((s) => {
        let done = s.state === 'done', note = s.note;
        if (s.keys.length) {
            const n = s.keys.filter((k) => ticked.includes(k)).length;
            done = n === s.keys.length;
            if (s.key === 'work') note = `${n} of ${s.keys.length}`;
        } else if (s.asks) { done = found >= s.asks; note = `${Math.min(found, s.asks)} of ${s.asks}`; }
        const state = done ? 'done' : now ? 'next' : 'now';
        now = now || !done;
        return { ...s, state, note };
    });
}

/** The step to do now: the first open one after the last tick, or an open one before it. null when all are ticked. */
export function nextStep(steps, ticked) {
    const last = steps.reduce((n, k, i) => (ticked.includes(k) ? i : n), -1);
    return steps.find((k, i) => i > last && !ticked.includes(k)) ?? steps.find((k) => !ticked.includes(k)) ?? null;
}

/** Is a question of the lesson answered? Something is written, and a rating has its number. "I don't know" is an answer. (The same rule: LessonAnswers::done.) */
export const answered = (how, a) => !!String(a?.text ?? '').trim() && (how !== 'rating' || !!a.rate);

/**
 * Text that was typed on this device but never confirmed, next to what the server has: is it the one to keep? Yes when
 * the server still has what it had when the typing began; after a change somewhere else, the longer text wins.
 */
export function whichText(server, mine) {
    if (!mine || (mine.text === server.text && (mine.rate ?? null) === (server.rate ?? null))) return false;
    return mine.from === JSON.stringify(server) || String(mine.text ?? '').length >= server.text.length;
}

/**
 * What the page can tell about a link before it is sent, without opening it. The commonest slips: a page that only
 * works on the fellow's own computer, the whole repository where one commit is asked, the profile instead of the post.
 * @param {string} want commit | repo | post | notebook | page | any
 * @returns {?{ok: boolean, text: string}} null: nothing to say (empty)
 */
export function linkSays(raw, want) {
    const link = String(raw ?? '').trim();
    if (!link) return null;
    let u;
    try { u = new URL(link); } catch { return { ok: false, text: 'That is not a whole link yet. Copy it from the address bar: it starts with https://' }; }
    if (!/^https?:$/.test(u.protocol)) return { ok: false, text: 'That is a file on your own computer. Your reviewer needs a link that starts with https://' };
    const host = u.hostname.replace(/^www\./, ''), path = u.pathname.split('/').filter(Boolean);
    if (/^(localhost|(10|127)\.\d|0\.0\.0\.0|192\.168\.)/.test(host) || (!host.includes('.') && host !== 'localhost')) return { ok: false, text: 'This address works only on your computer. Publish it first, then paste its public link.' };
    const git = host === 'github.com';
    if (want === 'commit') {
        if (!git) return { ok: false, text: 'This lesson asks for a link on GitHub: your commit or pull request.' };
        const [who, repo, what, id] = path;
        if (what === 'commit' && id) return { ok: true, text: `Commit ${id.slice(0, 7)} in ${repo}` };
        if (what === 'pull' && id) return { ok: true, text: `Pull request ${id} in ${repo}` };
        if (repo && what === 'commits') return { ok: false, text: 'This is the list of commits. Press the message of your last commit, then copy that address.' };
        if (repo) return { ok: false, text: 'This opens your whole repository. Press the message of your last commit there, then copy that address.' };
        return { ok: false, text: who ? 'This is your GitHub profile. Open the repository, then your last commit.' : 'Open your repository, then your last commit, and copy that address.' };
    }
    if (want === 'repo') {
        if (!git) return { ok: false, text: 'This lesson asks for a GitHub repository.' };
        return path.length >= 2 ? { ok: true, text: `${path[0]}/${path[1]}` } : { ok: false, text: 'This is your GitHub profile. Open the repository and copy its address.' };
    }
    if (want === 'post') {
        if (host.endsWith('linkedin.com') && path[0] === 'in') return { ok: false, text: 'This is your profile. Open the post itself, press the three dots, then "Copy link to post".' };
        if (host.endsWith('linkedin.com') && path[0] === 'feed' && path.length < 2) return { ok: false, text: 'This is your LinkedIn home page. Open the post itself and copy its link.' };
        return { ok: true, text: `Post on ${host}` };
    }
    if (want === 'page' && git) return { ok: false, text: 'This opens the code. Here, paste the link where people see the result.' };
    if (host === 'colab.research.google.com' || host === 'docs.google.com' || host === 'drive.google.com') return { ok: true, text: 'Check the sharing: "Anyone with the link" must be able to open it.' };
    return { ok: true, text: (path.length ? `${path[path.length - 1].slice(0, 40)} on ` : '') + host };
}

/** Words in a text, as a person would count them. */
export const words = (text) => (String(text ?? '').trim().match(/[\p{L}\p{N}][\p{L}\p{N}'’.,-]*/gu) || []).length;

/** The four parts that make written work easy to follow, each with what belongs in it. */
export const PARTS = [
    ['What I did', 'The steps you took, in plain words. Name the tools.'],
    ['What I found', 'Two or three findings, each with a number and its unit.'],
    ['What it means', 'Who should care, and what they can decide now.'],
    ["What I'd do next", 'One improvement, or one question you would check.'],
];
/** Which of the four parts a text has: a part counts when its heading is there with words of its own after it. */
export function partsIn(text) {
    const t = String(text ?? '').replace(/[’`]/g, "'").toLowerCase();
    const spots = [/what i did/, /what i found/, /what it means/, /what i('d| would) do next/].map((r) => { const m = r.exec(t); return m ? [m.index, m.index + m[0].length] : null; });
    return spots.map((s, n) => {
        if (!s) return 'none';
        const next = Math.min(...spots.filter((x) => x && x[0] > s[0]).map((x) => x[0]), t.length);
        const own = t.slice(s[1], next).replace(PARTS[n][1].toLowerCase(), '');
        return words(own) >= 4 ? 'done' : 'open';
    });
}

/** How long until a day: "tomorrow", "in 3 days". The day comes as 2026-12-24, both days count from midnight here. */
export function waits(date, today) {
    const [y, m, d] = String(date).slice(0, 10).split('-').map(Number);
    const n = Math.round((new Date(y, m - 1, d) - new Date(today.getFullYear(), today.getMonth(), today.getDate())) / 86400000);
    return n <= 0 ? 'today' : n === 1 ? 'tomorrow' : `in ${n} days`;
}

/**
 * Which pathway the answers point to. Every answer names one or more pathways; the most named fits best, and
 * equally named ones are all given. `why` holds the fellow's own answers for the first of them.
 * @param {{question: string, options: {text: string, pathways?: string[], pathway?: string}[]}[]} quiz
 */
export function fitOf(quiz, answers, keys) {
    const scores = Object.fromEntries(keys.map((k) => [k, 0]));
    const said = answers.map((a, i) => (a === null || a === undefined ? null : quiz[i].options[a])).filter(Boolean);
    const names = (o) => o.pathways ?? [o.pathway];
    said.forEach((o) => names(o).forEach((k) => { if (k in scores) scores[k]++; }));
    const top = Math.max(0, ...Object.values(scores)), best = top ? keys.filter((k) => scores[k] === top) : [];
    return { scores, best, why: said.filter((o) => names(o).includes(best[0])).map((o) => o.text) };
}

/** What a run gave back, said so that it can be compared with what the task asks for. */
export function gave(out) {
    if (!out) return '';
    const many = (n, one) => `${n} ${one}${n === 1 ? '' : 's'}`;
    if (out.columns) return out.total ? `Your query gave ${many(out.total, 'row')} with ${many(out.columns.length, 'column')}.` : 'Your query gave no rows.';
    const v = String(out.value ?? '').replace(/\s+/g, ' ').trim();
    return v ? `Your answer is ${v.length > 90 ? `${v.slice(0, 90)}…` : v}.` : '';
}

/** Which of the words were said, whole words only: "bug" is not in "debugging", "commits" counts for "commit". */
export function heard(text, terms) {
    const t = plain(text);
    return terms.filter((x) => { // "committed" and "debugging" double the last letter
        const w = plain(x), end = /[a-z]$/.test(w) ? `(s|es|${w.slice(-1)}?(ed|ing))?` : '';
        return new RegExp(`(^|[^a-z0-9])${w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}${end}($|[^a-z0-9])`).test(t);
    });
}

/** Where somebody should be in the structure after so many seconds, when every step gets the same time. */
export function stepAt(seconds, total, steps) {
    return steps ? Math.min(steps - 1, Math.max(0, Math.floor((seconds / Math.max(1, total)) * steps))) : -1;
}

/** Seconds as a clock: 4:07, or 1:04:07 from an hour on. */
export function clock(s) {
    const n = Math.max(0, Math.floor(s || 0)), two = (x) => String(x).padStart(2, '0');
    return n >= 3600 ? `${Math.floor(n / 3600)}:${two(Math.floor((n % 3600) / 60))}:${two(n % 60)}` : `${Math.floor(n / 60)}:${two(n % 60)}`;
}
/** A long wait in three parts: 2 days 4 hours 10 minutes; on the last day hours, minutes and seconds. */
export function parted(s) {
    const n = Math.max(0, Math.floor(s || 0)), all = [[Math.floor(n / 86400), 'day'], [Math.floor((n % 86400) / 3600), 'hour'], [Math.floor((n % 3600) / 60), 'minute'], [n % 60, 'second']];
    return (n >= 86400 ? all.slice(0, 3) : all.slice(1)).map(([x, unit]) => ({ n: x, unit: x === 1 ? unit : `${unit}s` }));
}

/** Lines as the judge of a round reads them: empty lines and extra spaces do not count. */
const judged = (text) => String(text ?? '').replace(/^\uFEFF/, '').split(/\r\n|\r|\n/).map((l) => l.trim().replace(/\s+/g, ' ')).filter(Boolean);
const number = (x) => /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i.test(x);
/** The same rules as KickstartService::matches on the server. */
function sameLine(want, got, tolerance) {
    const a = want.split(' '), b = got.split(' ');
    return a.length === b.length && a.every((w, i) => {
        const g = b[i];
        if (w === g || (w.toLowerCase() === 'case' && g.toLowerCase() === 'case')) return true;
        if (!number(w) || !number(g)) return false;
        return tolerance > 0 ? Math.abs(w - g) <= tolerance + 1e-9 : /^[+-]?\d+$/.test(w) && /^[+-]?\d+$/.test(g) && BigInt(w.replace('+', '')) === BigInt(g.replace('+', ''));
    });
}
const label = /^(?:case #|q)\d+:/i;

/**
 * A fellow's output beside the sample's: right, or the first line that differs and what is wrong with it.
 * @returns {?{ok: boolean, text: string, line?: number, want?: string, got?: string}} null: nothing to compare yet
 */
export function sampleSays(mine, sample, tolerance = 0) {
    const a = judged(sample), b = judged(mine);
    if (!b.length) return null;
    const n = a.findIndex((l, i) => b[i] === undefined || !sameLine(l, b[i], tolerance));
    if (n < 0 && b.length > a.length) return { ok: false, line: a.length + 1, want: '', got: b[a.length], text: `Line ${a.length + 1} is too much. The judge reads every line, so take out what you print for yourself.` };
    if (n < 0) return { ok: true, text: a.length === 1 ? 'Exactly the sample output.' : `All ${a.length} lines are right.` };
    const want = a[n], got = b[n] ?? '', at = { ok: false, line: n + 1, want, got }, start = label.exec(want)?.[0];
    if (!got) return { ...at, text: `Line ${n + 1} is missing: the sample has ${a.length} lines, yours has ${b.length}.` };
    if (start && !got.toLowerCase().startsWith(start.toLowerCase())) return { ...at, text: `Line ${n + 1} must start with "${start}".` };
    if (/\d[ ,]\d{3}(?!\d)/.test(got) && !/\d[ ,]\d{3}(?!\d)/.test(want)) return { ...at, text: `Line ${n + 1}: write the number without spaces or commas.` };
    if (got.toLowerCase() === want.toLowerCase()) return { ...at, text: `Line ${n + 1}: capitals count. Write it exactly as the task does.` };
    return { ...at, text: `Line ${n + 1} is the first one that differs.` };
}

/** Something odd in an output that can be seen before it is judged, because a wrong try costs minutes. '' when it looks right. */
export function outputSays(text, sample, input = '') {
    const out = judged(text), model = judged(sample), given = judged(input);
    if (!out.length) return 'There is nothing in it yet.';
    if (given.length && given.join('\n') === out.join('\n')) return 'This is the input you downloaded, not what your code printed.';
    const kind = /^(case #|q)1:/i.exec(model[0] ?? '')?.[1];
    if (!kind || !model.every((l, i) => l.toLowerCase().startsWith(`${kind.toLowerCase()}${i + 1}:`))) return '';
    if (model.join('\n') === out.join('\n') && given.length) return 'This is the answer to the sample. Run your code on the file you downloaded.';
    const n = out.findIndex((l, i) => !l.toLowerCase().startsWith(`${kind.toLowerCase()}${i + 1}:`));
    if (n >= 0) return `Line ${n + 1} should start with "${kind}${n + 1}:".`;
    const cases = kind.toLowerCase() === 'q' ? model.length : Number(given[0]);
    if (cases > 0 && out.length !== cases) return kind.toLowerCase() === 'q' ? `The task asks for ${cases} answers, this has ${out.length}.` : `Your input has ${cases} cases, this output has ${out.length}.`;
    return '';
}

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

/** "2027-05" is "May 2027". */
export const monthName = (key) => `${MONTHS[Number(key.slice(5, 7)) - 1]} ${key.slice(0, 4)}`;

/** The month in which `left` lessons are finished at `perWeek` a week. */
export function finishMonth(left, perWeek, from = new Date()) {
    const d = new Date(from.getTime() + Math.ceil((7 * left) / perWeek) * 864e5);
    const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    return { key, label: monthName(key) };
}

/** How many months the second month is after the first; negative when it is before. */
export const monthsApart = (a, b) => (Number(b.slice(0, 4)) - Number(a.slice(0, 4))) * 12 + Number(b.slice(5, 7)) - Number(a.slice(5, 7));

/** What a link to a presentation shows: slides, a recording, the project, or something else. Null when it is no whole link. */
export function proofKind(raw) {
    let u;
    try { u = new URL(String(raw ?? '').trim()); } catch { return null; }
    if (!/^https?:$/.test(u.protocol) || !u.hostname.includes('.')) return null;
    const at = u.hostname.replace(/^www\./, '') + u.pathname;
    if (/^docs\.google\.com\/presentation|canva\.com|slideshare\.net|pitch\.com|gamma\.app|\.pptx?$|\.pdf$/.test(at)) return 'slides';
    if (/youtube\.com|youtu\.be|vimeo\.com|loom\.com|\.(mp4|mov)$/.test(at)) return 'recording';
    if (/^(github|gitlab)\.com|colab\.research\.google\.com|\.vercel\.app|\.netlify\.app|\.github\.io/.test(at)) return 'repository';
    return 'other';
}

/** The address of somebody's own page on GitHub or LinkedIn: a name alone, a missing https:// or one repository too deep are put right with one press. */
export function pageOf(raw, site) {
    const said = String(raw ?? '').trim();
    if (!said) return null;
    const home = { github: ['github.com', 'GitHub'], linkedin: ['linkedin.com', 'LinkedIn'] }[site];
    const whole = /^[a-z][a-z0-9+.-]*:/i.test(said) ? said : `https://${said}`;
    const make = (name) => (site === 'github' ? `github.com/${name}` : `linkedin.com/in/${name}`);
    if (/^@?[\w-]{2,60}$/.test(said)) return { ok: false, text: 'Do you mean', fix: make(said.replace(/^@/, '')) };
    let u;
    try { u = new URL(whole); } catch { return { ok: false, text: `Copy the address of your ${home[1]} page from the address bar.` }; }
    const path = u.pathname.split('/').filter(Boolean);
    if (!(u.hostname === home[0] || u.hostname.endsWith(`.${home[0]}`))) return { ok: false, text: `This is ${u.hostname.replace(/^www\./, '')}, not ${home[1]}.` };
    if (site === 'github') {
        if (!path.length) return { ok: false, text: 'This is the home page of GitHub. Open your own page: it ends with your name.' };
        return path.length > 1 ? { ok: false, text: 'This opens one repository. Your page is', fix: make(path[0]) } : { ok: true, text: `${path[0]} on GitHub` };
    }
    if (path[0] === 'in' && path[1]) return { ok: true, text: `${decodeURIComponent(path[1])} on LinkedIn` };
    return { ok: false, text: 'This is not your own page. On LinkedIn press your photo, then "View profile", and copy that address.' };
}

/** The places of a list of adverts, home first, each with how many there are. */
export function nearest(adverts) {
    const order = ['Cameroon', 'Africa', 'Remote', 'UK', 'US'], count = {};
    adverts.forEach((a) => { count[a.near] = (count[a.near] ?? 0) + 1; });
    return Object.entries(count).map(([name, n]) => ({ name, n })).sort((a, b) => (order.indexOf(a.name) + 1 || 9) - (order.indexOf(b.name) + 1 || 9));
}

/** Why an amount cannot be paid online, or an empty text when it can. The server checks the same (FeeGatewayPayment::amountProblem). */
export function payProblem(n, balance, minimum) {
    const f = (x) => `${Number(x).toLocaleString('en-US')} FCFA`, left = balance - n;
    if (n < minimum) return `The smallest online payment is ${f(minimum)}.`;
    if (n > balance) return `That is more than you owe. The balance is ${f(balance)}.`;
    if (left > 0 && left < minimum) return `That would leave only ${f(left)}, too little to pay online later. Pay the full ${f(balance)}, or at most ${f(balance - minimum)} now.`;
    return '';
}
