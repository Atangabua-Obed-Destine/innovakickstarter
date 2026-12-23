/* The typing trainer and the arena. The engine (what was typed, speed, accuracy, the keyboard picture) is public/js/typing-engine.js. */
export function typer({ post, cheer }) {
    return (cfg) => ({
        ...cfg, part: 0, engine: null, html: '', kb: { html: '', hint: '' }, focused: false, finished: false, saved: false, error: '',
        stats: { wpm: 0, acc: 100, secs: 0 }, totals: { chars: 0, keys: 0, errors: 0, secs: 0 }, timer: null, record: false, league: '', passed: false,

        init() { this.load(); this.$nextTick(() => this.$refs.box?.focus()); },
        load() { this.engine = window.TypingEngine(this.parts[this.part].text); this.render(); },
        render() { this.html = this.engine.html(); if (this.keyboard) this.kb = window.TypingKeyboard.html(this.engine.next()); },
        get done() { return this.limit ? Math.min(1, this.stats.secs / this.limit) : (this.part + (this.engine ? this.engine.pos / this.engine.text.length : 0)) / this.parts.length; },
        tick() {
            const e = this.engine, secs = this.totals.secs + e.seconds();
            const chars = this.totals.chars + e.pos, keys = this.totals.keys + e.keystrokes, errors = this.totals.errors + e.errors;
            this.stats = { secs, wpm: secs > 1 ? (chars / 5) / (secs / 60) : 0, acc: keys ? (keys - errors) / keys * 100 : 100 };
            if (this.limit && secs >= this.limit) this.finish();
        },
        key(ev) {
            if (this.finished) return;
            const k = window.typingKeyOf(ev);
            if (!k) return;
            ev.preventDefault();
            this.timer ??= setInterval(() => this.tick(), 200);
            this.engine.press(k); this.render(); this.tick();
            if (!this.engine.done || this.finished) return;
            this.keep();
            if (this.part + 1 < this.parts.length) { this.part++; this.load(); }
            else if (this.limit) { this.parts.push({ kind: 'text', text: this.parts[0].text }); this.part++; this.load(); }
            else this.finish(true);
        },
        keep() { const e = this.engine, t = this.totals; this.totals = { chars: t.chars + e.pos, keys: t.keys + e.keystrokes, errors: t.errors + e.errors, secs: t.secs + e.seconds() }; },
        async finish(counted) {
            if (this.finished) return;
            clearInterval(this.timer); this.timer = null;
            if (!counted) this.keep();
            const t = this.totals, secs = this.limit ? Math.min(this.limit, t.secs) : t.secs;
            this.stats = { secs, wpm: secs > 1 ? (t.chars / 5) / (secs / 60) : 0, acc: t.keys ? (t.keys - t.errors) / t.keys * 100 : 100 };
            this.passed = this.mode === 'lesson' ? this.stats.acc >= this.targetAcc : this.stats.wpm >= this.targetWpm && this.stats.acc >= this.targetAcc;
            this.record = this.mode !== 'lesson' && !!cfg.best && this.stats.wpm > cfg.best;
            this.finished = true;
            if (this.passed || this.record) this.$nextTick(() => cheer(this.$root.querySelector('.kick')));
            if (t.chars < 5 || secs < 3) return;
            try {
                const r = await post(cfg.saveUrl, { mode: this.mode, lesson_key: this.lesson, wpm: Math.round(this.stats.wpm * 10) / 10, accuracy: Math.round(this.stats.acc * 10) / 10, chars: t.chars, seconds: Math.max(3, Math.round(secs)) });
                if (!r.ok) throw new Error('save');
                const d = await r.json(); this.saved = true; this.best = d.best; this.league = d.league;
            } catch (e) { this.error = e.message === 'save' ? 'This result could not be saved.' : 'No connection, so this result was not saved.'; }
        },
        /** One sentence about what the numbers mean and what to do next. */
        get says() {
            const acc = Math.round(this.stats.acc);
            if (this.stats.acc < this.targetAcc) return `Slow down a little until ${this.targetAcc}% are right. Speed comes by itself after that.`;
            if (this.mode === 'lesson') return `Lesson passed with ${acc}% right.`;
            if (this.record) return `A new best: ${Math.max(1, Math.round(this.stats.wpm - cfg.best))} words a minute more than before.`;
            return this.passed ? 'That is the Base Camp target. Real code comes next.' : `Good accuracy. Five minutes a day bring you to ${this.targetWpm} words a minute.`;
        },
        restart() { location.reload(); },
    });
}

