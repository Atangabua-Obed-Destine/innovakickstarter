/* What a step of a workshop asks for, checked against what is written, and the one hint that helps next.
   The steps are data (database/data/workshops/*.json); nothing here knows a certain workshop. */
import { read, find } from './html.js';

const words = (t) => t.split(/\s+/).filter((w) => /[\p{L}\p{N}]/u.test(w)).length;

/** Why one element does not do yet what the goal asks; null when it does. @param {boolean} anywhere its place on the page does not matter */
function short(goal, el, doc, anywhere) {
    if (!el.closed) return 'open';
    if (goal.words && words(el.text) < goal.words) return 'words';
    if (goal.text && !new RegExp(goal.text, 'iu').test(el.text)) return 'text';
    if (goal.not && new RegExp(goal.not, 'iu').test(el.text)) return 'not';
    for (const [name, want] of Object.entries(goal.attr ?? {})) {
        if (!(name in el.attrs)) return `no ${name}`;
        if (!new RegExp(want, 'iu').test(el.attrs[name])) return name;
    }
    if (goal.after && !anywhere && !find(doc, goal.after).some((x) => x.end <= el.start)) return 'order';
    if (goal.before && !anywhere && !find(doc, goal.before).some((x) => x.start >= el.end)) return 'order';
    if (goal.lands && !doc.els.some((x) => x.attrs.id && `#${x.attrs.id}` === el.attrs.href)) return 'lands';
    if (goal.joined && !find(doc, goal.joined).some((x) => x.attrs.id && x.attrs.id === el.attrs.for)) return 'joined';
    for (const [selector, n] of Object.entries(goal.has ?? {})) if (find(doc, selector).filter((x) => within(x, el)).length < n) return `has ${selector}`;
    return null;
}
const within = (x, el) => x.start > el.start && x.end <= el.end;

/** @returns {{ok: boolean, why: ?string, el: ?Object}} */
export function judge(goal, doc, anywhere = false) {
    const all = find(doc, goal.el);
    if (!all.length) return { ok: false, why: 'none', el: null };
    const left = all.map((el) => ({ el, why: short(goal, el, doc, anywhere) }));
    const good = left.filter((x) => !x.why), bad = left.filter((x) => x.why).pop();
    if (goal.count && all.length !== goal.count) return { ok: false, why: 'count', el: all[all.length - 1] };
    if (good.length >= (goal.min ?? 1)) return { ok: true, why: null, el: good[good.length - 1].el };
    return bad ? { ok: false, why: bad.why, el: bad.el } : { ok: false, why: 'few', el: all[all.length - 1] };
}
export const met = (step, doc) => step.goals.every((g) => judge(g, doc).ok);

/* ---------- Mistakes in the writing itself ---------- */
const t = (tag) => `<${tag}>`, end = (tag) => `</${tag}>`;
const SAYS = {
    unclosed: (f) => `${t(f.tag)} is opened here but never closed. Write ${end(f.tag)} where it ends.`,
    slash: (f) => `A closing tag needs a slash: write ${end(f.tag)} here, not ${t(f.tag)}.`,
    mismatch: (f) => `It opens with ${t(f.tag)} but closes with ${end(f.got)}. Both have to be the same.`,
    stray: (f) => `${end(f.tag)} closes something that was never opened. Is ${t(f.tag)} missing before it, or is this line too much?`,
    crossed: (f) => `${t(f.tag)} is closed after ${end(f.outer)}. What you open last is closed first.`,
    noend: (f) => `The tag \`${f.closing ? '</' : '<'}${f.tag}\` has no \`>\` at its end.`,
    quote: (f) => `The value of ${f.name} needs a quote mark at both ends: ${f.name}="…"`,
    curly: (f) => `These are curly quotes. Code needs the straight ones: ${f.name ? `${f.name}="…"` : '"…"'}`,
    equals: (f) => (f.name ? `Put = between ${f.name} and its value, without spaces: ${f.name}="…"` : `A value in ${t(f.tag)} needs a name and = before it, like src="…"`),
    gap: (f) => `Leave a space after the value of ${f.name}, before the next word.`,
    novalue: (f) => `There is nothing after ${f.name}= . Write its value in quote marks.`,
    twice: (f) => `${f.name} is written twice in the same ${t(f.tag)}. Keep one.`,
    space: (f) => `No space inside the start of a tag: write ${f.closing ? end(f.tag) : t(f.tag)}.`,
    backslash: (f) => `This slash leans the wrong way. A closing tag is ${end(f.tag)}.`,
    void: (f) => `${t(f.tag)} stands alone. It has no closing tag, so take ${end(f.tag)} away.`,
    unknown: (f) => `There is no tag called ${f.closing ? end(f.tag) : t(f.tag)}.${f.like ? ` Did you mean ${f.closing ? end(f.like) : t(f.like)}?` : ''}`,
    inside: (f) => `${t(f.tag)} can't stand inside ${t(f.outer)}. Close it first with ${end(f.outer)}.`,
    home: (f) => ({ li: '<li> belongs inside a list: between <ul> and </ul>.', tr: '<tr> belongs inside a table: between <table> and </table>.', caption: '<caption> belongs inside the table, right after <table>.', option: '<option> belongs inside <select>.' }[f.tag] ?? `${t(f.tag)} belongs inside a row: between <tr> and </tr>.`),
    loose: (f) => (f.tag === 'ul' || f.tag === 'ol' ? 'This text stands loose in the list. Every point of a list goes between <li> and </li>.' : 'This text stands loose in the table. It goes in a cell: <th>…</th> or <td>…</td>.'),
    comment: () => 'This comment is never closed. It ends with -->.',
    lone: () => 'There is a < here without the name of a tag after it.',
};
export const faultSays = (f) => SAYS[f.kind](f);

