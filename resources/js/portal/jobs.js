/* The Job Market: which skills to look at, real adverts sorted by how well the fellow fits, and reading an advert. */
import { nearest } from './logic.js';

export const jobs = ({ keep }) => (cfg) => ({
    tab: cfg.tab, only: 'all', role: cfg.role, near: 'all', mine: true, rare: false, more: 8, text: cfg.text, busy: false, step: 0,
    init() {
        this.$watch('tab', (t) => { const u = new URL(location); u.searchParams.set('tab', t); u.searchParams.delete('check'); history.replaceState(null, '', u); });
        ['near', 'mine'].forEach((k) => this.$watch(k, () => { this.more = 8; }));
        if (!this.text) this.text = keep.get('iks-advert') ?? '';
        this.$watch('text', (t) => keep.set('iks-advert', t.slice(0, 12000)));
    },
    get places() { return nearest(cfg.fits); },
    get list() { return cfg.fits.filter((a) => (this.near === 'all' || a.near === this.near) && (!this.mine || a.role === this.role)); },
    /** A place without an advert for this job shows the other jobs there. */
    look(name) { this.near = name; if (!this.list.length) this.mine = false; },
    get says() {
        const n = this.text.trim().length;
        return !n ? '' : n < 200 ? 'Paste the whole advert, with what they ask for.' : /require|qualif|skill|experience|must|profil|compétence|exigence/i.test(this.text) ? 'This looks like a whole advert.' : 'I do not see what they ask for. Is that part missing?';
    },
    read() { // the reading takes up to a minute: say what happens meanwhile
        this.busy = true; keep.set('iks-advert', '');
        setInterval(() => { this.step = Math.min(3, this.step + 1); }, 5000);
    },
});
