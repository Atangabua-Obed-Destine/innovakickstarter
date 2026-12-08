{{-- Reviewer help for the "Communication" rubric criterion: the track's communication standard as a checklist
     (for the written work and the Show & Tell video), and the fellow's spoken practice for this chapter. Expects $progress. --}}
@php
    $activity = $progress->curriculumActivity;
    $commIndex = collect((array) $activity->evaluation_rubric)->search(fn ($c) => strcasecmp(trim((string) ($c['criterion'] ?? '')), 'Communication') === 0);
    $language = app(\App\Services\Language\LanguageService::class);
    $content = $commIndex !== false ? $language->content($activity->track) : null;
@endphp
@if($commIndex !== false && $content)
    @php
        $chapter = $language->unitOf($activity);
        $speeches = \App\Models\Language\LanguageSpeech::where('fellow_id', $progress->fellow_id)->where('track_id', $activity->track_id)->where('chapter', $chapter)->orderBy('id')->get();
        $labels = $content['rating_labels'] ?? [];
        $check = $language->bestCheck($progress->fellow, $activity->track, $chapter);
    @endphp
    <div class="mb-4 rounded-lg p-4" style="background: rgba(99,102,241,.06); border: 1px solid rgba(129,140,248,.3);">
        <p class="text-white font-semibold">🎙️ Scoring "Communication" ({{ $activity->evaluation_rubric[$commIndex]['weight'] ?? 15 }}%)</p>
        <p class="text-dark-400 text-sm mt-1">Judge the written work and the Show &amp; Tell video together on these six parts. Score 90+ when all six are clearly professional, 70 when most are, 50 when it is understandable but vague or jargon-heavy, below 40 when the reader cannot follow.</p>
        <ul class="mt-3 space-y-1">
            @foreach($content['standard'] ?? [] as $d)
                <li class="text-sm text-dark-300"><b class="text-white">{{ $d['label'] }}:</b> {{ $d['what_it_means'] }}</li>
            @endforeach
        </ul>
        <div class="mt-3 text-sm text-dark-300">
            <p><b class="text-white">Key-word check, chapter {{ $progress->fellow ? $language->label($progress->fellow, $activity->track, $chapter) : $chapter }}:</b> {{ $check ? $check->percent() . '%' . ($check->passed ? ' (passed)' : ' (not passed)') : 'not taken' }}</p>
            @if($speeches->isEmpty())
                <p class="mt-1"><b class="text-white">Spoken moment:</b> none yet.</p>
            @else
                @php $last = $speeches->last(); @endphp
                <p class="mt-1"><b class="text-white">Spoken moment:</b> {{ $speeches->count() }} attempt(s); first {{ $labels[(string) max(1, (int) round($speeches->first()->overall))] ?? '' }} ({{ number_format($speeches->first()->overall, 1) }}), latest {{ $labels[(string) max(1, (int) round($last->overall))] ?? '' }} ({{ number_format($last->overall, 1) }}){{ $last->mode === 'typed' ? ', typed (microphone not used)' : '' }}. AI-rated practice: a guide, not a grade.</p>
                <details class="mt-1">
                    <summary class="cursor-pointer text-primary-300">Read the latest transcript</summary>
                    <p class="mt-2 text-dark-300" style="white-space: pre-line;">{{ $last->transcript }}</p>
                </details>
            @endif
        </div>
    </div>
@endif
