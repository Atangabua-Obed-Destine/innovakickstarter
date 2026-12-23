/* The first day: nine scenes, one at a time. What was looked at counts only in this visit; a finished scene is kept on the server. */
const DAYS = [['mon', 'Mon'], ['tue', 'Tue'], ['wed', 'Wed'], ['thu', 'Thu'], ['fri', 'Fri'], ['sat', 'Sat'], ['sun', 'Sun']].map(([k, l]) => ({ k, l }));

export function firstday({ token, cheer, calm }) {
    const post = (url, data = {}) => fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(data) });
    return (cfg) => ({
        ...cfg, step: cfg.sections[0], busy: false, days: DAYS,
        read: cfg.done.includes('welcome') ? cfg.bubbles : 1, writing: false,
        at: { day: 0, ladder: Math.max(0, cfg.ladder.length - 1), skills: 0 }, seen: { day: [], ladder: [], skills: [], groups: [] }, group: cfg.groups[0],
        mythIndex: 0, mythAnswer: null, mythLog: [], answers: {}, results: {}, quizError: '', queue: [...cfg.quiz],
        form: { ...cfg.defaults, study_days: [...cfg.defaults.study_days] }, commitError: '', saved: false, letterText: '', minMonth: new Date().toISOString().slice(0, 7),

        init() {
            const open = this.sections.find((s) => !this.done.includes(s));
            this.step = this.completed ? this.sections[0] : open ?? this.sections.at(-1);
            this.arrive();
        },
        isDone(s) { return this.done.includes(s); },
        doneCount() { return this.sections.filter((s) => this.isDone(s)).length; },
        canVisit(s) { const i = this.sections.indexOf(s); return this.completed || this.sections.slice(0, i).every((x) => this.isDone(x)); },
        /** What is open when a scene starts counts as looked at. */
        arrive() {
            if (this.step === 'day') this.look('day', this.at.day);
            if (this.step === 'ladder') this.look('ladder', this.at.ladder);
            if (this.step === 'skills') this.look('skills', this.at.skills);
            if (this.step === 'toolkit') this.look('groups', this.group);
        },
        go(s) {
            if (!this.canVisit(s)) return;
            this.step = s; this.arrive();
            this.$nextTick(() => {
                const scene = [...this.$refs.stage.children].find((x) => x.offsetParent && x.classList.contains('scene'));
                scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' });
                scene?.querySelector('h1, h2')?.focus({ preventScroll: true });
            });
        },
        next() {
            const s = this.step, i = this.sections.indexOf(s);
            if (!this.isDone(s)) { this.done.push(s); if (s !== 'quiz' && s !== 'commit') post(this.urls.section, { section: s }).catch(() => {}); }
            if (i + 1 < this.sections.length) this.go(this.sections[i + 1]);
        },
        back() { const i = this.sections.indexOf(this.step); if (i > 0) this.go(this.sections[i - 1]); },
        look(what, i) { if (what !== 'groups') this.at[what] = i; if (!this.seen[what].includes(i)) this.seen[what].push(i); },
        /** The main button opens what was not looked at yet, so nobody has to guess what is still missing. */
        another(what) {
            const all = what === 'groups' ? this.groups : [...this[what].keys()]; if (what === 'ladder') all.reverse();
            const n = all.find((k) => !this.seen[what].includes(k)); if (n === undefined) return;
            if (what === 'groups') this.group = n;
            this.look(what, n);
            this.$nextTick(() => {
                const scene = [...this.$refs.stage.children].find((x) => x.offsetParent && x.classList.contains('scene')), how = calm ? 'auto' : 'smooth';
                scene?.querySelectorAll('.tabs-in .is-on').forEach((x) => { const row = x.parentElement; row.scrollTo({ left: x.offsetLeft - row.offsetLeft - (row.clientWidth - x.offsetWidth) / 2, behavior: how }); });
                if (scene && scene.getBoundingClientRect().top < 0) scene.scrollIntoView({ behavior: how, block: 'start' });
            });
        },
        /** Arrow keys walk through the day; M and F answer. */
        keys(e) {
            if (e.target.closest?.('input, textarea, select, dialog') || e.ctrlKey || e.metaKey || e.altKey) return;
            const d = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[e.key];
            if (this.step === 'day' && d && this.day[this.at.day + d]) { e.preventDefault(); this.look('day', this.at.day + d); }
            if (this.step === 'myths' && this.mythAnswer === null && this.mythIndex < this.myths.length && 'mf'.includes(e.key.toLowerCase())) this.answerMyth(e.key.toLowerCase() === 'f');
        },

        // the letter
        more() { if (calm) { this.read++; return; } this.writing = true; setTimeout(() => { this.writing = false; this.read++; }, 650); },
        chapterName(n) { const c = this.plan.chapters.find((x) => x.number === n); return c ? `: ${c.title.replace(/^Chapter\s+\d+\s*[:·.-]\s*/i, '')}` : ''; },

        // myth or fact
        answerMyth(v) { this.mythAnswer = v; this.mythLog[this.mythIndex] = v === this.myths[this.mythIndex].truth; },
        nextMyth() { this.mythIndex++; this.mythAnswer = null; },

        // levels and skills
        isBeyond(i) { const f = this.ladder.findIndex((r) => r.marker === 'finish'); return f >= 0 && i < f; },
        count(i, chapter) { return this.skills[i].activities.filter((a) => a.chapter === chapter).length; },
        heat(i, chapter) { const n = this.count(i, chapter); return n ? Math.min(4, 1 + Math.floor(n / 1.5)) : 0; },
        heatSays(i, c) { const n = this.count(i, c.number); return `Chapter ${c.number}: ${n ? `${n} ${n === 1 ? 'lesson' : 'lessons'}` : 'not here'}`; },

        // the weeks
        weeksNeeded() { return Math.max(1, Math.ceil(this.plan.total_hours / Math.max(1, this.form.weekly_hours))); },
        endMonth() { const d = new Date(); d.setDate(d.getDate() + this.weeksNeeded() * 7); return d.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }); },
        paceOk() { return this.form.weekly_hours >= this.plan.pace; },
        perDay() { const h = this.form.weekly_hours / Math.max(1, this.form.study_days.length), r = Math.round(h * 2) / 2; return h >= 1 ? `${r} ${r === 1 ? 'hour' : 'hours'}` : `${Math.round(h * 60)} minutes`; },
        toggleDay(k) { this.form.study_days = this.form.study_days.includes(k) ? this.form.study_days.filter((x) => x !== k) : [...this.form.study_days, k]; },
        dayList() { const n = DAYS.filter((d) => this.form.study_days.includes(d.k)).map((d) => ({ mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' })[d.k]); return n.length > 1 ? `${n.slice(0, -1).join(', ')} and ${n.at(-1)}` : n[0] ?? '...'; },
        monthLabel() { if (!this.form.goal_month) return '...'; const [y, m] = this.form.goal_month.split('-').map(Number); return new Date(y, m - 1, 1).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }); },

        // the rules: one question at a time, checked together; the wrong ones come back
        get asked() { return this.busy ? null : this.queue[0] ?? null; },
        async choose(q, i) {
            this.answers[q.key] = i; this.quizError = '';
            this.queue.shift();
            if (this.queue.length) return;
            this.busy = true;
            try {
                const r = await post(this.urls.quiz, { answers: this.answers }), d = await r.json();
                if (!r.ok) throw new Error();
                this.results = d.results;
                if (d.passed) { this.quizPassed = true; if (!this.isDone('quiz')) this.done.push('quiz'); } else {
                    this.queue = this.quiz.filter((x) => !d.results[x.key].correct);
                    this.queue.forEach((x) => { delete this.answers[x.key]; });
                    this.quizError = `${this.quiz.length - this.queue.length} right. ${this.queue.length === 1 ? 'One question comes' : `${this.queue.length} questions come`} back.`;
                }
            } catch { this.queue = [q]; delete this.answers[q.key]; this.quizError = 'We could not check that. Look at your internet and answer once more.'; }
            this.busy = false;
        },

        // the promise
        async commit() {
            this.busy = true; this.commitError = ''; this.saved = false;
            try {
                const r = await post(this.urls.complete, this.form), d = await r.json().catch(() => ({}));
                if (!r.ok || !d.ok) this.commitError = d.error ?? (d.errors ? Object.values(d.errors).flat()[0] : 'That did not work. Try again.');
                else if (this.completed) this.saved = true;
                else {
                    this.completed = true; if (!this.isDone('commit')) this.done.push('commit');
                    this.$refs.won.showModal(); setTimeout(() => { cheer(this.$refs.won); setTimeout(() => cheer(this.$refs.won), 500); }, 350);
                }
            } catch { this.commitError = 'No connection. Your text is still here: try again in a moment.'; }
            this.busy = false;
        },
        async openLetter() { const r = await post(this.urls.letter), d = await r.json().catch(() => ({})); if (d.ok) this.letterText = d.why; },
    });
}