export function arena({ post, cheer }) {
    return (cfg) => ({
        race: null, engine: null, html: '', busy: false, error: '', poller: null, sending: false, cheered: false,
        async api(url, body) {
            const r = await (body ? post(url, body) : fetch(url, { headers: { Accept: 'application/json' } })), d = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(d.error || d.message || 'Something went wrong. Try again.');
            return d;
        },
        async join() {
            this.busy = true; this.error = '';
            try { this.apply(await this.api(cfg.joinUrl, {})); this.poller = setInterval(() => this.poll(), 900); } catch (e) { this.error = e.message; }
            this.busy = false;
        },
        apply(state) {
            const fresh = this.race?.id !== state.id;
            this.race = state;
            if (fresh) { this.engine = window.TypingEngine(state.text); this.html = this.engine.html(); this.cheered = false; }
            if (state.status === 'running') this.$nextTick(() => { if (this.$refs.box && document.activeElement !== this.$refs.box) this.$refs.box.focus(); });
            if (state.status === 'finished') {
                clearInterval(this.poller); this.poller = null;
                if (this.place === 1 && !this.cheered) { this.cheered = true; this.$nextTick(() => cheer(this.$root.querySelector('.kick'))); }
            }
        },
        async poll() {
            if (!this.race || this.sending) return;
            try { if (this.race.status === 'running' && !this.engine.done) await this.send(false); else this.apply(await this.api(`${cfg.stateBase}/${this.race.id}`)); } catch { /* the next poll tries again */ }
        },
        async send(finished) {
            this.sending = true;
            try { this.apply(await this.api(`${cfg.stateBase}/${this.race.id}/progress`, { typed: this.engine.pos, errors: this.engine.errors, finished, accuracy: Math.round(this.engine.accuracy() * 10) / 10 })); } finally { this.sending = false; }
        },
        key(ev) {
            if (this.race?.status !== 'running' || this.engine.done) return;
            const k = window.typingKeyOf(ev);
            if (!k) return;
            ev.preventDefault(); this.engine.press(k); this.html = this.engine.html();
            if (this.engine.done) this.send(true);
        },
        get lanes() {
            if (!this.race) return [];
            const len = this.race.length || 1;
            const rows = this.race.entries.map((e) => ({ ...e, typed: e.me && this.engine ? Math.max(e.typed, this.engine.pos) : e.typed }))
                .map((e) => ({ ...e, pct: Math.min(100, e.typed / len * 100), wpm: e.me && this.engine?.startedAt ? this.engine.wpm() : e.wpm }));
            if (this.race.ghost_wpm) { const typed = Math.min(len, this.race.ghost_wpm * 5 / 60 * (this.race.elapsed || 0)); rows.push({ name: 'You, at your best', ghost: true, pct: typed / len * 100, wpm: this.race.ghost_wpm, place: null }); }
            return rows;
        },
        get place() { return this.race?.entries.find((e) => e.me)?.place ?? null; },
        get says() { return { finished: 'Finished', running: 'Go!' }[this.race?.status] ?? (this.race?.starts_in !== null ? 'Get ready' : 'Looking for somebody to race'); },
        letters(name) { return name.split(' ').map((x) => x[0]).join('').slice(0, 2).toUpperCase(); },
        again() { this.race = null; this.engine = null; this.join(); },
    });
}
