{{--
    Work ticket: projects and case studies are handed out the way teams do at work, with a
    stakeholder the fellow can ask clarifying questions (AI in character, never the solution).
    @param \App\Models\TrackCurriculumActivity $activity
    @param \App\Models\FellowCurriculumProgress|null $progress
    @param array $stakeholder  name, title, initials, company
--}}
@php
    $priority = $activity->type?->value === 'project' ? 'High' : 'Medium';
    $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($stakeholder['company'] ?? 'IKS')), 0, 3)) . '-' . (100 + (int) ($activity->milestone?->sequence_order ?? 0) * 10 + (int) $activity->sequence_order);
@endphp
<div class="tk" x-data="stakeholderChat({{ Js::from(['url' => route('curriculum.activity.stakeholder', $activity), 'csrf' => csrf_token()]) }})">
    <p class="tk__h"><code>{{ $code }}</code><span class="state {{ $priority === 'High' ? 's-back' : 's-go' }}">{{ $priority }} priority</span>@if($progress?->deadline_at)<span class="faint">Due {{ $progress->deadline_at->format('D j M') }}</span>@endif</p>
    <p class="muted">This is how real teams hand out work: a task is rarely fully clear. Good professionals ask <em>before</em> they build: who will use this, what decision it helps, what "done" looks like.</p>
    <div class="chat" x-show="messages.length" x-cloak>
        <template x-for="(m, i) in messages" :key="i">
            <div class="chat__m" :class="m.role === 'user' && 'is-me'">
                <template x-if="m.role === 'user'"><p x-text="m.text"></p></template>
                <template x-if="m.role !== 'user'"><div><small>{{ $stakeholder['name'] }}, {{ $stakeholder['title'] }}</small><div class="lesson-md" x-html="m.html"></div></div></template>
            </div>
        </template>
        <div class="chat__m" x-show="busy"><span class="dots"><i></i><i></i><i></i></span></div>
    </div>
    <div class="chips" x-show="!messages.length">
        @foreach(['Who will use the result, and what decision will they make with it?', 'What does a great result look like for you?', 'Is there anything I should leave out or not change?'] as $q)
            <button type="button" class="chip" @click="draft = {{ Js::from($q) }}; send()">{{ $q }}</button>
        @endforeach
    </div>
    <form class="ask" @submit.prevent="send()">
        <input x-model="draft" maxlength="800" class="field" placeholder="Ask {{ $stakeholder['name'] }} a question" aria-label="Your question">
        <button class="b" :disabled="busy || draft.trim().length < 8">Ask</button>
    </form>
    <p class="weak" x-show="error" x-text="error" x-cloak></p>
</div>
@once
@push('scripts')
<script>
function stakeholderChat(cfg) {
    return {
        messages: [], draft: '', busy: false, error: '',
        async send() {
            const q = this.draft.trim();
            if (q.length < 8 || this.busy) return;
            const history = this.messages.map(m => ({ role: m.role, text: m.text || m.plain || '' }));
            this.messages.push({ role: 'user', text: q }); this.draft = ''; this.busy = true; this.error = '';
            try {
                const res = await fetch(cfg.url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify({ question: q, history }) });
                const d = await res.json().catch(() => ({}));
                if (res.ok && d.ok) this.messages.push({ role: 'assistant', html: d.html, plain: d.reply });
                else this.error = d.error || (res.status === 429 ? 'Too many questions in a minute.' : 'No answer this time. Try again.');
            } catch (e) { this.error = 'No connection. Try again.'; }
            this.busy = false;
        },
    };
}
</script>
@endpush
@endonce
