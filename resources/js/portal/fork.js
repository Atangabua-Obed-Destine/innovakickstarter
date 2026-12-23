/* Choosing a pathway: a few questions that move the pathways while you answer, and one open pathway at a time. */
import { fitOf } from './logic.js';

export function fork() {
    return ({ quiz, names, major, minors, stacks, first }) => ({
        quiz, names, answers: quiz.map(() => null), n: 0, asking: false,
        at: major ?? first, choice: major, extras: minors, stack: (major && stacks[major]) || '',

        init() { this.$watch('choice', () => { this.stack = stacks[this.choice] || ''; }); },
        get fit() { return fitOf(this.quiz, this.answers, Object.keys(this.names)); },
        get said() { return this.answers.filter((a) => a !== null).length; },
        get over() { return this.quiz.length > 0 && this.said === this.quiz.length; },
        /** The pathways that fit best: usually one, two when they are equally close. */
        get best() { return this.over ? this.fit.best : []; },
        score(key) { return this.fit.scores[key] ?? 0; },
        begin() { this.answers = this.quiz.map(() => null); this.n = 0; this.asking = true; },
        say(o) {
            this.answers[this.n] = o;
            setTimeout(() => {
                if (this.n < this.quiz.length - 1) { this.n++; return; }
                this.asking = false; this.at = this.best[0];
                this.$nextTick(() => document.getElementById('fits')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
            }, 380);
        },
        open(key) {
            this.at = key;
            if (innerWidth < 900) this.$nextTick(() => document.getElementById(`fork-${key}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        },
        pick(key) { this.choice = key; this.at = key; },
        list(keys) { const t = keys.map((k) => this.names[k]); return t.length > 1 ? `${t.slice(0, -1).join(', ')} and ${t.at(-1)}` : t[0] ?? ''; },
    });
}
