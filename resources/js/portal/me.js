/* The pages about the fellow: the goal month on My growth, the letter, presentations, receipts. */
import { finishMonth, linkSays, monthName, monthsApart, pageOf, payProblem, proofKind } from './logic.js';

const months = (n) => (n === 1 ? '1 month' : `${n} months`);

export const pace = () => ({ left, per, need, goal }) => ({
    n: Math.max(0.5, Math.round((per || need || 2) * 2) / 2),
    max: Math.max(10, Math.ceil(need || 0) + 2, Math.ceil(per) + 2),
    get share() { return (100 * (this.n - 0.5)) / (this.max - 0.5); },
    get end() { return finishMonth(left, this.n); },
    get gap() { return monthsApart(goal, this.end.key); },
    get says() {
        if (this.gap === 0) return 'That is the month you promised yourself.';
        if (this.gap < 0) return `${months(-this.gap)} before your goal of ${monthName(goal)}.`;
        return `${months(this.gap)} after your goal of ${monthName(goal)}.${need && need > this.n ? ` ${need} a week keeps it.` : ''}`;
    },
});

/** The letter from the first day opens once, at the end of the road. */
export const letter = ({ post, cheer }) => ({ url, text }) => ({
    text: text ?? '', busy: false, error: '',
    async open() {
        this.busy = true; this.error = '';
        try {
            const r = await post(url);
            if (!r.ok) throw new Error();
            this.text = (await r.json()).why; cheer(this.$root);
        } catch { this.error = 'It did not open. Check your connection and try again.'; }
        this.busy = false;
    },
});

const MB = 1048576;

/** A big photo of a phone, made small enough for a slow connection. Anything else stays as it is. */
async function lighter(f, side = 2000) {
    if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 1.5 * MB) return f;
    try {
        const img = await createImageBitmap(f, { imageOrientation: 'from-image' }), k = Math.min(1, side / Math.max(img.width, img.height)), c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        const blob = await new Promise((done) => { c.toBlob(done, 'image/jpeg', .88); });
        return blob && blob.size < f.size ? new File([blob], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f;
    } catch { return f; }
}

/** Files the fellow chose, dropped or pasted: a list they can look at, and the real field the form sends. Needs x-ref="files". */
const filesIn = (most = 5, kept = () => 0, mb = 10) => ({
    files: [], over: false, note: '',
    async add(list) {
        this.note = '';
        for (const raw of [...list]) {
            const f = await lighter(raw);
            if (this.files.length + kept(this) >= most) { this.note = most === 1 ? 'One file is enough.' : `${most} files at most.`; break; }
            if (f.size > mb * MB) { this.note = `"${f.name}" is ${(f.size / MB).toFixed(1)} MB. A file can have ${mb} MB at most.`; continue; }
            this.files.push({ f, name: f.name, size: f.size > MB / 10 ? `${(f.size / MB).toFixed(1)} MB` : `${Math.ceil(f.size / 1024)} KB`, see: f.type.startsWith('image/') ? URL.createObjectURL(f) : null });
        }
        this.fill();
    },
    drop(n) { if (this.files[n].see) URL.revokeObjectURL(this.files[n].see); this.files.splice(n, 1); this.note = ''; this.fill(); },
    fill() { const t = new DataTransfer(); this.files.forEach((x) => t.items.add(window.Alpine.raw(x).f)); this.$refs.files.files = t.files; },
    paste(e) { const got = [...(e.clipboardData?.files || [])]; if (got.length) { e.preventDefault(); this.add(got); } },
});

/** Adding a presentation: every link finds its own place, and the button says what is still missing. */
export const shown = () => (cfg) => ({
    ...filesIn(5, (me) => me.old.filter((p) => !me.gone.includes(p)).length), ...cfg, link: '', sending: false,
    begin(words) { this.summary = `${this.summary.trimEnd()}${this.summary.trim() ? '\n' : ''}${words} `; this.$nextTick(() => { const t = this.$refs.what; t.focus(); t.setSelectionRange(t.value.length, t.value.length); }); },
    keep() {
        const said = this.link.trim(), link = /^[a-z][a-z0-9+.-]*:/i.test(said) ? said : `https://${said}`; // a link copied without its https:// is fine
        const kind = proofKind(link);
        if (!kind) { this.note = 'That is not a whole link. Copy it from the address bar of the page.'; return; }
        const place = this.links[kind] ? Object.keys(this.links).find((k) => k === 'other' && !this.links[k]) : kind;
        if (!place) { this.note = 'You have a link of this kind already. Remove it first to use another one.'; return; }
        this.links[place] = link; this.link = ''; this.note = '';
    },
    get missing() {
        const proof = this.files.length || this.old.some((p) => !this.gone.includes(p)) || Object.values(this.links).some(Boolean);
        const list = [!this.title.trim() && 'a title', !this.event.trim() && 'the event', this.summary.trim().length < 50 && 'two sentences about what you showed', !proof && 'a proof'].filter(Boolean);
        return list.length ? `Still missing: ${list.length > 1 ? `${list.slice(0, -1).join(', ')} and ${list.at(-1)}` : list[0]}.` : '';
    },
});

