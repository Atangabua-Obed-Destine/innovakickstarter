{{--
    Lab questions: answers found in the lab (a flag like IKS{...}, an IP, a username, a count, a hash),
    checked on the server one at a time. The page never receives the answers.
    @param array $questions  LabCheckService::state()
    @param \App\Models\FellowCurriculumProgress|null $progress
    @param \App\Models\TrackCurriculumActivity $activity
--}}
@php
    $canAnswer = $progress && in_array($progress->status, [\App\Enums\CurriculumStatus::IN_PROGRESS, \App\Enums\CurriculumStatus::REJECTED, \App\Enums\CurriculumStatus::OVERDUE], true);
    $foundCount = collect($questions)->where('found', true)->count();
    $hint = ['ip' => 'An IP address, like 192.0.2.10', 'number' => 'A number', 'hash_lower' => 'A hash (hex)', 'case_insensitive' => 'Your answer (any case)'];
@endphp
<section id="lab-questions" class="box" @lab-found.window="found = Math.max(found, $event.detail.found)">
    <div class="box__head"><h2>Lab questions</h2><span class="end" x-text="found + ' of {{ count($questions) }} found'">{{ $foundCount }} of {{ count($questions) }} found</span></div>
    <p class="steps__say">Look in the lab, then type what you found. The answer is checked at once: you learn "found" or "not yet", never the answer. Flags look like <code>IKS{...}</code>.@if($activity->lab_required && $canAnswer) <b>Find all of them before you send your work.</b>@endif</p>
    @unless($canAnswer)
        <p class="steps__say weak">{{ $progress && $progress->status->canSubmit() ? 'Start the lesson to answer the lab questions.' : 'The answers of this lesson are closed.' }}</p>
    @endunless
    <ol class="asks">
        @foreach($questions as $i => $q)
            <li :class="done && 'is-done'" x-data="labQuestion({{ Js::from(['url' => $progress ? route('curriculum.lab-answer', $progress) : null, 'key' => $q['key'], 'found' => $q['found'], 'foundAt' => $q['found_at'], 'attempts' => $q['attempts'], 'csrf' => csrf_token()]) }})">
                <i aria-hidden="true"><svg class="i"><use :href="done ? '#i-check' : '#i-flag'"/></svg></i>
                <div>
                    <p class="asks__t"><b>{{ $q['label'] ?: 'Question ' . ($i + 1) }}</b>@if($q['points'])<span class="faint">{{ $q['points'] }} points</span>@endif</p>
                    <div class="lesson-md">{{ \App\Support\LessonMarkdown::render($q['prompt']) }}</div>
                    <p class="asks__ok" x-show="done" @if(!$q['found']) x-cloak @endif>Found<span class="faint" x-text="foundAt ? ' · ' + new Date(foundAt).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : ''"></span></p>
                    @if($canAnswer)
                        <form class="ask" x-show="!done" @submit.prevent="check()" @if($q['found']) x-cloak @endif>
                            <input type="text" x-model="value" maxlength="{{ \App\Services\LabCheckService::MAX_ANSWER }}" autocomplete="off" autocapitalize="off" spellcheck="false" class="field field--code"
                                   aria-label="Your answer to {{ $q['label'] ?: 'question ' . ($i + 1) }}" placeholder="{{ $hint[$q['normalize']] ?? 'Your answer' }}">
                            <button type="submit" class="b" :disabled="busy || !value.trim()" x-text="busy ? 'Checking…' : 'Check'">Check</button>
                        </form>
                        <p class="asks__no" x-show="state === 'no'" x-cloak role="status">Not yet. Look at the evidence again.<span class="faint" x-show="attempts" x-text="' ' + attempts + (attempts === 1 ? ' try' : ' tries') + ' so far.'"></span></p>
                        <p class="weak" x-show="error" x-text="error" x-cloak role="alert"></p>
                        <button type="button" class="text-link" x-show="!done && attempts >= 3" @if($q['attempts'] < 3 || $q['found']) x-cloak @endif @click="$dispatch('mentor-ask', { message: {{ Js::from('In the lab I am looking for: "' . \App\Support\LessonMarkdown::plain($q['prompt'], 300) . '". I tried several times. Give me one hint about where to look or which command helps, not the answer.') }} })">Three tries is the moment for a hint. Ask {{ $mentor['short'] ?? 'your mentor' }}</button>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</section>

@once
@push('scripts')
<script>
function labQuestion(cfg) {
    return {
        value: '', busy: false, state: null, error: '', done: cfg.found, foundAt: cfg.foundAt, attempts: cfg.attempts,
        async check() {
            if (!cfg.url || this.busy || !this.value.trim()) return;
            this.busy = true; this.error = ''; this.state = null;
            try {
                const res = await fetch(cfg.url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify({ key: cfg.key, answer: this.value }) });
                const d = await res.json().catch(() => ({}));
                if (res.ok && d.ok) {
                    this.attempts = d.attempts;
                    if (d.found) { this.done = true; this.foundAt = new Date().toISOString(); this.$dispatch('lab-found', { found: d.found_count }); }
                    else this.state = 'no';
                } else {
                    this.error = d.error || (res.status === 429 ? 'Too many tries in a minute. Take a short break and look at the evidence again.' : (d.message || 'Could not check your answer. Try again.'));
                }
            } catch (e) { this.error = 'No connection. Try again.'; }
            this.busy = false;
        },
    };
}
</script>
@endpush
@endonce
