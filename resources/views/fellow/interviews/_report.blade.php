{{-- The scorecard, for the fellow: the result, the one thing to work on, every part, and every question with what a strong answer has. AI and fellow text is always escaped. The reviewer's version is partials/interview/report. --}}
@php
    $md = fn ($t) => \App\Support\SafeMarkdown::render($t);
    $card = (array) ($interview->scorecard ?? []);
    $score = $interview->score !== null ? (float) $interview->score : null;
    $pass = (int) ($card['pass_mark'] ?? $interview->context['pass_mark'] ?? 70);
    $warm = $interview->isWarmUp();
    $behind = !empty($behind); // the reviewer saw this one and asks for a new one
    $passed = $interview->reached($pass) && !$behind;
    $wait = $interview->waitsForScore();
    $shown = $score !== null ? rtrim(rtrim(number_format($score, 1), '0'), '.') : null;
    $parts = collect((array) ($card['dimensions'] ?? []))->sortBy(fn ($d) => (int) ($d['score'] ?? 0))->values();
    $answers = collect((array) ($interview->responses ?? []));
    $questions = !empty($card['questions']) ? $card['questions'] : collect((array) ($interview->plan['items'] ?? []))->map(fn ($i) => ['n' => $i['n'], 'round' => $i['round_label'] ?? '', 'question' => $i['question'], 'strong_answer' => null, 'assessment' => null, 'asked' => false])->all();
    $talk = (array) ($interview->communication_metrics ?? []);
    $pace = isset($talk['words_per_minute']) ? (int) $talk['words_per_minute'] : null;
    $time = fn (int $s) => $s < 60 ? $s . ' ' . Str::plural('second', $s) : intdiv($s, 60) . ':' . sprintf('%02d', $s % 60) . ' minutes';
    $how = fn ($r) => match (true) { !empty($r['skipped']) => 'skipped', in_array($r['answer_mode'] ?? '', ['sql', 'code'], true) => 'in the editor', ($r['explanation_mode'] ?? '') === 'typed' => 'typed', default => 'spoken' };
@endphp

@if($score === null)
    <section class="box asker"><div><h2>{{ $wait ? 'Your scorecard comes later' : 'Not scored' }}</h2><p class="muted">{{ ['later' => 'Your answers are saved. The scoring did not work just now, and it is tried again by itself. You get a message when it is ready, and you do not have to do anything.', 'person' => 'Your answers are saved. The automatic scoring did not work, so a person on the team gives the score. You get a message, and you do not have to do anything.'][$wait] ?? 'This interview has no score and does not count.' }}</p></div></section>
@else
    <section class="box result">
        <div class="result__d {{ $passed ? 'is-ok' : '' }}" data-seen style="--v: {{ round($score / 100, 3) }}; --p: {{ round($pass / 100, 3) }}"><svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52"/><circle class="result__v" cx="60" cy="60" r="52" pathLength="100"/>@unless($warm)<circle class="result__p" cx="60" cy="60" r="52" pathLength="100"/>@endunless</svg><p><b>{{ $shown }}</b><small>of 100</small></p></div>
        <div class="result__t">
            <h2>{{ $behind ? 'Your reviewer asks for a new one' : ($warm ? ($passed ? 'Your warm-up is done' : 'Too few answers to count') : ($passed ? ($interview->is_practice ? 'That would have passed' : 'Passed') : ($score >= $pass - 10 ? 'So close' : 'Not there yet'))) }}</h2>
            <p class="muted">@if($behind)This one is behind you. Read in the lesson what your reviewer wrote, then take it again: the new one counts.@elseif($warm){{ $passed ? 'It counts, whatever the score: a warm-up has no pass mark. From the next interview on there is one, so use the points below.' : 'You answered ' . implode(' of ', $interview->answeredCount()) . ' questions. When you answer at least half of them, it counts, whatever the score. ' . (empty($standing['passed']) ? 'You can take it again now.' : 'A later try counts.') }}@else{{ $passed ? '' : (int) ceil($pass - $score) . ' points were missing. ' }}The pass mark is {{ $pass }}.@endif @if($interview->hire_signal && !$warm && !$behind) An employer would say: <b class="ink">{{ \App\Services\Interview\BlueprintService::signalLabel($interview->hire_signal) }}</b>.@endif @if(($card['by'] ?? 'ai') !== 'ai') Scored by {{ ($card['by'] ?? '') === 'mentor' ? 'your mentor' : 'a reviewer' }}{{ !empty($card['mentor']) ? ', ' . $card['mentor'] : '' }}.@endif</p>
            @if(!empty($card['summary']))<div class="lesson-md">{{ $md($card['summary']) }}</div>@endif
        </div>
        @if($passed)<span class="verdict__k" data-kick-says="[]" data-cheer="iv-{{ $interview->id }}"><span>@include('landing.kick', ['id' => 'res', 'full' => true])</span></span>@endif
    </section>
@endif

@if(!empty($card['next_steps']))
    <section class="box nexts"><div class="box__head"><h2>What brings the next points</h2></div><ol>
        @foreach($card['next_steps'] as $step)<li><i>{{ $loop->iteration }}</i><div><div class="lesson-md">{{ $md($step['text']) }}</div>@if(!empty($step['links']))<p class="acts">@foreach($step['links'] as $l)<a class="b b--s" href="{{ $l['url'] }}">@include('portal.i', ['i' => ($l['kind'] ?? '') === 'practice' ? 'flask' : 'book']){{ $l['title'] }}</a>@endforeach</p>@endif</div></li>@endforeach
    </ol></section>
@endif

@if($parts->isNotEmpty())
    <section class="box"><div class="box__head"><h2>Your scorecard</h2><span class="end">the weakest part first</span></div><ul class="parts">
        @foreach($parts as $d)
            <li><details @if($loop->first) open @endif><summary><b>{{ $d['label'] ?? $d['key'] }}</b><i class="{{ (int) ($d['score'] ?? 0) >= 70 ? 'is-ok' : '' }}"><u style="width: {{ max(3, min(100, (int) ($d['score'] ?? 0))) }}%"></u></i><span>{{ isset($d['level']) ? $d['level'] . ' of 4' : (isset($d['out_of_10']) ? $d['out_of_10'] . ' of 10' : (int) ($d['score'] ?? 0)) }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                <div class="parts__in">@if(!empty($d['level_text']))<p>{{ $d['level_text'] }}</p>@endif @if(!empty($d['comment']))<div class="lesson-md muted">{{ $md($d['comment']) }}</div>@endif @foreach((array) ($d['evidence'] ?? []) as $q)<blockquote>You said: "{{ $q }}"</blockquote>@endforeach</div></details></li>
        @endforeach
    </ul></section>
@endif

@if(!empty($card['strengths']) || !empty($card['improvements']))
    <div class="two two--even">
        @foreach([['strengths', 'What went well', 'check', 'is-ok'], ['improvements', 'What to change', 'arrow', '']] as [$k, $t, $i, $c])
            @if(!empty($card[$k]))<section class="box side"><div class="box__head"><h2>{{ $t }}</h2></div><ul class="points">@foreach((array) $card[$k] as $item)<li class="{{ $c }}">@include('portal.i', ['i' => $i])<div class="lesson-md">{{ $md($item) }}</div></li>@endforeach</ul></section>@endif
        @endforeach
    </div>
@endif

@if(!empty($card['questions']) || $answers->isNotEmpty())
    <section class="box"><div class="box__head"><h2>Question by question</h2></div><ol class="qa">
        @foreach($questions as $q)
            @php $mine = $answers->where('item', $q['n'])->values(); @endphp
            @if(!($q['asked'] ?? true) && $mine->isEmpty()) @continue @endif
            <li><details @if($loop->first) open @endif><summary><i>{{ $q['n'] }}</i><span>{{ Str::limit(\App\Support\LessonMarkdown::plain((string) ($mine->first()['question'] ?? $q['question']), 400), 130) }}</span><small>{{ $q['round'] }}</small>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                <div class="qa__in">
                    @foreach($mine as $r)
                        @if(($r['kind'] ?? 'main') === 'follow_up')<div class="lesson-md qa__q"><b>Then:</b> {{ $md($r['question']) }}</div>@elseif(mb_strlen((string) $r['question']) > 120)<div class="lesson-md qa__q">{{ $md($r['question']) }}</div>@endif
                        <p class="faint qa__h">Your answer, {{ $how($r) }}{{ isset($r['time_taken_seconds']) ? ', ' . $time((int) $r['time_taken_seconds']) : '' }}{{ !empty($r['late']) ? ', after the time' : '' }}</p>
                        @if(!empty($r['code']))<pre class="sb-out">{{ $r['code'] }}</pre>@endif
                        @if(trim((string) ($r['answer'] ?? '')) !== '')<p class="qa__me">{{ $r['answer'] }}</p>@elseif(!empty($r['skipped']))<p class="faint">You skipped it.</p>@endif
                    @endforeach
                    @if(!empty($q['assessment']))<div class="lesson-md muted">{{ $md($q['assessment']) }}</div>@endif
                    @if(!empty($q['strong_answer']))<div class="strong"><b>What a strong answer includes</b><div class="lesson-md">{{ $md($q['strong_answer']) }}</div></div>@endif
                </div></details></li>
        @endforeach
    </ol></section>
@endif

@if(isset($talk['spoken_answers']) || $interview->engine_version)
    <div class="two two--even">
        @if(isset($talk['spoken_answers']))
            <section class="box side"><div class="box__head"><h2>How you spoke</h2></div><div class="box__in">
                @if($pace)<div class="pace" style="--v: {{ max(0, min(100, round(($pace - 60) / 140 * 100))) }}%"><span></span><i></i></div><p><b class="ink">{{ $pace }} words a minute.</b> <span class="muted">{{ $pace < 105 ? 'Slow: that often means searching for words. Practise the first sentence of each answer.' : ($pace > 165 ? 'Fast: give the listener time. Stop after each point.' : 'A pace that is easy to follow.') }}</span></p>@endif
                <p class="muted small-t">{{ (int) ($talk['filler_words'] ?? 0) }} filler {{ Str::plural('word', (int) ($talk['filler_words'] ?? 0)) }} (um, like, you know). A short silence sounds better.</p>
                <p class="muted small-t">{{ (int) $talk['spoken_answers'] }} answers spoken, {{ (int) ($talk['typed_answers'] ?? 0) }} typed.</p>
            </div></section>
        @endif
        @if($interview->engine_version)
            <section class="box side"><div class="box__head"><h2>What your reviewer sees</h2></div><div class="box__in"><p>{{ \App\Services\Interview\IntegrityAnalyzer::summaryForFellow((array) ($interview->integrity ?? [])) }}</p><p class="faint small-t">Nothing here fails an interview on its own. A person looks at it together with your answers.</p></div></section>
        @endif
    </div>
@endif