/** My profile: open or closed for employers, the link to share, and which projects stand first. */
export const mypage = ({ post, cheer }) => (cfg) => ({
    open: cfg.open, copied: false, error: '', busy: false,
    async flip() {
        if (this.busy) return;
        this.busy = true; this.error = '';
        const want = !this.open; this.open = want;
        try { const r = await post(cfg.urls.open, { on: want }); if (!r.ok) throw new Error(); if (want) cheer(this.$root.querySelector('.who__face')); } catch { this.open = !want; this.error = 'That did not work. Check your connection and try again.'; }
        this.busy = false;
    },
    async copy() {
        try { await navigator.clipboard.writeText(cfg.address); } catch { window.prompt('Copy this address', cfg.address); return; }
        this.copied = true; setTimeout(() => { this.copied = false; }, 2500);
    },
    async pin(button) {
        const card = button.closest('.work'), was = button.getAttribute('aria-pressed') === 'true';
        button.setAttribute('aria-pressed', String(!was));
        try {
            const r = await post(cfg.urls.pin.replace('__', card.dataset.id)); if (!r.ok) throw new Error();
            const on = (await r.json()).pinned; button.setAttribute('aria-pressed', String(on)); button.dataset.tip = on ? 'Shown first' : 'Show this first';
            const move = () => { const list = this.$refs.works, firsts = [...list.querySelectorAll('[aria-pressed=true]')].map((b) => b.closest('.work')); if (on) list.prepend(card); else (firsts.at(-1) ?? null)?.after(card); };
            if (document.startViewTransition) document.startViewTransition(move); else move();
        } catch { button.setAttribute('aria-pressed', String(was)); this.error = 'That did not work. Check your connection and try again.'; }
    },
});

/** Changing my profile: the card next to it is what employers see, and it changes while you type. */
export const aboutme = () => (cfg) => ({
    d: { ...cfg.data }, can: [...cfg.can], more: '', photo: cfg.photo, note: '', noPhoto: false, sending: false, dirty: false,
    init() {
        this.$watch('d', () => { this.dirty = true; }); this.$watch('can', () => { this.dirty = true; });
        addEventListener('beforeunload', (e) => { if (this.dirty && !this.sending) e.preventDefault(); });
        const at = location.hash.slice(1); // "Do it now" on the profile opens the right field
        if (at) setTimeout(() => { const el = document.getElementById(at); el?.scrollIntoView({ block: 'center' }); el?.focus({ preventScroll: true }); el?.closest('.ask-for')?.classList.add('is-here'); }, 350);
    },
    get ideas() { return [...new Set([...this.can, ...cfg.proved, ...cfg.ideas])]; },
    git() { return pageOf(this.d.github_url, 'github'); },
    linked() { return pageOf(this.d.linkedin_url, 'linkedin'); },
    toggle(x) { this.can = this.can.includes(x) ? this.can.filter((y) => y !== x) : this.can.length < 20 ? [...this.can, x] : this.can; },
    add() { const x = this.more.trim().replace(/\s+/g, ' ').slice(0, 60); if (x && !this.can.some((y) => y.toLowerCase() === x.toLowerCase())) this.toggle(x); this.more = ''; },
    begin(words) { this.d.bio = `${this.d.bio.trimEnd()}${this.d.bio.trim() ? ' ' : ''}${words} `; this.$nextTick(() => { const t = this.$refs.bio; t.focus(); t.setSelectionRange(t.value.length, t.value.length); }); },
    /** The square middle of the photo, 640 points wide: a phone photo of 6 MB becomes one of 80 KB before it is sent. */
    async pick(file) {
        this.note = '';
        if (!file) return;
        try {
            const img = await createImageBitmap(file, { imageOrientation: 'from-image' }), side = Math.min(img.width, img.height);
            if (side < 200) { this.note = 'This photo is very small. Choose a bigger one.'; return; }
            const c = document.createElement('canvas'); c.width = c.height = Math.min(640, side);
            c.getContext('2d').drawImage(img, (img.width - side) / 2, Math.max(0, (img.height - side) * .35), side, side, 0, 0, c.width, c.height); // a face stands above the middle
            const blob = await new Promise((done) => { c.toBlob(done, 'image/jpeg', .86); }), t = new DataTransfer();
            t.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' })); this.$refs.photo.files = t.files;
            if (this.photo?.startsWith('blob:')) URL.revokeObjectURL(this.photo);
            this.photo = URL.createObjectURL(blob); this.noPhoto = false; this.dirty = true;
        } catch { this.$refs.photo.value = ''; this.note = 'This file did not open as a photo. Choose a JPG or PNG.'; }
    },
    drop() { this.photo = null; this.noPhoto = true; this.dirty = true; this.$refs.photo.value = ''; },
    get letters() { return this.d.name.trim().split(/\s+/).slice(0, 2).map((w) => w[0]?.toUpperCase() ?? '').join(''); },
    get start() { return cfg.starts[this.d.availability]; },
    get wrong() { return !this.d.name.trim() ? 'Your name is missing.' : this.git()?.ok === false ? 'Look at your GitHub address.' : this.linked()?.ok === false ? 'Look at your LinkedIn address.' : ''; },
});