const WHY = {
    count: (g) => `There should be ${g.count === 1 ? 'only one' : `exactly ${g.count}`} ${t(g.el)} on this page.`,
    few: (g) => `That is right so far. It needs ${g.min} of them.`,
    words: (g) => `Write a little more text in it: ${g.words} words or more.`,
    order: () => 'It is right, but it stands in the wrong place on the page.',
};

/**
 * One look at the code: which goals are reached, and the first thing to put right.
 *
 * @param {Object} step
 * @param {string} code
 * @param {Object[]} before the steps that were done already: what was right there has to stay right
 * @returns {{done: boolean[], ok: boolean, doc: Object, hint: ?{say: string, line: ?number, key: string}}}
 */
export function look(step, code, before = []) {
    const doc = read(code), seen = step.goals.map((g) => judge(g, doc)), done = seen.map((x) => x.ok);
    const n = seen.findIndex((x) => !x.ok), f = doc.faults[0];
    let hint = null;
    if (f) hint = { say: faultSays(f), line: f.line, key: f.kind };
    else if (n >= 0) {
        const g = step.goals[n], { why, el } = seen[n];
        hint = { say: g.hints?.[why] ?? (WHY[why] ?? (() => g.hint))(g) ?? g.hint, line: el?.line ?? null, key: `${n} ${why}` };
    } else {
        for (const s of before) {
            const g = s.goals.find((x) => !judge(x, doc, true).ok);
            if (g) { hint = { say: `This step is right, but something from before is gone: "${g.say}" (${s.name}). Put it back, or press "Start this step again".`, line: null, key: `lost ${s.key}` }; break; }
        }
    }
    return { done, ok: !hint, doc, hint };
}

/** The next step that still has something to do: who writes ahead does not have to do it twice. */
export function next(steps, at, code) {
    const doc = read(code);
    let n = at + 1;
    if (!doc.faults.length) while (n < steps.length && !steps[n].alone && met(steps[n], doc)) n++;
    return n;
}

/**
 * The rounds of a game for this fellow: first the ideas that took them the longest, then others, each time in a new order.
 *
 * @param {Object[]} pool rounds, each with an idea
 * @param {Object<string, number>} hard idea => how often it went wrong
 */
export function rounds(pool, hard, n, random = Math.random) {
    return pool.map((r) => ({ r, w: (hard[r.idea] ? 10 + Math.min(5, hard[r.idea]) : 0) + random() * 4 })).sort((a, b) => b.w - a.w).slice(0, n).map((x) => x.r).sort(() => random() - 0.5);
}

/** Ideas that went wrong twice or more, or were shown. @param {Object<string, {wrong: number, shown: boolean}>} tries by step key */
export function hardIdeas(steps, tries, missed = []) {
    const out = {};
    for (const s of steps) { const x = tries[s.key]; const w = (x?.wrong ?? 0) + (x?.shown ? 2 : 0); if (w >= 2) out[s.idea] = Math.max(out[s.idea] ?? 0, w); }
    for (const idea of missed) out[idea] = (out[idea] ?? 0) + 2;
    return out;
}
