{{--
    One lesson quick check (a flash card linked to the lesson). Answer checked on the server.
    It stays one line until its step is reached, and after it was answered on an earlier visit.
    @param array $check  from FlashReviewService::quickChecks()
    @param string|null $after  key of the step it belongs to; without it the question is open from the start
--}}
<div class="qc" x-data="quickCheck({{ Js::from($check + ['csrf' => csrf_token()]) }})" :class="{ 'is-ok': answerIndex !== null && correct, 'is-no': answerIndex !== null && !correct }">
    @php $reached = empty($after) ? 'true' : "isOn('{$after}') || at === '{$after}'"; @endphp
    <button type="button" class="qc__t" @click="peek = !(peek ?? (fresh && ({{ $reached }})))" :aria-expanded="(peek ?? (fresh && ({{ $reached }}))) ? 'true' : 'false'">@include('portal.i', ['i' => 'spark'])<b>Quick check</b>
        <span x-show="!(peek ?? (fresh && ({{ $reached }})))" x-text="answerIndex === null ? line : (correct ? 'You had it right' : 'Look at the answer again')"></span>@include('portal.i', ['i' => 'down', 'ic' => 'qc__d'])</button>
    <div class="qc__in" x-show="peek ?? (fresh && ({{ $reached }}))">
    <div class="lesson-md qc__q">{{ \App\Support\LessonMarkdown::render($check['question']) }}</div>
    <div class="qc__o">
        <template x-for="(opt, i) in options" :key="i">
            <button type="button" :disabled="answerIndex !== null || busy" @click="chosen = i" :aria-pressed="chosen === i ? 'true' : 'false'"
                    :class="{ 'is-on': answerIndex === null && i === chosen, 'is-right': answerIndex !== null && i === answerIndex, 'is-wrong': answerIndex !== null && i === chosen && i !== answerIndex }">
                <i x-text="String.fromCharCode(65 + i)"></i><span x-html="$code(opt)"></span>
            </button>
        </template>
    </div>
    <button type="button" class="b b--s" x-show="answerIndex === null" :disabled="chosen === null || busy" @click="pick()" x-text="busy ? 'Checking…' : (chosen === null ? 'Choose an answer' : 'Check answer')"></button>
    <template x-if="answerIndex !== null">
        <div class="qc__a" role="status">
            <p><b x-text="correct ? 'Right.' + (xp ? ' +' + xp + ' XP' : '') : (firstTime ? 'Not quite.' : 'You answered this before.')"></b> <span x-html="$code(explanation)"></span></p>
            <p class="faint">It comes back in your daily review, so it stays with you.</p>
        </div>
    </template>
    <p class="weak" x-show="error" x-text="error" x-cloak></p>
    </div>
</div>
@once
@push('scripts')
<script>
function quickCheck(c) {
    return {
        peek: null, fresh: !c.answered, line: String(c.question).replace(/```[a-z]*\s*/g, ' ').replace(/`|\*\*|^#+ /gm, ''),
        options: c.options, busy: false, error: '', xp: 0, chosen: null, firstTime: !c.answered,
        answerIndex: c.answered ? c.answer_index : null, correct: c.answered ? c.first_try_correct : false, explanation: c.explanation || '',
        // A tap only selects (it can be changed); "Check answer" submits it.
        async pick() {
            const i = this.chosen;
            if (i === null || this.answerIndex !== null || this.busy) return;
            this.busy = true; this.error = '';
            try {
                const res = await fetch(c.url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': c.csrf }, body: JSON.stringify({ option: i }) });
                const d = await res.json();
                if (!res.ok) throw new Error(d.message || 'error');
                this.correct = d.correct; this.answerIndex = d.answer_index; this.explanation = d.explanation || ''; this.xp = d.xp || 0;
            } catch (e) { this.error = 'Could not check that answer. Try again.'; }
            this.busy = false;
        },
    };
}
</script>
@endpush
@endonce
