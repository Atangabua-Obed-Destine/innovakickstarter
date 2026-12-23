/* Sending a lesson: what is asked and what is there, a draft that is never lost, links and files looked at
   before they go, and Kick's check of the whole. The markup is in fellow/curriculum/submit. */
import { linkSays, words, partsIn, PARTS } from './logic.js';
import { answers } from './answers.js';

const MB = 1024 * 1024;

export function send({ keep, token }) {
    return (cfg) => ({
        ...answers(cfg.answers, { keep, token }, function () { this.sure = false; }),
        cfg, d: { ...cfg.start }, files: [], over: false, fileNote: '', saved: '', restored: false, sure: false, sending: false,
        checking: false, checkError: '', result: null, history: [], attach: false, PARTS,

        init() {
            this.startAnswers();
            // What was typed on this device comes back, unless the server just sent the form back with its own copy.
            let draft = null;
            try { draft = JSON.parse(keep.get(cfg.key) || 'null'); } catch { /* unreadable: start again */ }
            if (draft?.d && !cfg.returned && JSON.stringify(draft.d) !== JSON.stringify(cfg.start)) { this.d = { ...this.d, ...draft.d }; this.restored = true; }
            let timer;
            this.$watch('d', () => { this.sure = false; clearTimeout(timer); timer = setTimeout(() => this.store(), 400); });
            addEventListener('pagehide', () => { if (!this.sending) this.store(); });
            if (cfg.terminal) try { const s = JSON.parse(localStorage.getItem(cfg.terminal) || 'null'); this.history = Array.isArray(s?.history) ? s.history.map(String).slice(-1000) : []; } catch { /* no lab history */ }
            this.attach = cfg.attach && this.history.length > 0;
            if (this.d.video_url) this.checkVideo();
        },
        store() {
            if (JSON.stringify(this.d) === JSON.stringify(cfg.start)) return;
            keep.set(cfg.key, JSON.stringify({ d: this.d, at: Date.now() }));
            this.saved = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
        },
        forget() { this.d = { ...cfg.start }; this.restored = false; keep.set(cfg.key, 'null'); },

        /* ---------- what is asked, what is there ---------- */
        says(name, want) { return linkSays(this.d[name], want); },
        get words() { return words(this.d.evidence_text); },
        get parts() { return partsIn(this.d.evidence_text); },
        has(k) {
            const d = this.d;
            return { link: () => !!linkSays(d.evidence_url, cfg.want)?.ok, live: () => !!linkSays(d.live_url, 'page')?.ok, text: () => this.words >= 10, answers: () => Object.keys(cfg.answers.asks).every((x) => this.isAnswered(x)), files: () => this.files.length > 0 || (cfg.oldFiles > 0 && d.keep_files),
                portal: () => cfg.measured, lab: () => cfg.lab.found >= cfg.lab.total, video: () => !!d.video_url && d.video_public, api: () => !!d.api_base_url, itch: () => !!d.itch_url, ai: () => d.ai_used === 'no' || (d.ai_used === 'yes' && !!d.ai_used_how.trim()) }[k]?.() ?? true;
        },
        get open() { return cfg.asks.filter((a) => !this.has(a.key)); },
        get needed() { return this.open.filter((a) => a.must); },
        go(k) {
            const el = document.getElementById(`f-${k}`);
            if (!el) return;
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.classList.remove('is-hit'); el.getBoundingClientRect(); el.classList.add('is-hit');
            setTimeout(() => el.querySelector('input:not([type=hidden], [type=file]), textarea')?.focus({ preventScroll: true }), 450);
        },

        /* ---------- the four parts ---------- */
        part(n) {
            const box = this.$refs.text, head = PARTS[n][0].toUpperCase(), i = this.d.evidence_text.toUpperCase().replace(/’/g, "'").indexOf(head);
            if (i < 0) this.d.evidence_text = `${this.d.evidence_text.trim()}${this.d.evidence_text.trim() ? '\n\n' : ''}${head}\n`;
            this.$nextTick(() => { box.focus(); const at = i < 0 ? box.value.length : i + head.length; box.setSelectionRange(at, at); if (i < 0) box.scrollTop = box.scrollHeight; });
        },

        /* ---------- files: chosen, dropped, or a screenshot pasted from the clipboard ---------- */
        add(list) {
            this.fileNote = '';
            for (const f of list) {
                if (this.files.length + (this.d.keep_files ? cfg.oldFiles : 0) >= 5) { this.fileNote = 'Five files at most.'; break; }
                if (f.size > 10 * MB) { this.fileNote = `"${f.name}" is ${(f.size / MB).toFixed(1)} MB. A file can have 10 MB at most.`; continue; }
                this.files.push({ f, name: f.name, size: f.size > MB / 10 ? `${(f.size / MB).toFixed(1)} MB` : `${Math.ceil(f.size / 1024)} KB`, see: f.type.startsWith('image/') ? URL.createObjectURL(f) : null });
            }
            this.fill();
        },
        drop(n) { if (this.files[n].see) URL.revokeObjectURL(this.files[n].see); this.files.splice(n, 1); this.fileNote = ''; this.fill(); },
        fill() { const t = new DataTransfer(); this.files.forEach((x) => t.items.add(Alpine.raw(x).f)); this.$refs.files.files = t.files; },
        paste(e) {
            const got = [...(e.clipboardData?.files || [])];
            if (!got.length || !this.$refs.files) return;
            e.preventDefault();
            this.add(got.map((f, n) => new File([f], f.name && f.name !== 'image.png' ? f.name : `screenshot-${this.files.length + n + 1}.png`, { type: f.type })));
            this.go('files');
        },

        /* ---------- the Show & Tell video ---------- */
        video: { busy: false, error: '', info: null, last: '' },
        async checkVideo() {
            const u = this.d.video_url.trim(), v = this.video;
            if (!u || u === v.last) return;
            v.busy = true; v.error = ''; v.info = null;
            const r = await this.ask(cfg.urls.video, { url: u });
            if (r.ok) { v.info = r; v.last = u; } else v.error = r.error;
            v.busy = false;
        },

        /* ---------- Kick reads it first ---------- */
        async check() {
            const d = this.d;
            if (!`${d.evidence_url}${d.live_url}${d.evidence_text}`.trim() && !this.files.length && !this.answeredIn(Object.keys(cfg.answers.asks))) { this.checkError = 'Add your work first, then I can look at it.'; return; }
            this.checking = true; this.checkError = '';
            await this.sendAnswers();
            const r = await this.ask(cfg.urls.check, { url: [d.evidence_url, d.live_url].filter(Boolean).join(' and '), text: d.evidence_text, reflection: d.reflection, video: d.video_url, files: this.files.map((f) => f.name) });
            if (r.ok) { this.result = r; this.$nextTick(() => document.getElementById('kick-says')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })); } else this.checkError = r.error;
            this.checking = false;
        },
        async ask(url, data) {
            try {
                const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(data) });
                const d = await r.json().catch(() => ({}));
                return r.ok && d.ok ? d : { ok: false, error: d.error || (r.status === 429 ? 'That was many checks in one minute. Wait a moment.' : 'That did not work right now. Try again.') };
            } catch { return { ok: false, error: 'No connection. Your work is still here: try again.' }; }
        },

        /* ---------- sending ---------- */
        submit(e) {
            if (this.sending) { e.preventDefault(); return; }
            if (this.needed.length) { e.preventDefault(); this.go(this.needed[0].key); return; }
            // Something the lesson asks for is missing: say it once, then it is the fellow's choice.
            if (this.open.length && !this.sure) { e.preventDefault(); this.sure = true; return; }
            if (this.$refs.answers) this.$refs.answers.value = this.unsent(); // typed a moment ago: it goes with the form
            this.store(); this.sending = true;
        },
    });
}
