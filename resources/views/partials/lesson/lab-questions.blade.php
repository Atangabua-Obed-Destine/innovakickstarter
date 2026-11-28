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
@once
<style>
    .lq-item { padding: 14px; border-radius: 12px; background: rgba(15, 20, 29, .6); border: 1px solid rgba(148, 163, 184, .15); }
    .lq-item.is-found { border-color: rgba(16, 185, 129, .5); }
    .lq-input { font-size: 16px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
    @media (min-width: 640px) { .lq-input { font-size: 14px; } }
</style>
@endonce
<div id="lab-questions" class="card p-6" x-data="{ found: {{ $foundCount }}, total: {{ count($questions) }} }" @lab-found.window="found = Math.max(found, $event.detail.found)">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-white font-semibold text-lg flex items-center gap-2"><span>🚩</span> Lab questions</h3>
        <span class="text-sm" :class="found === total ? 'text-green-400' : 'text-dark-300'" x-text="found + ' of ' + total + ' found' + (found === total ? ' 🎉' : '')"></span>
    </div>
    <p class="text-dark-400 text-sm mt-1">
        Investigate in the lab, then type what you found. Each answer is checked on the server: you only learn "found" or "not yet", so keep digging when it says not yet.
        Flags look like <code>IKS{...}</code>.
        @if($activity->lab_required)<span class="text-amber-300">Find all of them before you submit.</span>@endif
    </p>
    @unless($canAnswer)
        <p class="text-amber-300 text-sm mt-2">{{ $progress && $progress->status->canSubmit() ? 'Start the activity to answer the lab questions.' : 'Lab answers are closed for this activity.' }}</p>
    @endunless

    <div class="space-y-3 mt-4">
        @foreach($questions as $i => $q)
            <div class="lq-item" :class="done && 'is-found'"
                 x-data="labQuestion(@js(['url' => $progress ? route('curriculum.lab-answer', $progress) : null, 'key' => $q['key'], 'found' => $q['found'], 'foundAt' => $q['found_at'], 'attempts' => $q['attempts'], 'csrf' => csrf_token()]))">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-white text-sm font-medium">{{ $q['label'] ?: 'Question ' . ($i + 1) }}</p>
                    @if($q['points'])<span class="text-dark-400 text-xs">{{ $q['points'] }} pts</span>@endif
                </div>
                <div class="lesson-md text-sm mt-1">{{ \App\Support\LessonMarkdown::render($q['prompt']) }}</div>
                <p class="text-green-400 text-sm font-semibold mt-2" x-show="done" @if(!$q['found']) x-cloak @endif>✓ Found<span class="text-dark-400 font-normal" x-text="foundAt ? ' · ' + new Date(foundAt).toLocaleString() : ''"></span></p>
                @if($canAnswer)
                    <form class="flex flex-col sm:flex-row gap-2 mt-2" x-show="!done" @submit.prevent="check()" @if($q['found']) x-cloak @endif>
                        <input type="text" x-model="value" maxlength="{{ \App\Services\LabCheckService::MAX_ANSWER }}" autocomplete="off" autocapitalize="off" spellcheck="false"
                               aria-label="Your answer to {{ $q['label'] ?: 'question ' . ($i + 1) }}" placeholder="{{ $hint[$q['normalize']] ?? 'Your answer' }}"
                               class="lq-input w-full bg-dark-800 border border-dark-600 rounded-lg px-4 py-2.5 text-white placeholder-dark-500 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                        <button type="submit" class="btn-secondary flex-shrink-0" :disabled="busy || !value.trim()" x-text="busy ? 'Checking...' : 'Check'"></button>
                    </form>
                    <p class="text-amber-300 text-sm mt-2" x-show="state === 'no'" x-cloak>Not yet. Look at the evidence again.</p>
                    <p class="text-red-300 text-sm mt-2" x-show="error" x-text="error" x-cloak></p>
                    <p class="text-dark-500 text-xs mt-1" x-show="attempts && !done" x-text="attempts + (attempts === 1 ? ' try' : ' tries') + ' so far'" @if(!$q['attempts']) x-cloak @endif></p>
                @endif
            </div>
        @endforeach
    </div>
</div>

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
