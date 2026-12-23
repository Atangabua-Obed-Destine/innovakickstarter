/* One lesson while it is worked on: the ticks, the step you are at, the stages at the top, the checks at the end,
   and the lab beside the steps. The page (activity-show) holds the markup; the server keeps every tick. */
import { calm } from '../landing/stage.js';
import { stages, nextStep } from './logic.js';
import { answers } from './answers.js';

const wide = matchMedia('(min-width: 1180px)');
const idOf = (key) => `step-${key.replace(/:/g, '-')}`;

export function lesson({ keep, cheer, token }) {
    return (cfg) => ({
        // An answered question ticks itself. It stays open until the fellow goes on, so nothing folds away while they type.
        ...answers(cfg.answers, { keep, token }, function (k, done) {
            if (done === this.isOn(k)) return;
            this.checked = done ? [...this.checked, k] : this.checked.filter((x) => x !== k);
            if (done && !this.opened.includes(k)) this.opened = [...this.opened, k];
        }),
        cfg, checked: cfg.checked, found: cfg.found, opened: [], error: '', away: false, split: false, inLab: false, queue: {},

        init() {
            this.startAnswers();
            this.opened = [];
            if (cfg.sent) keep.set(`iks-send-${cfg.sent}`, 'null'); // it arrived: the draft on this device is done
            // A lab is worked on beside its steps. The fellow's own choice is remembered.
            this.split = cfg.lab && cfg.doing && wide.matches && keep.get('iks-lab') !== 'below';
            wide.addEventListener('change', () => { if (!wide.matches) this.split = false; });
            const top = document.querySelector('.les__top'), lab = document.querySelector('.les__lab');
            new IntersectionObserver(([e]) => { this.away = !e.isIntersecting; }, { rootMargin: '-90px 0px 0px' }).observe(top);
            if (lab) new IntersectionObserver(([e]) => { this.inLab = e.isIntersecting; }, { rootMargin: '-45% 0px -45%' }).observe(lab);
            // Back with the back button from a page a step sent you to: the result that came in is only on a fresh page.
            if (cfg.tools) addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
            // A link into a folded part opens it first.
            this.$nextTick(() => { if (location.hash.length > 1) this.visit(null, location.hash); });
        },

        /* ---------- where the fellow is ---------- */
        isOn(k) { return this.checked.includes(k); },
        countIn(list) { return list.filter((k) => this.checked.includes(k)).length; },
        get count() { return this.countIn(cfg.keys); },
        get pct() { return cfg.keys.length ? Math.round((100 * this.count) / cfg.keys.length) : 0; },
        get at() { return cfg.canTick && cfg.working ? this.writing || nextStep(cfg.steps, this.checked) : null; },
        /** "step 3", or "Part 2, question 3" where the numbers start again */
        get place() { return cfg.names[this.at] ?? 'the steps'; },
        get stages() { return cfg.working ? stages(cfg.way, this.checked, this.found) : cfg.way; },
        chk(key) {
            const c = cfg.checks.find((x) => x.key === key);
            const of = c.keys.length || c.asks, n = c.keys.length ? this.countIn(c.keys) : Math.min(this.found, c.asks);
            return { done: of ? n === of : c.done, n, of };
        },
        get openAll() { return cfg.checks.filter((c) => !this.chk(c.key).done).length; },
        get openMust() { return cfg.checks.filter((c) => c.must && !this.chk(c.key).done).length; },

        /* ---------- ticking ---------- */
        async toggle(k, el) {
            if (!cfg.canTick) return;
            if (cfg.answers.asks[k]) { if (this.isOn(k) && this.opened.includes(k)) this.fold(k); else this.box(k); return; } // ticked by its answer
            this.writing = '';
            const on = !this.isOn(k), before = this.stages.filter((s) => s.state === 'done').length;
            this.checked = on ? [...this.checked, k] : this.checked.filter((x) => x !== k);
            this.opened = this.opened.filter((x) => x !== k);
            this.error = '';
            if (on) this.praise(before, el);
            // Each tick is sent at once; repeated clicks on the same step wait for their turn.
            this.queue[k] = (this.queue[k] || Promise.resolve()).then(async () => {
                try {
                    // keepalive: the tick is saved even when the fellow leaves the page right away
                    const r = await fetch(cfg.url, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ key: k, done: on }) });
                    if (!r.ok) throw new Error();
                } catch {
                    this.checked = on ? this.checked.filter((x) => x !== k) : [...this.checked, k];
                    this.error = 'That tick was not saved. Check your connection and try again.';
                }
            });
            await this.queue[k];
        },
        praise(before, el) {
            const finished = this.stages.filter((s) => s.state === 'done').length > before;
            if (finished) cheer(el, 80);
            // The next step comes to you when it is out of sight.
            if (this.at) this.$nextTick(() => {
                const next = document.getElementById(idOf(this.at)), r = next?.getBoundingClientRect();
                if (r && (r.top < 120 || r.top > innerHeight - 160)) next.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'center' });
            });
        },
        /* ---------- questions ---------- */
        box(k) {
            const step = document.getElementById(idOf(k));
            if (this.isOn(k) && !this.opened.includes(k)) this.fold(k);
            this.$nextTick(() => step.querySelector('.reply textarea')?.focus());
        },
        next(k, el) {
            const step = el.closest('.step');
            if (!this.isAnswered(k)) {
                this.need = k;
                this.shake(step.querySelector('.reply'));
                if (cfg.answers.asks[k] !== 'rating' || this.ans[k].rate) step.querySelector('.reply textarea').focus();
                return;
            }
            this.keepAnswer(k);
            const before = stages(cfg.way, this.checked.filter((x) => x !== k), this.found).filter((s) => s.state === 'done').length;
            this.opened = this.opened.filter((x) => x !== k);
            this.writing = '';
            this.praise(before, step.querySelector('.step__b'));
            // The next question is ready to write in. A rating starts with a tap on its number.
            if (cfg.answers.asks[this.at] === 'answer') this.$nextTick(() => document.getElementById(idOf(this.at))?.querySelector('.reply textarea')?.focus({ preventScroll: true }));
        },

        fold(k) { this.opened = this.opened.includes(k) ? this.opened.filter((x) => x !== k) : [...this.opened, k]; },

        /* ---------- moving around ---------- */
        go(k) { const el = document.getElementById(idOf(k)); if (el) this.land(el); },
        /** Follow a link inside the page: open what is folded around its target, then go there. */
        visit(e, hash) {
            if (!hash || hash[0] !== '#') return;
            let el = document.getElementById(hash.slice(1));
            if (hash === '#steps' && this.at && this.count) el = document.getElementById(idOf(this.at)) || el;
            if (!el) return;
            e?.preventDefault();
            const step = el.closest('[data-key]');
            if (step && this.isOn(step.dataset.key) && !this.opened.includes(step.dataset.key)) this.fold(step.dataset.key);
            this.land(el);
        },
        land(el) {
            for (let d = el.closest('details'); d; d = d.parentElement?.closest('details')) d.open = true;
            this.$nextTick(() => {
                el.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: el.matches('.step, .self') ? 'center' : 'start' });
                el.classList.remove('is-hit'); el.getBoundingClientRect(); el.classList.add('is-hit');
            });
        },
        shake(el) { el.classList.remove('is-no'); el.getBoundingClientRect(); el.classList.add('is-no'); },

        /* ---------- the lab ---------- */
        side(on) {
            this.split = on && wide.matches;
            keep.set('iks-lab', this.split ? 'beside' : 'below');
            // The terminal measures its own width.
            this.$nextTick(() => { dispatchEvent(new Event('resize')); if (!this.split) document.getElementById('try-it').scrollIntoView({ block: 'start' }); });
        },
        openLab(e) {
            e.preventDefault();
            const lab = document.getElementById('try-it');
            if (this.split) { lab.classList.remove('is-hit'); lab.getBoundingClientRect(); lab.classList.add('is-hit'); } else this.land(lab);
        },
        hopLab() { if (this.inLab) { if (this.at) this.go(this.at); else this.land(document.getElementById('steps')); } else this.land(document.getElementById('try-it')); },
    });
}
