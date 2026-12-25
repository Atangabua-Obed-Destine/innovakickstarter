/* Questions that are answered inside a lesson. An answer goes to the server while the fellow types and stays on this
   device until it is there, so a lost connection or a closed page costs nothing. The lesson and the page that sends
   the work both use it; the markup is partials/lesson/answer. Only methods here: the pages spread it into their own data. */
import { answered, whichText } from './logic.js';

/**
 * @param {{id: string, was: ?string, url: string, open: boolean, asks: Object<string, string>, values: Object<string, {text: string, rate: ?number}>}} cfg
 * @param {function(string, boolean): void} changed called (as the page) after every change: step key, is it answered now
 */
export function answers(cfg, { keep, token }, changed = () => {}) {
    const store = `iks-answers-${cfg.id}`, timers = {}, line = {}, there = {}, ans = {};
    // Until 26 December 2026 they were kept under the lesson alone, also when two fellows shared a computer.
    if (cfg.was && !keep.get(store) && keep.get(`iks-answers-${cfg.was}`)) { keep.set(store, keep.get(`iks-answers-${cfg.was}`)); keep.set(`iks-answers-${cfg.was}`, ''); }
    const held = () => { try { return JSON.parse(keep.get(store) || '{}') || {}; } catch { return {}; } };
    const hold = (k, v) => { const all = held(); if (v) all[k] = v; else delete all[k]; keep.set(store, JSON.stringify(all)); };
    for (const k of Object.keys(cfg.asks)) {
        ans[k] = { text: cfg.values[k]?.text ?? '', rate: cfg.values[k]?.rate ?? null };
        there[k] = JSON.stringify(ans[k]);
    }

    return {
        ans, said: {}, need: '', writing: '',

        /** What was typed here and never arrived comes back and is sent again. */
        startAnswers() {
            if (!cfg.open) return;
            for (const [k, v] of Object.entries(held())) {
                if (!(k in cfg.asks) || !whichText(JSON.parse(there[k]), v)) { hold(k); continue; }
                this.ans[k] = { text: v.text, rate: v.rate };
                this.wrote(k, 0);
            }
            addEventListener('online', () => this.sendAnswers());
            addEventListener('pagehide', () => this.sendAnswers());
        },
        isAnswered(k) { return answered(cfg.asks[k], this.ans[k]); },
        answeredIn(list) { return list.filter((k) => this.isAnswered(k)).length; },
        /** "4 of 5. I built two pages with it": the answer on one line, for a step that is folded. */
        brief(k) { const a = this.ans[k]; return `${a.rate ? `${a.rate} of 5. ` : ''}${a.text.replace(/\s+/g, ' ').trim()}`; },

        wrote(k, wait = 700) {
            if (this.need === k && this.isAnswered(k)) this.need = '';
            hold(k, { ...this.ans[k], from: there[k] });
            clearTimeout(timers[k]);
            timers[k] = setTimeout(() => this.keepAnswer(k), wait);
            changed.call(this, k, this.isAnswered(k));
        },
        rated(k, n) { this.ans[k].rate = n; this.writing = k; this.wrote(k, 0); },
        dontKnow(k) { this.ans[k].text = "I don't know yet."; this.writing = k; this.wrote(k, 0); },

        /** One after the other for each question, so an older text never arrives last. */
        keepAnswer(k) {
            clearTimeout(timers[k]);
            return (line[k] = (line[k] || Promise.resolve()).then(async () => {
                const now = JSON.stringify(this.ans[k]);
                if (now === there[k]) { hold(k); return true; }
                this.said[k] = 'saving';
                try {
                    const r = await fetch(cfg.url, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ key: k, ...this.ans[k] }) });
                    if (!r.ok) throw new Error();
                    there[k] = now;
                    if (now === JSON.stringify(this.ans[k])) hold(k);
                    this.said[k] = 'saved';
                    return true;
                } catch { this.said[k] = 'away'; return false; }
            }));
        },
        /** Everything that is not on the server yet. false: something could not be sent. */
        async sendAnswers() { return (await Promise.all(Object.keys(held()).filter((k) => k in cfg.asks).map((k) => this.keepAnswer(k)))).every(Boolean); },
        unsent() { return JSON.stringify(Object.fromEntries(Object.entries(held()).filter(([k]) => k in cfg.asks).map(([k, v]) => [k, { text: v.text, rate: v.rate }]))); },
        saying(k) { return { saving: 'Saving…', saved: 'Saved', away: 'Not sent yet. It is kept on this device.' }[this.said[k]] ?? ''; },
    };
}
