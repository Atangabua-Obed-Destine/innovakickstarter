/* Asking a person from the team: three short fields make a question that can be answered at once. */
export const askperson = ({ open }) => (cfg) => ({
    want: '', tried: '', saw: '', about: cfg.about, on: !!cfg.about, step: null, busy: false, sent: '', error: '',
    /** Opened from a lesson or from the mentor, with what was already written there. */
    show(d = {}) {
        this.want = d.question ?? ''; this.tried = this.saw = ''; this.about = d.activity_id ?? null; this.on = !!this.about; this.step = d.step_key ?? null; this.sent = this.error = '';
        open(this.$refs.win);
        this.$nextTick(() => this.$refs.want?.focus());
    },
    get text() { return [this.want.trim(), this.tried.trim() && `What I tried: ${this.tried.trim()}`, this.saw.trim() && `What I see: ${this.saw.trim()}`].filter(Boolean).join('\n\n'); },
    async send() {
        if (this.busy || this.text.length < 15) return;
        this.busy = true; this.error = '';
        try {
            const r = await fetch(cfg.url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
                body: JSON.stringify({ question: this.text.slice(0, 2000), activity_id: this.on ? this.about?.id ?? this.about : null, step_key: this.on ? this.step : null }) }), d = await r.json().catch(() => ({}));
            if (r.ok && d.ok) { this.sent = d.message; this.want = this.tried = this.saw = ''; if (cfg.inline) setTimeout(() => location.reload(), 1600); }
            else this.error = d.error || (d.errors ? Object.values(d.errors).flat()[0] : (r.status === 429 ? 'That was many questions in one minute. Wait a moment.' : 'That was not sent. Try again.'));
        } catch { this.error = 'No connection. Your question is still here: try again.'; }
        this.busy = false;
    },
});
