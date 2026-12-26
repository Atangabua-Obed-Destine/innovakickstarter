{{--
    One lesson, from opening it to its result. The page follows the lesson's own way (LessonShape::way): a notebook
    lesson has other stages than a lab, a cloud project or an interview.
    @param array $desk from LessonDeskService::forLesson()
--}}
@extends('layouts.app')

@section('title', $activity->title)
@section('crumb', $activity->title)
@section('deep', '1')

@php
    use App\Enums\CurriculumStatus;
    use App\Support\LessonShape;

    $state = $desk['state'];
    $kind = LessonShape::kind($activity);
    $isInterviewActivity = $activity->requiresInterviewSession();
    $working = in_array($state, ['going', 'late', 'back'], true);
    $hold = !$orientationRequired && ($working || $state === 'open') ? \App\Support\Portal::hold(auth()->user()) : null; // work can't start or be sent
    $opened = !in_array($state, ['locked', 'open'], true);
    $mentor = app(\App\Services\MentorService::class)->persona($activity->track);
    $first = fn (?string $name) => preg_match('/^(Mr|Mrs|Ms|Dr)\.?\s+(\S+)/', (string) $name, $m) ? $m[1] . '. ' . $m[2] : explode(' ', (string) $name)[0];

    // What was sent, and later versions of approved work.
    $hasSubmission = $progress && is_array($progress->evidence) && $progress->evidence !== [] && empty($progress->evidence['interview']) /* an interview sent itself, with a note for the reviewer */ && !in_array($state, ['locked', 'open', 'going'], true);
    $updates = $progress ? $progress->submissionUpdates()->with('reviewer:id,name')->get() : collect();
    $pendingUpdate = $updates->firstWhere('status', 'pending');
    $lastReviewedUpdate = $updates->first(fn ($u) => $u->status !== 'pending');
    $canUpdate = $state === 'done' && !$isInterviewActivity;

    // Interviews.
    $interviewConfig = $activity->interview_config ?? [];
    $interviewSessions = $linkedInterviews ?? collect();
    $completedSessions = $interviewSessions->filter(fn ($s) => ($s->status->value ?? $s->status) === 'completed' && $s->score !== null && !$s->is_practice);
    $bestScore = (float) ($interviewStanding['best_score'] ?? 0);
    $requiredCount = $interviewStanding['required'] ?? ($interviewConfig['count'] ?? 1);
    $minScore = $interviewStanding['pass_mark'] ?? ($interviewConfig['min_score'] ?? 70);
    $activeSession = $interviewSessions->first(fn ($s) => in_array($s->status->value ?? $s->status, ['in_progress', 'scheduled', 'pending'], true));

    // The lesson text in the order it is used: first what to know, then the work, then what to send.
    $sections = collect($lessonSections ?? []);
    $sendText = $sections->first(fn ($s) => $s['kind'] === 'text' && preg_match('/what to submit|submission/i', (string) $s['title']));
    $rest = $sections->reject(fn ($s) => $s === $sendText)->values();
    $from = $rest->search(fn ($s) => $s['kind'] !== 'text' || $s['refers']);
    $learn = $from === false ? $rest : $rest->take($from);
    $work = $from === false ? collect() : $rest->slice($from)->values();
    $allKeys = \App\Support\LessonSteps::keys($lessonSections);
    $checked = array_values(array_intersect((array) $progress?->checked_steps, $allKeys));
    $files = collect((array) $activity->resources)->filter(fn ($r) => is_array($r) && ($r['type'] ?? '') === 'file' && ($r['content'] ?? '') !== '')->values();
    $links = collect((array) $activity->resources)->map(fn ($r) => is_array($r) ? $r : ['type' => 'link', 'title' => null, 'content' => $r])->reject(fn ($r) => ($r['type'] ?? '') === 'file' || ($r['content'] ?? '') === '')->values();

    $realLab = $sandbox && (!empty($sandbox['terminal']) || !empty($sandbox['dataset']) || !empty($sandbox['iam']));
    $found = collect($labQuestions)->where('found', true)->count();
    $due = $progress?->deadline_at;
    $left = $due ? (int) now()->startOfDay()->diffInDays($due->copy()->startOfDay(), false) : null;
    $dueSays = $due ? 'due ' . ($left === 0 ? 'today' : ($left === 1 ? 'tomorrow' : $due->format('l j F'))) . ($left > 1 ? ", {$left} days left" : '') : null;
    $stepCount = $desk['place']['total'] ?? collect($lessonSections)->where('kind', 'steps')->sum(fn ($s) => count($s['items']));

    $line = match ($state) {
        'open' => implode(' · ', array_filter([$isInterviewActivity ? null : ($stepCount ? $stepCount . ' steps' : null), $activity->deadline_days ? $activity->deadline_days . ' days once you start' : null, $activity->points . ' points'])),
        'going' => Str::ucfirst($dueSays ?? 'take the time you need'),
        'late' => 'It was due ' . ($due?->format('j F') ?? 'earlier') . '. ' . (($activity->late_penalty_percent ?? 20) ? 'Late work loses ' . ($activity->late_penalty_percent ?? 20) . '% of its points, so send what you have.' : 'You lose no points for that: send it when it is ready.'),
        'waiting' => 'Sent ' . ($progress->submitted_at?->diffForHumans() ?? 'to the reviewers') . ($desk['review'] ? ". Half of the reviews are done within {$desk['review']}." : '. You get a message when it is reviewed.'),
        'back' => 'Reviewed' . ($progress->reviewer ? ' by ' . $progress->reviewer->name : '') . ($progress->reviewed_at ? ' ' . $progress->reviewed_at->diffForHumans() : '') . '. Fix it and send it again.',
        'done' => implode(' · ', array_filter([$progress->score_awarded ? $progress->score_awarded . ' out of 100' : null, $progress->points_awarded ? '+' . $progress->points_awarded . ' points' : null, $progress->reviewed_at?->diffForHumans()])),
        default => $lockReason ?? 'It opens when the lesson before it is approved.',
    };

    $config = [
        'url' => $progress ? route('curriculum.activity.steps', $activity) : null, 'canTick' => $opened, 'keys' => $allKeys, 'checked' => $checked,
        'steps' => collect($lessonSections)->where('kind', 'steps')->flatMap(fn ($s) => array_column($s['items'], 'key'))->values()->all(),
        'way' => $desk['way'], 'found' => $found, 'working' => $working && $state !== 'back' && !$isInterviewActivity,
        'checks' => array_map(fn ($c) => ['key' => $c['key'], 'done' => $c['done'], 'must' => $c['must'], 'keys' => $c['keys'], 'asks' => $c['asks']], $desk['checks']),
        'names' => (object) collect($lessonSections)->where('kind', 'steps')->flatMap(fn ($s) => $s['items'])->pluck('name', 'key')->all(),
        'answers' => ['id' => $progress?->id, 'was' => $progress ? $activity->id : null, 'url' => $progress ? route('curriculum.activity.answer', $activity) : null, 'open' => $working && !$isInterviewActivity,
            'asks' => (object) ($asks = \App\Support\LessonAnswers::asks($activity)), 'values' => (object) array_intersect_key((array) $progress?->answers, $asks)],
        'lab' => $realLab && $opened, 'doing' => $working, 'tools' => $tools !== [], 'id' => $activity->id, 'sent' => $state === 'waiting' || $pendingUpdate ? $progress->id : null,
    ];
