{{--
    AI mentor chat.
    @param \App\Models\Track $track
    @param string $contextType  general | activity | challenge
    @param string|null $contextId
    @param bool $inline  render as a page section instead of a floating panel
--}}
@php
    $persona = app(\App\Services\MentorService::class)->persona($track);
    $inline = $inline ?? false;
    request()->attributes->set('mentorHere', "{$contextType}:{$contextId}"); // the bubble (layouts/portal) needs no second chat, and knows the lesson
    $mentorConfig = [
        'historyUrl' => route('ai-mentor.history', ['context_type' => $contextType, 'context_id' => $contextId]),
        'askUrl' => route('ai-mentor.ask'),
        'contextType' => $contextType,
        'contextId' => $contextId,
        'csrf' => csrf_token(),
        'inline' => $inline,
        'draft' => $draft ?? '',
    ];
@endphp
<div x-data="mentorChat(@js($mentorConfig))" x-init="if (cfg.inline) openChat()" @mentor-ask.window="ask($event.detail.message)" @mentor-open.window="openChat()" @mentor-draft.window="openChat(); draft = $event.detail.message; $nextTick(() => { $refs.ask.focus(); $refs.ask.dispatchEvent(new Event('input')); })">
    @unless($inline || !($button ?? true))
        <button type="button" class="mc-fab" x-show="!open" @click="openChat()" aria-label="Ask {{ $persona['name'] }}">
            <span class="face">{{ $persona['initials'] }}</span>
            Ask {{ $persona['short'] }}
        </button>
    @endunless
    <div class="mc-panel {{ $inline ? 'mc-inline' : '' }}" x-show="open" x-cloak @keydown.escape.window="if (!cfg.inline) open = false" role="dialog" aria-label="Mentor chat">
        <div class="mc-head">
            <div class="face face--l" aria-hidden="true">{{ $persona['initials'] }}</div>
            <div class="mc-who">
                <b>{{ $persona['name'] }}</b>
                <small>{{ $persona['title'] }}, AI mentor</small>
            </div>
            @unless($inline)
                <button type="button" class="icon icon--bare" @click="open = false" aria-label="Close">@include('portal.i', ['i' => 'x'])</button>
            @endunless
        </div>
        <div class="mc-body" x-ref="body">
            <div class="mc-msg mc-bot">
                <div class="lesson-md"><p>Hello {{ explode(' ', trim(auth()->user()->name))[0] }}! Ask me about {{ $contextType === 'activity' ? 'this lesson' : ($contextType === 'challenge' ? 'this challenge' : 'anything you are learning') }}: an idea, an error message, where to start. I give hints and good questions, not the answers.</p></div>
            </div>
            <template x-for="(m, i) in messages" :key="i">
                <div class="mc-msg" :class="m.role === 'user' ? 'mc-user' : 'mc-bot'">
                    <template x-if="m.role === 'user'"><span x-text="m.text"></span></template>
                    <template x-if="m.role !== 'user'"><div class="lesson-md" x-html="m.html"></div></template>
                </div>
            </template>
            <div class="mc-msg mc-bot" x-show="thinking"><span class="dots"><i></i><i></i><i></i></span></div>
            <p class="tells is-no" x-show="error" x-text="error" x-cloak role="alert"></p>
        </div>
        <form class="mc-foot" @submit.prevent="send()">
            <div class="mc-box"><textarea rows="1" x-ref="ask" x-model="draft" maxlength="1500" placeholder="Ask a question" aria-label="Your question" @input="$el.style.height = 'auto'; $el.style.height = Math.min(140, $el.scrollHeight) + 'px'"
                      @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); send(); }" :disabled="thinking"></textarea>
                <button type="submit" class="mc-go" :disabled="thinking || draft.trim().length < 2" aria-label="Send">@include('portal.i', ['i' => 'arrow'])</button></div>
            <p class="mc-low"><button type="button" class="text-link" @click="$dispatch('ask-human', { question: draft, activity_id: cfg.contextType === 'activity' ? cfg.contextId : null })">Ask a person</button><span x-show="remaining !== null" x-text="remaining + ' questions left today'" x-cloak></span></p>
        </form>
    </div>
</div>
@include('partials.help.ask', ['inline' => false])
@once
@push('scripts')
<script>
function mentorChat(cfg) {
    return {
        cfg, open: false, loaded: false, messages: [], draft: cfg.draft || '', thinking: false, error: '', remaining: null,
        async openChat() {
            this.open = true;
            if (!cfg.inline) this.$nextTick(() => this.$refs.ask?.focus());
            if (!this.loaded) {
                this.loaded = true;
                try {
                    const res = await fetch(cfg.historyUrl, { headers: { 'Accept': 'application/json' } });
                    if (res.ok) { const d = await res.json(); this.messages = d.messages; this.remaining = d.remaining; }
                } catch (e) { /* offline: the chat still opens */ }
                this.scroll();
            }
        },
        scroll() { this.$nextTick(() => { const b = this.$refs.body; if (b) b.scrollTop = b.scrollHeight; }); },
        /** Ask a prepared question (e.g. from a lesson's "Stuck?" buttons). */
        async ask(text) {
            if (!text || this.thinking) return;
            await this.openChat();
            this.draft = String(text).slice(0, 1500);
            this.send();
        },
        async send() {
            const text = this.draft.trim();
            if (text.length < 2 || this.thinking) return;
            this.messages.push({ role: 'user', text }); this.draft = ''; this.error = ''; this.thinking = true; this.scroll();
            try {
                const res = await fetch(cfg.askUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
                    body: JSON.stringify({ message: text, context_type: cfg.contextType, context_id: cfg.contextId }) });
                const d = await res.json().catch(() => ({}));
                if (res.ok && d.ok) { this.messages.push({ role: 'assistant', html: d.html }); }
                else { this.error = d.error || (res.status === 429 ? 'Too many questions in a minute. Take a breath and try again.' : 'Something went wrong. Try again.'); }
                if (typeof d.remaining === 'number') this.remaining = d.remaining;
            } catch (e) { this.error = 'No connection. Check your internet and try again.'; }
            this.thinking = false; this.scroll();
        },
    };
}
</script>
@endpush
@endonce
