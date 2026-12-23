/* The curriculum page: one chapter open at a time, and a search or a filter that looks through all of them.
   The address keeps the chapter (#milestone-...), so a link to one opens it. */
export function road() {
    return ({ at, filters }) => ({
        at, only: null, q: '', hits: 1, past: false,

        init() {
            const from = () => { const id = location.hash.replace('#milestone-', ''); if (id && document.getElementById(`milestone-${id}`)) this.at = id; };
            from();
            addEventListener('hashchange', from);
            this.$watch('q', () => this.count());
            this.$watch('only', () => this.count());
            // The chapter you are at is in sight, also in the row of chapters on a phone.
            this.$nextTick(() => { const c = document.getElementById(`to-${this.at}`), rail = c?.parentElement; if (rail && rail.scrollWidth > rail.clientWidth) rail.scrollLeft = c.offsetLeft - rail.clientWidth / 2 + c.offsetWidth / 2; });
        },
        get searching() { return !!this.only || this.q.trim() !== ''; },
        words(li) { const w = this.q.toLowerCase().split(/\s+/).filter(Boolean); return w.every((x) => li.dataset.words.includes(x)); },
        fits(li) { if (!this.searching) return this.past || li.dataset.past === undefined; return (!this.only || filters[this.only].includes(li.dataset.state)) && this.words(li); },
        /** Is this chapter on the page: the chosen one, or every one that has something to show. */
        sees(id) {
            if (!this.searching) return this.at === id;
            return [...document.querySelectorAll(`#milestone-${CSS.escape(id)} .lessons > li`)].some((li) => this.fits(li));
        },
        count() { this.hits = [...document.querySelectorAll('.lessons > li')].filter((li) => this.fits(li)).length; },
        show(key) { this.only = this.only === key ? null : key; if (!key) this.q = ''; },
        open(id) {
            this.at = id;
            history.replaceState(null, '', `#milestone-${id}`);
            this.$nextTick(() => {
                const el = document.getElementById(`milestone-${id}`), top = el.getBoundingClientRect().top;
                if (top < 80 || top > innerHeight * 0.6) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        },
    });
}