@endphp

@section('content')
<div class="les {{ $kind['kind'] }}" x-data="lesson({{ Js::from($config) }})" :class="split && 'is-split'" data-state="{{ $state }}">
    @include('portal.lesson.top')
    @includeWhen($hold, 'portal.parts.hold')

    <div class="les__body">
        <div class="les__main">
            @include('portal.lesson.status')

            @if($hasSubmission)
                @include('portal.lesson.sent')
            @endif

            {{-- What to know first. Closed once the work has begun, so the steps are what you see when you come back. --}}
            <details class="box learn" id="learn" {{ $checked === [] && in_array($state, ['locked', 'open', 'going', 'late'], true) ? 'open' : '' }}>
                <summary>
                    @include('portal.i', ['i' => 'book'])<span class="learn__t">{{ $isInterviewActivity ? 'What this interview is about' : 'What you learn here' }}</span>
                    <span class="learn__s only-wide">{{ $learn->pluck('title')->filter()->take(4)->implode(' · ') }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])
                </summary>
                <div class="learn__in read">
                    <div class="lesson-md learn__lead">{{ \App\Support\LessonMarkdown::render($activity->description) }}</div>
                    @foreach($learn as $s)
                        @if($s['title'])<h3>{{ $s['title'] }}</h3>@endif
                        <div class="lesson-md">{{ \App\Services\LessonToolService::dress($s['intro']) }}{{ \App\Services\LessonToolService::dress($s['outro']) }}</div>
                    @endforeach
                    @if(!$lessonSections && $activity->instructions)
                        <div class="lesson-md" id="steps">{{ \App\Support\LessonMarkdown::render($activity->instructions) }}</div>
                    @endif
                </div>
            </details>

            @if($stakeholder || $foundationNeeds || $glossary || $why)
                <div class="box knows">
                    @if($stakeholder)
                        <details class="know" id="ticket" {{ $state === 'open' || ($state === 'going' && $checked === []) ? 'open' : '' }}>
                            <summary><span class="face face--s">{{ $stakeholder['initials'] }}</span><span class="know__t"><b>{{ $stakeholder['name'] }} asks for this work</b><small>Ask short questions before you build, like in a real team</small></span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
                            <div class="know__in">@include('partials.lesson.ticket')</div>
                        </details>
                    @endif
                    @if($foundationNeeds)
                        <details class="know" id="basics" {{ collect($foundationNeeds)->contains('checked', true) && !$checked ? 'open' : '' }}>
                            <summary>@include('portal.i', ['i' => 'tent'])<span class="know__t"><b>Before you start: basics this lesson uses</b><small>{{ collect($foundationNeeds)->pluck('title')->implode(', ') }}</small></span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
                            <div class="know__in">@include('partials.lesson.before-you-start', ['needs' => $foundationNeeds])</div>
                        </details>
                    @endif
                    @if($glossary)
                        @php $fresh = collect($glossary)->where('new', true)->count(); @endphp
                        <details class="know" id="key-words">
                            <summary>@include('portal.i', ['i' => 'words'])<span class="know__t"><b>Key words in this lesson</b><small>{{ count($glossary) }} {{ Str::plural('word', count($glossary)) }}{{ $fresh ? ", {$fresh} new in this chapter" : '' }}. Underlined words in the text can be tapped too.</small></span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
                            <div class="know__in">@include('partials.lesson.key-words')</div>
                        </details>
                    @endif
                    @if($why)
                        <details class="know" id="why">
                            <summary>@include('portal.i', ['i' => 'bag'])<span class="know__t"><b>Why employers care</b><small>{{ (int) round($why['skill']['frequency'] * 100) }}% of the {{ $why['role'] ?? 'entry-level' }} adverts we studied ask for {{ $why['skill']['label'] }}</small></span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
                            <div class="know__in">@include('partials.lesson.real-world')</div>
                        </details>
                    @endif
                </div>
            @endif

            {{-- People you do this lesson with --}}
            @if($state !== 'locked' && !empty($squadChapter))
                @include('partials.lesson.squad', ['squad' => $squad, 'squadWaiting' => $squadWaiting])
            @elseif($state !== 'locked' && $activity->is_collaborative)
                <div class="note" id="partner">@include('portal.i', ['i' => 'users'])
                    @if($reviewPartner)
                        <div><p><b>Your review partner is {{ $reviewPartner->name }}</b></p><p class="muted">You review their work and they review yours, as the steps say. Write to them in your cohort channel.</p></div>
                        @if($reviewPartner->github_url)<a class="b" href="{{ $reviewPartner->github_url }}" target="_blank" rel="noopener noreferrer">GitHub profile</a>@endif
                    @else
                        <div><p><b>Your review partner comes soon</b></p><p class="muted">We pair you automatically with the next fellow who reaches this step, and you get a message. After {{ \App\Services\ReviewPartnerService::WAIT_DAYS_BEFORE_ALERT }} days without one, the team chooses a reviewer for you.</p></div>
                    @endif
                </div>
            @endif

            @if($lessonSections)
                @include('partials.lesson.steps', ['sections' => $work, 'canTick' => $opened, 'folded' => in_array($state, ['done', 'waiting'], true)])
            @elseif($quickChecks->isNotEmpty())
                <section class="box box__in" id="steps"><h2 class="box__t">Check what you understood</h2>@foreach($quickChecks as $check)@include('partials.lesson.quick-check', ['check' => $check])@endforeach</section>
            @endif
        </div>

        @if($sandbox)
            <div class="les__lab">@include('partials.lesson.sandbox', ['sandbox' => $sandbox, 'colabUrl' => $colabUrl, 'realLab' => $realLab])</div>
        @endif

        <div class="les__low">
            @if(!empty($labQuestions))
                @include('partials.lesson.lab-questions', ['questions' => $labQuestions])
            @endif
            @if($talk)
                @include('partials.lesson.talk', ['focus' => $talkFocus, 'talks' => $talkHistory])
            @endif
            @if($isInterviewActivity)
                @include('portal.lesson.interviews')
            @else
                @include('portal.lesson.send')
            @endif
            @include('portal.lesson.after')
        </div>

        <aside class="les__side">@include('portal.lesson.facts')</aside>
    </div>

    @include('portal.lesson.strip')
</div>
@if($activity->track)
    @include('partials.mentor.chat', ['track' => $activity->track, 'contextType' => 'activity', 'contextId' => $activity->id, 'button' => false])
@endif
@endsection
