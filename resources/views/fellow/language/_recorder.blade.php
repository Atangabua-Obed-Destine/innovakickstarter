{{-- Microphone + speech-to-text, shared by chapter moments and lesson talks. Needs cfg: transcribeUrl, csrf, canTranscribe, maxSeconds. --}}
@once
<script>
function speakRecorder(cfg) {
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    return {
        ...cfg, mode: 'voice', recording: false, busy: false, status: '', error: '', micNote: '', transcript: '', seconds: null,
        elapsed: 0, level: 0, recorder: null, stream: null, chunks: [], sr: null, srText: '', tick: null,
        fmt(s) { s = Math.round(s || 0); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); },
        mime() { const t = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4']; return window.MediaRecorder && MediaRecorder.isTypeSupported ? (t.find(x => MediaRecorder.isTypeSupported(x)) || '') : ''; },
        async start() {
            this.error = ''; this.micNote = ''; this.transcript = '';
            try {
                if (!navigator.mediaDevices || !window.MediaRecorder) throw new Error('unsupported');
                this.stream = this.stream || await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
            } catch (e) {
                this.mode = 'typed';
                this.micNote = 'We could not use your microphone (permission refused or not supported). You can type what you would say, or allow the microphone and reload.';
                return;
            }
            const type = this.mime();
            this.recorder = new MediaRecorder(this.stream, type ? { mimeType: type } : undefined);
            this.chunks = []; this.srText = '';
            this.recorder.ondataavailable = e => { if (e.data && e.data.size) this.chunks.push(e.data); };
            this.recorder.onstop = () => this.finish(type);
            if (SR) { try { const r = new SR(); r.lang = 'en-US'; r.continuous = true; r.interimResults = false;
                r.onresult = e => { for (let i = e.resultIndex; i < e.results.length; i++) if (e.results[i].isFinal) this.srText += e.results[i][0].transcript + ' '; };
                r.onerror = () => {}; r.start(); this.sr = r; } catch (e) { this.sr = null; } }
            this.started = Date.now(); this.elapsed = 0; this.recording = true;
            this.recorder.start(1000);
            this.tick = setInterval(() => { this.elapsed = (Date.now() - this.started) / 1000; if (this.elapsed >= this.maxSeconds) this.stop(); }, 250);
            this.meter();
        },
        meter() {
            try {
                this.ctx = this.ctx || new (window.AudioContext || window.webkitAudioContext)();
                const an = this.ctx.createAnalyser(); an.fftSize = 512; this.ctx.createMediaStreamSource(this.stream).connect(an);
                const data = new Uint8Array(an.fftSize);
                const loop = () => { an.getByteTimeDomainData(data); let s = 0; for (const v of data) { const x = (v - 128) / 128; s += x * x; }
                    this.level = Math.min(100, Math.round(Math.sqrt(s / data.length) * 300)); if (this.recording) requestAnimationFrame(loop); else this.level = 0; };
                loop();
            } catch (e) {}
        },
        stop() {
            clearInterval(this.tick); this.recording = false;
            try { if (this.sr) this.sr.stop(); } catch (e) {}
            if (this.recorder && this.recorder.state !== 'inactive') this.recorder.stop();
        },
        async finish(type) {
            this.seconds = (Date.now() - this.started) / 1000;
            if (this.seconds < 5) { this.error = 'That was very short. Tap the microphone and say a few full sentences.'; return; }
            const t = (this.recorder.mimeType || type || 'audio/webm');
            const blob = new Blob(this.chunks, { type: t.split(';')[0] });
            this.busy = true; this.status = 'Turning your voice into text…';
            let text = '';
            if (this.canTranscribe) {
                try {
                    const fd = new FormData();
                    fd.append('audio', blob, 'answer.' + (t.includes('mp4') ? 'mp4' : (t.includes('ogg') ? 'ogg' : 'webm')));
                    fd.append('duration_seconds', this.seconds.toFixed(1));
                    const r = await fetch(this.transcribeUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf }, body: fd });
                    const d = await r.json().catch(() => ({}));
                    if (r.ok) { text = d.text || ''; if (d.duration_seconds) this.seconds = d.duration_seconds; }
                    else if (!d.fallback) this.error = d.message || 'The recording could not be turned into text.';
                } catch (e) {}
            }
            if (!text) text = this.srText.trim();
            this.busy = false;
            if (!text) { this.error = this.error || 'We could not hear any words. Check your microphone and try again, or type it.'; return; }
            this.transcript = text;
        },
    };
}
</script>
@endonce