const writesOn = (field, key) => function begin(words) {
    this[key] = `${this[key].trimEnd()}${this[key].trim() ? ' ' : ''}${words} `;
    this.$nextTick(() => { const t = this.$refs[field]; t.focus(); t.setSelectionRange(t.value.length, t.value.length); });
};

/** The answer to a task of an employer. What is written stays on this device until it is sent. */
export const answer = ({ keep }) => (cfg) => ({
    url: cfg.url, notes: cfg.notes, sending: false, begin: writesOn('notes', 'notes'),
    init() {
        const at = `iks-brief-${cfg.id}`;
        if (cfg.sent) return keep.set(at, '');
        try { const d = JSON.parse(keep.get(at) || 'null'); if (d && !this.url && !this.notes) { this.url = d.url; this.notes = d.notes; } } catch { /* nothing kept */ }
        const save = () => keep.set(at, JSON.stringify({ url: this.url, notes: this.notes }));
        this.$watch('url', save); this.$watch('notes', save);
    },
    /** "github.com/me/work" is a whole link once https:// stands in front. */
    whole() { const v = this.url.trim(); this.url = v && !/^[a-z]+:/i.test(v) && /^[\w-]+(\.[\w-]+)+/.test(v) ? `https://${v}` : v; },
    get says() { return linkSays(this.url, 'any'); },
    get missing() {
        const n = 80 - this.notes.trim().length;
        if (!this.says?.ok) return this.url.trim() ? 'Check the link.' : 'Add the link to your work.';
        return n > 0 ? 'Write a little more: what you did, and what the company should do.' : '';
    },
});

const fcfa = (n) => `${Number(n).toLocaleString('en-US')} FCFA`;

/** Paying online: all or a part, with what is left afterwards. */
export const paying = () => (cfg) => ({
    amount: cfg.amount, busy: false, fcfa,
    get n() { return Math.floor(Number(this.amount) || 0); },
    get extra() { return Math.ceil(this.n * cfg.percent / 100); },
    get charge() { return this.n + this.extra; },
    get left() { return cfg.balance - this.n; },
    get problem() { return payProblem(this.n, cfg.balance, cfg.minimum); },
    get says() {
        const extra = this.extra ? `You will pay ${fcfa(this.charge)} (${fcfa(this.n)} + ${fcfa(this.extra)} payment commission). ` : '';
        return extra + (this.left > 0 ? `Left to pay after this: ${fcfa(this.left)}.` : 'This pays the whole fee.');
    },
});

/** Telling the team about money that was paid: how much, how, and the picture of the receipt. */
export const receipt = () => (cfg) => ({
    ...filesIn(1, () => 0, 5), ...cfg, sending: false, fcfa,
    one(list) { if (this.files.length) this.drop(0); this.add(list); },
    get missing() {
        if (!(Number(this.amount) >= 1)) return 'Write how much you paid.';
        if (Number(this.amount) > cfg.balance) return `You owe ${fcfa(cfg.balance)}. Check the amount.`;
        if (!this.method) return 'Choose how you paid.';
        return this.files.length ? '' : 'Add the picture of your receipt.';
    },
});
