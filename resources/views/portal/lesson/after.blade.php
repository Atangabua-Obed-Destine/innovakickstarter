{{-- After the work: explain it, read more, lessons that belong together, and one question about the lesson itself. --}}
@php
    $lastExplanation = \App\Models\Explanation::where('fellow_id', auth()->id())->where('curriculum_activity_id', $activity->id)->latest('id')->first();
    $myFeedback = \App\Models\LessonFeedback::where('curriculum_activity_id', $activity->id)->where('fellow_id', auth()->id())->first();
@endphp
@if(!$talk && $opened && in_array($activity->type?->value, ['research', 'project', 'case_study'], true))
    <section class="box box__in" x-data="{ text: '', busy: false, error: '', xp: 0, result: {{ Js::from($lastExplanation ? ['score' => $lastExplanation->score] + ($lastExplanation->feedback ?? []) : null) }},
        async send() {
            this.busy = true; this.error = '';
            try {
                const r = await fetch('{{ route('curriculum.activity.explain', $activity) }}', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body: JSON.stringify({ text: this.text }) });
                const d = await r.json().catch(() => ({}));
                if (d.ok) { this.result = d; this.xp = d.xp || 0; } else { this.error = d.error || d.message || 'That did not work. Try again.'; }
            } catch (e) { this.error = 'No connection. Your words are still here: try again.'; }
            this.busy = false;
        } }">
        <h2 class="box__t">Explain it back</h2>
        <p class="muted">{{ app(\App\Services\ExplainBackService::class)->prompt($activity) }}</p>
        <textarea x-model="text" rows="4" maxlength="2000" class="field mt-3" placeholder="In plain words…" aria-label="Your explanation"></textarea>
        <div class="acts"><button type="button" class="b" :disabled="busy || text.trim().length < 60" @click="send()" x-text="busy ? 'Reading it…' : 'Get feedback'"></button>
            <span class="faint" x-text="text.trim().length < 60 ? (60 - text.trim().length) + ' more letters' : 'It does not change your grade.'"></span></div>
        <p class="weak" x-show="error" x-text="error" x-cloak></p>
        <template x-if="result">
            <div class="says-it mt-3">
                <p><b x-text="result.score + ' of 5. ' + (result.verdict || '')"></b> <span class="faint" x-show="xp > 0" x-text="'+' + xp + ' XP'"></span></p>
                <p x-show="result.strengths && result.strengths.length" x-text="'Strong: ' + (result.strengths || []).join('. ')"></p>
                <p x-show="result.missing && result.missing.length" x-text="'Missing: ' + (result.missing || []).join('. ')"></p>
                <p x-show="result.tip" x-text="'Tip: ' + result.tip"></p>
            </div>
        </template>
    </section>
@endif

@if($links->isNotEmpty())
    <section class="box" id="resources">
        <div class="box__head"><h2>Read more</h2><span class="end">If you want to go further</span></div>
        <ul class="checks">
            @foreach($links as $r)
                @php $u = (string) $r['content']; $v = preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i', $u, $hit) ? $hit[1] : null; @endphp
                @if($v)
                    <li class="vid" x-data="{ on: false }"><i>@include('portal.i', ['i' => 'play'])</i>
                        <span><b>{{ $r['title'] ?? 'Video' }}</b><small>YouTube</small></span>
                        <button type="button" class="text-link" @click="on = !on" x-text="on ? 'Close' : 'Watch here'"></button>
                        <template x-if="on"><div class="vid__f"><iframe src="https://www.youtube-nocookie.com/embed/{{ $v }}?rel=0&autoplay=1" title="{{ $r['title'] ?? 'Video' }}" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe></div></template>
                    </li>
                @else
                    <li><i>@include('portal.i', ['i' => 'link'])</i><span><b>{{ $r['title'] ?? $u }}</b><small>{{ parse_url($u, PHP_URL_HOST) ?: 'I-NNOVA Kickstarter' }}</small></span><a class="text-link" href="{{ $u }}" target="_blank" rel="noopener">Open</a></li>
                @endif
            @endforeach
        </ul>
    </section>
@endif

@if($activity->is_chained && ($activity->chainParent || $activity->chainChildren->isNotEmpty()))
    @php $mine = \App\Models\FellowCurriculumProgress::where('fellow_id', auth()->id())->whereIn('curriculum_activity_id', $activity->chain->pluck('id'))->get()->keyBy('curriculum_activity_id'); @endphp
    <section class="box">
        <div class="box__head"><h2>These lessons belong together</h2></div>
        <ul class="checks">
            @foreach($activity->chain as $x)
                @php $ok = $mine->get($x->id)?->status === \App\Enums\CurriculumStatus::COMPLETED; @endphp
                <li class="{{ $ok ? 'is-ok' : '' }}"><i aria-hidden="true">@include('portal.i', ['i' => $ok ? 'check' : 'circle'])</i><span><b>{{ $x->title }}</b>@if($x->id === $activity->id)<small>You are here</small>@endif</span>@if($x->id !== $activity->id)<a class="text-link" href="{{ route('curriculum.activity.show', $x) }}">Open</a>@endif</li>
            @endforeach
        </ul>
    </section>
@endif

<div id="lesson-feedback" class="clear-it" x-data="{ choice: {{ Js::from($myFeedback ? ($myFeedback->is_clear ? '1' : '0') : null) }}, editing: {{ $myFeedback ? 'false' : 'true' }} }">
    <p x-show="!editing" @if(!$myFeedback) x-cloak @endif>You said this lesson was <b x-text="choice === '1' ? 'clear' : 'not clear enough'"></b>. Thank you. <button type="button" class="text-link" @click="editing = true">Change</button></p>
    <form x-show="editing" @if($myFeedback) x-cloak @endif x-ref="f" method="POST" action="{{ route('curriculum.activity.feedback', $activity) }}">
        @csrf
        <span>Was this lesson clear?</span>
        <label class="b b--s"><input type="radio" name="is_clear" value="1" class="sr" x-model="choice" @change="$nextTick(() => $refs.f.requestSubmit())" required>Yes</label>
        <label class="b b--s" :class="choice === '0' && 'is-on'"><input type="radio" name="is_clear" value="0" class="sr" x-model="choice">Not really</label>
        <span x-show="choice === '0'" x-cloak class="clear-it__more"><textarea name="comment" rows="2" maxlength="1000" class="field" placeholder="What was confusing or missing? One line helps us fix it." aria-label="What was confusing">{{ $myFeedback?->comment }}</textarea><button class="b">Send</button></span>
    </form>
</div>
