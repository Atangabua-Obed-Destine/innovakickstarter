@extends('layouts.app')

@section('title', $activity->title)

@section('content')
@php
    $statusValue = $progress?->status?->value ?? $progress?->status ?? null;
    $isStarted = in_array($statusValue, ['in_progress', 'submitted', 'peer_review', 'under_review', 'completed', 'rejected', 'overdue']);
    $canSubmit = in_array($statusValue, ['in_progress', 'rejected', 'overdue']);
    $isCompleted = $statusValue === 'completed';
    $isLocked = $statusValue === 'locked';
    $isWaiting = in_array($statusValue, ['submitted', 'peer_review', 'under_review']);

    // What the fellow submitted, and updates to approved work.
    $hasSubmission = $progress && is_array($progress->evidence) && $progress->evidence !== [] && in_array($statusValue, ['submitted', 'peer_review', 'under_review', 'completed', 'rejected', 'overdue'], true);
    $updates = $progress ? $progress->submissionUpdates()->with('reviewer:id,name')->get() : collect();
    $pendingUpdate = $updates->firstWhere('status', 'pending');
    $lastReviewedUpdate = $updates->first(fn ($u) => $u->status !== 'pending');
    $canUpdate = $isCompleted && !$activity->requiresInterviewSession();

    // Interview activity detection
    $isInterviewActivity = $activity->requiresInterviewSession();
    $interviewConfig = $activity->interview_config ?? [];
    $linkedInterviews = $linkedInterviews ?? collect();
    $interviewStanding = $interviewStanding ?? null;

    // Check availability for start button
    // "available" status means progress record exists but activity hasn't been started yet
    $canStart = false;
    $lockReason = null;
    if (!$progress || $statusValue === 'available') {
        try {
            $canStart = $activity->isAvailableFor(auth()->user());
            if (!$canStart) {
                if (!$activity->milestone->isUnlockedFor(auth()->user())) {
                    $lockReason = app(\App\Services\PathwayService::class)->waitsForChoice(auth()->user(), $activity->milestone)
                        ? 'This chapter comes after your pathway. Choose your pathway on the Curriculum page and complete its chapters first.'
                        : 'Complete the previous milestone first to unlock this activity.';
                } elseif (!$activity->prerequisitesMet(auth()->user())) {
                    $lockReason = 'Complete prerequisite activities first.';
                }
            }
        } catch (\Exception $e) {
            $lockReason = 'Unable to determine availability.';
        }
    }

    // Interview-specific computed values
    $interviewSessions = $linkedInterviews;
    // Only scored, non-practice sessions count (abandoned and not-scored ones never do).
    $completedSessions = $interviewSessions->filter(fn($s) => ($s->status->value ?? $s->status) === 'completed' && $s->score !== null && !$s->is_practice);
    $bestScore = (float) ($interviewStanding['best_score'] ?? 0);
    $requiredCount = $interviewStanding['required'] ?? ($interviewConfig['count'] ?? 1);
    $minScore = $interviewStanding['pass_mark'] ?? ($interviewConfig['min_score'] ?? 70);
    $passed = (bool) ($interviewStanding['passed'] ?? false);
    $activeSession = $interviewSessions->filter(fn($s) => in_array($s->status->value ?? $s->status, ['in_progress', 'scheduled', 'pending']))->first();
@endphp

<div class="max-w-4xl mx-auto space-y-6">
    {{-- Breadcrumb --}}
    <div class="flex items-center gap-2 text-dark-400 text-sm">
        <a href="{{ route('curriculum.index') }}" class="hover:text-white transition">📚 Curriculum</a>
        <span class="text-dark-600">/</span>
        <span>{{ $activity->milestone->title ?? 'Milestone' }}</span>
        <span class="text-dark-600">/</span>
        <span class="text-primary-400">{{ Str::limit($activity->title, 40) }}</span>
    </div>

    {{-- ============================================= --}}
    {{-- ACTIVITY HEADER --}}
    {{-- ============================================= --}}
    <div class="card p-6">
        <div class="flex items-start gap-4">
            <div class="w-16 h-16 rounded-xl bg-primary-500/20 flex items-center justify-center text-3xl flex-shrink-0">
                {{ $activity->type?->icon() ?? '📋' }}
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-3 flex-wrap">
                    <h1 class="text-2xl font-bold text-white">{{ $activity->title }}</h1>
                    @if($activity->is_required)
                        <span class="px-2 py-0.5 bg-red-500/20 text-red-400 text-xs rounded-full font-medium">Required</span>
                    @else
                        <span class="px-2 py-0.5 bg-dark-700 text-dark-400 text-xs rounded-full">Optional</span>
                    @endif
                </div>
                <div class="flex items-center gap-3 mt-2 flex-wrap">
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-dark-800 rounded-lg text-sm">
                        <span>{{ $activity->type?->icon() ?? '' }}</span>
                        <span class="text-dark-300">{{ $activity->type?->label() ?? 'Activity' }}</span>
                    </span>
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-dark-800 rounded-lg text-sm">
                        <span>{{ $activity->difficulty_level?->icon() ?? '' }}</span>
                        <span class="text-dark-300">{{ $activity->difficulty_level?->label() ?? '' }}</span>
                    </span>
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-primary-500/10 rounded-lg text-sm text-primary-400 font-medium">
                        🏆 {{ $activity->points }} pts
                    </span>
                    @if($activity->is_collaborative)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-500/10 rounded-lg text-sm text-blue-400">
                            👥 Collaborative
                        </span>
                    @endif
                    @if($activity->requires_video)
                        <a href="#show-tell" class="inline-flex items-center gap-1 px-2.5 py-1 bg-red-500/10 rounded-lg text-sm text-red-400 hover:bg-red-500/20">
                            🎬 Show &amp; Tell video
                        </a>
                    @endif
                    @if($activity->requires_peer_review)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-purple-500/10 rounded-lg text-sm text-purple-400">
                            🔍 Peer Review
                        </span>
                    @endif
                    @if($activity->requires_cross_track)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-500/10 rounded-lg text-sm text-amber-400">
                            🔀 Cross-Track
                        </span>
                    @endif
                </div>
                @if($colabUrl || $sandbox || $quickChecks->isNotEmpty() || !empty($labQuestions))
                    <div class="flex flex-wrap items-center gap-2 mt-4">
                        @if($colabUrl)
                            <a href="{{ $colabUrl }}" target="_blank" rel="noopener" class="btn-primary text-sm px-4 py-2">📓 Open starter notebook in Colab ↗</a>
                        @endif
                        @if($sandbox)
                            <a href="#try-it" class="btn-secondary text-sm px-4 py-2">{{ !empty($sandbox['terminal']) || !empty($sandbox['dataset']) ? '🧪 Open the lab' : '🧪 Try code here' }}</a>
                        @endif
                        @if(!empty($labQuestions))
                            <a href="#lab-questions" class="text-dark-300 text-sm hover:text-white">🚩 {{ count($labQuestions) }} lab {{ Str::plural('question', count($labQuestions)) }}{{ $activity->lab_required ? ' (required)' : '' }}</a>
                        @endif
                        @if($quickChecks->isNotEmpty())
                            <span class="text-dark-400 text-sm">⚡ {{ $quickChecks->count() }} quick {{ Str::plural('check', $quickChecks->count()) }} inside</span>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ============================================= --}}
    {{-- STATUS & ACTION CARD (always visible) --}}
    {{-- ============================================= --}}
    <div class="card overflow-hidden" id="status">
        {{-- Status Colored Top Bar --}}
        <div class="h-1.5
            @if($isCompleted) bg-green-500
            @elseif($canSubmit) bg-blue-500
            @elseif($isWaiting) bg-purple-500
            @elseif($statusValue === 'rejected') bg-red-500
            @elseif($canStart) bg-primary-500
            @else bg-dark-600
            @endif"></div>

        <div class="p-6">
            {{-- COMPLETED STATE --}}
            @if($isCompleted)
            <div class="text-center space-y-3">
                <div class="text-5xl">🎉</div>
                <h3 class="text-xl font-bold text-green-400">Activity Completed!</h3>
                <div class="flex items-center justify-center gap-6 text-sm">
                    @if($progress->score_awarded)
                    <span class="text-dark-300">Score: <span class="text-white font-bold">{{ $progress->score_awarded }}/100</span></span>
                    @endif
                    @if($progress->points_awarded)
                    <span class="text-green-400 font-medium">+{{ $progress->points_awarded }} points earned</span>
                    @endif
                    @if($progress->reviewed_at)
                    <span class="text-dark-500">Reviewed {{ $progress->reviewed_at->diffForHumans() }}</span>
                    @endif
                </div>
                @if($changed)
                <div class="mt-4 p-4 rounded-lg text-left" style="background: rgba(52,211,153,.07);">
                    <p class="text-white font-medium">What this work added to your skills</p>
                    @foreach($changed as $c)<p class="text-dark-200 text-sm mt-1">{{ $c['label'] }}: {{ $c['from'] }}% → <b style="color: #6ee7b7;">{{ $c['to'] }}%</b></p>@endforeach
                    <a href="{{ route('growth.index') }}" class="inline-block mt-2 text-primary-400 hover:text-primary-300 text-sm">See my growth</a>
                </div>
                @endif
                @if($progress->review_notes)
                <div class="mt-4 p-4 bg-green-500/5 border border-green-500/20 rounded-lg text-left">
                    <p class="text-green-400 text-xs font-medium mb-1">Reviewer Feedback</p>
                    <p class="text-dark-300 text-sm">{!! nl2br(e($progress->review_notes)) !!}</p>
                </div>
                @endif

                @if($canUpdate)
                <div class="mt-4 p-4 rounded-lg text-left border border-dark-700 bg-dark-800/40">
                    @if($pendingUpdate)
                        <p class="text-purple-300 font-medium">⏳ Your update is waiting for review</p>
                        <p class="text-dark-400 text-sm mt-1">Sent {{ $pendingUpdate->submitted_at->diffForHumans() }}. Your approved work and your {{ $progress->points_awarded }} points stay as they are until a reviewer looks at it.</p>
                    @else
                        @if($lastReviewedUpdate && $lastReviewedUpdate->status === 'declined')
                            <div class="mb-3 p-3 rounded-lg bg-amber-500/10 border border-amber-500/20">
                                <p class="text-amber-300 text-sm font-medium">Your last update was not accepted ({{ $lastReviewedUpdate->reviewed_at?->diffForHumans() }}). Your approved work stayed as it was.</p>
                                @if($lastReviewedUpdate->review_notes)<p class="text-dark-300 text-sm mt-1">{!! nl2br(e($lastReviewedUpdate->review_notes)) !!}</p>@endif
                            </div>
                        @elseif($lastReviewedUpdate && $lastReviewedUpdate->status === 'accepted')
                            <p class="text-green-400 text-sm mb-3">✓ Your update was accepted {{ $lastReviewedUpdate->reviewed_at?->diffForHumans() }}{{ $lastReviewedUpdate->points_awarded > (int) $lastReviewedUpdate->previous_points ? ': +' . ($lastReviewedUpdate->points_awarded - (int) $lastReviewedUpdate->previous_points) . ' points' : '' }}.</p>
                        @endif
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="text-dark-300 text-sm max-w-xl">Acted on the feedback, or improved your work since? Send an <b class="text-white">updated version</b>. Your approved work and points stay until a reviewer accepts it; an accepted update can raise your score and points, never lower them.</p>
                            <a href="{{ route('curriculum.submit.form', $progress) }}" class="btn-secondary whitespace-nowrap">✏️ Update my work</a>
                        </div>
                    @endif
                </div>
                @endif
            </div>

            {{-- SUBMITTED / WAITING FOR REVIEW --}}
            @elseif($isWaiting)
            <div class="text-center space-y-3">
                <div class="text-5xl">⏳</div>
                <h3 class="text-xl font-bold text-purple-400">
                    {{ $statusValue === 'peer_review' ? 'Awaiting Peer Review' : ($statusValue === 'under_review' ? 'Under Admin Review' : 'Submitted for Review') }}
                </h3>
                <p class="text-dark-400 text-sm">Your submission is being reviewed. You'll be notified once feedback is available.</p>
                @if($progress->submitted_at)
                <p class="text-dark-500 text-xs">Submitted {{ $progress->submitted_at->diffForHumans() }}</p>
                @endif
            </div>

            {{-- IN PROGRESS: INTERVIEW ACTIVITY --}}
            @elseif($isInterviewActivity && $canSubmit)
            @include('fellow.curriculum._interview-panel')

            {{-- IN PROGRESS / CAN SUBMIT (non-interview) --}}
            @elseif($canSubmit)
            <div class="flex items-center justify-between flex-wrap gap-4">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="w-2.5 h-2.5 bg-blue-500 rounded-full animate-pulse"></span>
                        <h3 class="text-lg font-semibold text-blue-400">
                            {{ $statusValue === 'rejected' ? '🔄 Revision Needed' : ($statusValue === 'overdue' ? '⚠️ Overdue: Submit Now' : '🔨 In Progress') }}
                        </h3>
                    </div>
                    @if($progress->deadline_at)
                    <p class="text-dark-400 text-sm">
                        ⏰ Due {{ $progress->deadline_at->format('M d, Y') }}
                        @if($progress->deadline_at->isPast())
                            <span class="text-red-400 font-medium ml-1">
                                ({{ $progress->deadline_at->diffForHumans() }}, {{ $activity->late_penalty_percent ?? 20 }}% late penalty)
                            </span>
                        @else
                            <span class="text-dark-500 ml-1">({{ $progress->deadline_at->diffForHumans() }})</span>
                        @endif
                    </p>
                    @endif
                    @if($statusValue === 'rejected' && $progress->review_notes)
                    <div class="mt-2 p-3 bg-red-500/10 border border-red-500/20 rounded-lg">
                        <p class="text-red-400 text-xs font-medium mb-1">Review Feedback</p>
                        <p class="text-dark-300 text-sm">{!! nl2br(e($progress->review_notes)) !!}</p>
                        <p class="text-dark-500 text-xs mt-1">by {{ $progress->reviewer->name ?? 'Reviewer' }} · {{ $progress->reviewed_at?->diffForHumans() ?? '' }}</p>
                    </div>
                    @endif
                </div>
                <a href="{{ route('curriculum.submit.form', $progress) }}" class="btn-primary text-lg px-8 py-3 flex-shrink-0">
                    {{ $statusValue === 'rejected' ? '📝 Resubmit' : '📤 Submit Work' }}
                </a>
            </div>

            {{-- NOT STARTED YET (can start) --}}
            @elseif($canStart)
            <div class="flex items-center justify-between flex-wrap gap-4">
                <div>
                    <h3 class="text-lg font-semibold text-white mb-1">Ready to Begin!</h3>
                    @if($isInterviewActivity)
                    <p class="text-dark-400 text-sm">
                        🎤 This activity requires completing a <span class="text-purple-400 font-medium">{{ \App\Enums\InterviewType::tryFrom($interviewConfig['type'] ?? 'behavioral')?->label() ?? 'Mock' }} Interview</span>.
                        Clicking start will launch your interview session.
                    </p>
                    <p class="text-dark-500 text-xs mt-1">
                        Minimum score: {{ $minScore }}% · Sessions required: {{ $requiredCount }} · 
                        Mode: {{ ucfirst($interviewConfig['mode'] ?? 'AI') }}
                    </p>
                    @else
                    <p class="text-dark-400 text-sm">Read the instructions below, then start this activity when you're ready.</p>
                    @if($activity->deadline_days)
                    <p class="text-dark-500 text-xs mt-1">⏰ You'll have {{ $activity->deadline_days }} days to complete it once started
                        @if($activity->grace_period_days) (+ {{ $activity->grace_period_days }} day grace period) @endif
                    </p>
                    @endif
                    @endif
                </div>
                @if($orientationRequired)
                    <a href="{{ route('curriculum.orientation') }}" class="btn-primary text-lg px-8 py-3">🪪 Start orientation first</a>
                @else
                <form action="{{ route('curriculum.activity.start', $activity) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-primary text-lg px-8 py-3">
                        {{ $isInterviewActivity ? '🎤 Start Interview' : '🚀 Start Activity' }}
                    </button>
                </form>
                @endif
            </div>
            @if($orientationRequired)
                <p class="text-dark-400 text-sm mt-3">Welcome! Before your first activity, take the 20-minute orientation: meet the team, see the whole path to senior level and plan your weeks.</p>
            @endif

            {{-- LOCKED --}}
            @else
            <div class="text-center space-y-3">
                <div class="text-5xl">🔒</div>
                <h3 class="text-xl font-bold text-dark-400">Activity Locked</h3>
                <p class="text-dark-500 text-sm max-w-md mx-auto">
                    {{ $lockReason ?? 'Complete previous activities or milestones to unlock this one.' }}
                </p>

                {{-- Show what needs to be done --}}
                @if($activity->chain_parent_id)
                <div class="mt-3 p-3 bg-dark-800 rounded-lg inline-flex items-center gap-2 text-sm">
                    <span class="text-dark-400">Requires:</span>
                    <a href="{{ route('curriculum.activity.show', $activity->chain_parent_id) }}"
                       class="text-primary-400 hover:text-primary-300 transition">
                        {{ $activity->chainParent->title ?? 'Previous activity' }} →
                    </a>
                </div>
                @endif

                @if(!empty($activity->prerequisites))
                <div class="mt-3 space-y-1">
                    <p class="text-dark-500 text-xs font-medium">Prerequisites:</p>
                    @foreach($activity->prerequisites as $prereqId)
                    @php $prereq = \App\Models\TrackCurriculumActivity::find($prereqId); @endphp
                    @if($prereq)
                    <a href="{{ route('curriculum.activity.show', $prereq) }}"
                       class="block text-primary-400 hover:text-primary-300 text-sm transition">
                        → {{ $prereq->title }}
                    </a>
                    @endif
                    @endforeach
                </div>
                @endif
            </div>
            @endif
        </div>
    </div>

    @if($understanding)
        @include('partials.lesson.understanding', ['u' => $understanding])
    @endif

    {{-- ============================================= --}}
    {{-- WHAT YOU SUBMITTED (and updates to approved work) --}}
    {{-- ============================================= --}}
    @if($hasSubmission)
    <div class="card p-6" id="my-submission">
        <details {{ $isCompleted && !$pendingUpdate ? '' : 'open' }}>
            <summary class="cursor-pointer flex flex-wrap items-center justify-between gap-2">
                <span class="text-white font-semibold">📄 What you submitted{{ $isCompleted ? ' (approved version)' : '' }}</span>
                <span class="text-dark-500 text-xs">
                    @if($progress->submitted_at) Sent {{ $progress->submitted_at->format('M j, Y H:i') }} @endif
                    @if(($progress->attempt_number ?? 1) > 1) · attempt {{ $progress->attempt_number }} @endif
                </span>
            </summary>
            <div class="mt-4">
                @include('partials.curriculum.submission', ['submission' => $progress, 'activity' => $activity, 'kind' => 'progress', 'fileId' => $progress->id])
            </div>
        </details>

        @if($pendingUpdate)
        <div class="mt-5 pt-5 border-t border-dark-700">
            <p class="text-purple-300 font-semibold">🆕 Your update (waiting for review)</p>
            <p class="text-dark-500 text-xs mb-3">Sent {{ $pendingUpdate->submitted_at->format('M j, Y H:i') }}</p>
            @include('partials.curriculum.submission', ['submission' => $pendingUpdate, 'activity' => $activity, 'kind' => 'update', 'fileId' => $pendingUpdate->id])
        </div>
        @endif

        @php $history = $updates->where('status', '!=', 'pending'); @endphp
        @if($history->isNotEmpty())
        <details class="mt-5 pt-5 border-t border-dark-700">
            <summary class="cursor-pointer text-dark-300 text-sm">🕘 Update history ({{ $history->count() }})</summary>
            <div class="mt-3 space-y-4">
                @foreach($history as $u)
                    <div class="p-3 rounded-lg bg-dark-800/50">
                        <p class="text-sm {{ $u->status === 'accepted' ? 'text-green-400' : 'text-amber-300' }}">
                            {{ $u->status === 'accepted' ? '✓ Accepted' : '✗ Not accepted' }} · sent {{ $u->submitted_at->format('M j, Y') }}, reviewed {{ $u->reviewed_at?->format('M j, Y') }}
                            @if($u->status === 'accepted') · {{ (int) $u->previous_points }} → {{ $u->points_awarded }} points @endif
                        </p>
                        @if($u->review_notes)<p class="text-dark-300 text-sm mt-1">{!! nl2br(e($u->review_notes)) !!}</p>@endif
                        <details class="mt-2">
                            <summary class="cursor-pointer text-xs text-primary-400">{{ $u->status === 'accepted' ? 'See the version it replaced' : 'See the update you sent' }}</summary>
                            <div class="mt-3">
                                @if($u->status === 'accepted')
                                    @php $before = new \App\Models\CurriculumSubmissionUpdate(['evidence' => $u->previous_evidence ?? [], 'submission_notes' => $u->previous_notes]); @endphp
                                    @include('partials.curriculum.submission', ['submission' => $before, 'activity' => $activity, 'kind' => 'update', 'fileId' => $u->id, 'previous' => true])
                                @else
                                    @include('partials.curriculum.submission', ['submission' => $u, 'activity' => $activity, 'kind' => 'update', 'fileId' => $u->id])
                                @endif
                            </div>
                        </details>
                    </div>
                @endforeach
            </div>
        </details>
        @endif
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- INTERVIEW DETAILS (for mock_interview activities) --}}
    {{-- ============================================= --}}
    @if($isInterviewActivity)
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-purple-400">🎤</span> Interview Details
        </h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            <div class="bg-dark-800 rounded-lg p-4 border border-dark-700 text-center">
                <p class="text-dark-400 text-xs mb-1">Interview Type</p>
                <p class="text-white font-semibold text-sm">{{ \App\Enums\InterviewType::tryFrom($interviewConfig['type'] ?? 'behavioral')?->label() ?? 'Behavioral' }}</p>
            </div>
            <div class="bg-dark-800 rounded-lg p-4 border border-dark-700 text-center">
                <p class="text-dark-400 text-xs mb-1">Mode</p>
                <p class="text-white font-semibold text-sm">
                    {{ ($interviewConfig['mode'] ?? 'ai') === 'ai' ? '🤖 AI-Powered' : (($interviewConfig['mode'] ?? '') === 'human' ? '👤 Human' : '👥 Peer') }}
                </p>
            </div>
            <div class="bg-dark-800 rounded-lg p-4 border border-dark-700 text-center">
                <p class="text-dark-400 text-xs mb-1">Min. Score</p>
                <p class="text-amber-400 font-bold text-lg">{{ $minScore }}%</p>
            </div>
            <div class="bg-dark-800 rounded-lg p-4 border border-dark-700 text-center">
                <p class="text-dark-400 text-xs mb-1">Required Sessions</p>
                <p class="text-primary-400 font-bold text-lg">{{ $requiredCount }}</p>
            </div>
        </div>

        @if(!empty($interviewConfig['difficulty']))
        <div class="flex items-center gap-2 text-sm text-dark-400">
            <span>Difficulty:</span>
            <span class="px-2 py-0.5 rounded-full text-xs font-medium
                {{ $interviewConfig['difficulty'] === 'beginner' ? 'bg-green-500/10 text-green-400' : 
                  ($interviewConfig['difficulty'] === 'advanced' ? 'bg-red-500/10 text-red-400' : 'bg-amber-500/10 text-amber-400') }}">
                {{ ucfirst($interviewConfig['difficulty']) }}
            </span>
        </div>
        @endif
    </div>

    {{-- Interview Session History --}}
    @if($interviewSessions->count() > 0)
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-indigo-400">📊</span> Your Interview Sessions
        </h3>
        <div class="space-y-3">
            @foreach($interviewSessions as $session)
            @php
                $sessionStatus = $session->status->value ?? $session->status ?? 'unknown';
                $sessionScore = $session->score !== null ? (float) $session->score : null;
                $sessionPassed = $sessionScore !== null && $sessionScore >= $minScore;
                if ($sessionStatus === 'completed' && $sessionScore === null) {
                    $sessionStatus = $session->scoring_status === 'queued' ? 'scoring' : 'not_scored';
                }
                if ($sessionStatus === 'cancelled' && $session->cancellation_reason === 'abandoned') {
                    $sessionStatus = 'abandoned';
                }
            @endphp
            <div class="flex items-center gap-4 p-4 bg-dark-800 rounded-lg border border-dark-700 hover:border-dark-600 transition">
                <div class="w-10 h-10 rounded-full flex items-center justify-center text-lg flex-shrink-0
                    {{ $sessionStatus === 'completed' ? ($sessionPassed ? 'bg-green-500/10 border border-green-500/30' : 'bg-red-500/10 border border-red-500/30') : 
                       ($sessionStatus === 'in_progress' ? 'bg-blue-500/10 border border-blue-500/30' : 'bg-dark-700') }}">
                    @if($sessionStatus === 'completed')
                        {{ $sessionPassed ? '✅' : '❌' }}
                    @elseif($sessionStatus === 'in_progress')
                        🎤
                    @elseif($sessionStatus === 'scheduled')
                        📅
                    @else
                        ⏸️
                    @endif
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2">
                        <p class="text-white text-sm font-medium">
                            {{ $session->type?->label() ?? 'Interview' }} Session
                        </p>
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium
                            {{ $sessionStatus === 'completed' ? ($sessionPassed ? 'bg-green-500/10 text-green-400' : 'bg-red-500/10 text-red-400') :
                               ($sessionStatus === 'in_progress' ? 'bg-blue-500/10 text-blue-400' : 'bg-dark-700 text-dark-400') }}">
                            {{ ['not_scored' => 'Not scored', 'scoring' => 'Scoring…', 'abandoned' => 'Abandoned (does not count)', 'no_show' => 'Missed'][$sessionStatus] ?? ucfirst(str_replace('_', ' ', $sessionStatus)) }}
                        </span>
                    </div>
                    <p class="text-dark-400 text-xs mt-0.5">
                        {{ $session->created_at?->format('M d, Y \a\t g:i A') ?? 'Pending' }}
                        @if($session->duration_minutes)
                            · {{ $session->duration_minutes }} min
                        @endif
                    </p>
                </div>
                <div class="flex items-center gap-3 flex-shrink-0">
                    @if($sessionStatus === 'completed')
                    <div class="text-right">
                        <p class="text-lg font-bold {{ $sessionPassed ? 'text-green-400' : 'text-red-400' }}">{{ round($sessionScore) }}/100</p>
                        <p class="text-dark-500 text-xs">{{ $sessionPassed ? 'Passed' : 'Below ' . $minScore }}</p>
                    </div>
                    @endif
                    @if(in_array($sessionStatus, ['completed', 'in_progress', 'scoring', 'not_scored', 'scheduled', 'pending']))
                    @php
                        $sessionLink = $sessionStatus === 'in_progress' && $session->mode === \App\Enums\InterviewMode::AI
                            ? route('interviews.room', $session)
                            : route('interviews.show', $session);
                    @endphp
                    <a href="{{ $sessionLink }}"
                       class="text-primary-400 hover:text-primary-300 text-sm font-medium transition">
                        {{ $sessionStatus === 'in_progress' ? 'Continue →' : 'Review →' }}
                    </a>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif
    @endif

<style>
    .lesson-md { color: rgb(203 213 225); font-size: 0.9rem; line-height: 1.65; }
    .lesson-md > * + * { margin-top: 0.75rem; }
    .lesson-md h1, .lesson-md h2, .lesson-md h3, .lesson-md h4 { color: #fff; font-weight: 600; margin-top: 1.25rem; }
    .lesson-md h1 { font-size: 1.25rem; } .lesson-md h2 { font-size: 1.125rem; } .lesson-md h3, .lesson-md h4 { font-size: 1rem; }
    .lesson-md ul { list-style: disc; padding-left: 1.4rem; } .lesson-md ol { list-style: decimal; padding-left: 1.4rem; }
    .lesson-md li + li { margin-top: 0.3rem; } .lesson-md li > ul, .lesson-md li > ol { margin-top: 0.3rem; }
    .lesson-md strong { color: #fff; font-weight: 600; }
    .lesson-md a { color: rgb(96 165 250); text-decoration: underline; }
    .lesson-md code { background: rgba(148, 163, 184, 0.15); border-radius: 4px; padding: 0.1rem 0.35rem; font-size: 0.85em; color: rgb(226 232 240); overflow-wrap: break-word; }
    .lesson-md pre { background: rgba(2, 6, 23, 0.6); border: 1px solid rgba(148, 163, 184, 0.2); border-radius: 8px; padding: 0.85rem 1rem; overflow-x: auto; }
    .lesson-md pre code { background: none; padding: 0; font-size: 0.82rem; line-height: 1.55; }
    .lesson-md blockquote { border-left: 3px solid rgba(96, 165, 250, 0.6); padding-left: 0.9rem; color: rgb(148 163 184); }
    .lesson-md table { width: 100%; border-collapse: collapse; font-size: 0.85rem; display: block; overflow-x: auto; }
    .lesson-md th, .lesson-md td { border: 1px solid rgba(148, 163, 184, 0.25); padding: 0.35rem 0.6rem; text-align: left; }
    .lesson-md hr { border-color: rgba(148, 163, 184, 0.25); }
</style>
    {{-- ============================================= --}}
    {{-- REVIEW PARTNER (collaborative activities) --}}
    {{-- ============================================= --}}
    @if(!empty($squadChapter) && !$isLocked && $progress)
        @include('partials.lesson.squad', ['squad' => $squad, 'squadWaiting' => $squadWaiting])
    @elseif($activity->is_collaborative && !$isLocked && $progress)
    <div class="card p-6 border border-blue-500/30">
        <h3 class="text-white font-semibold text-lg mb-2 flex items-center gap-2"><span class="text-blue-400">👥</span> Your review partner</h3>
        @if(!empty($reviewPartner))
            <p class="text-dark-200"><span class="text-white font-semibold">{{ $reviewPartner->name }}</span>@if($reviewPartner->github_url) · <a href="{{ $reviewPartner->github_url }}" target="_blank" rel="noopener noreferrer" class="text-primary-400 hover:text-primary-300 underline">GitHub profile</a>@endif</p>
            <p class="text-dark-400 text-sm mt-1">You review their work and they review yours, following the steps below. Contact them through your cohort channel if you need to.</p>
        @else
            <p class="text-dark-300 text-sm">We pair you automatically with the next fellow who reaches this step, and you'll get a notification. If nobody is matched within {{ \App\Services\ReviewPartnerService::WAIT_DAYS_BEFORE_ALERT }} days, the I-NNOVA team assigns you a reviewer.</p>
        @endif
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- DESCRIPTION --}}
    {{-- ============================================= --}}
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-primary-400">📖</span> Description
        </h3>
        <div class="lesson-md">
            {{ \App\Support\LessonMarkdown::render($activity->description) }}
        </div>
    </div>

    @if(!empty($foundationNeeds))
        @include('partials.lesson.before-you-start', ['needs' => $foundationNeeds])
    @endif
    @if(!empty($glossary))
        @include('partials.lesson.key-words', ['glossary' => $glossary])
    @endif
    @if($stakeholder)
        @include('partials.lesson.ticket', ['activity' => $activity, 'progress' => $progress, 'stakeholder' => $stakeholder])
    @endif
    @if($why)
        @include('partials.lesson.real-world', ['why' => $why])
    @endif

    {{-- ============================================= --}}
    {{-- INSTRUCTIONS (interactive steps when the lesson has them) --}}
    {{-- ============================================= --}}
    <div id="steps"></div>
    @if($lessonSections)
        @include('partials.lesson.steps', ['sections' => $lessonSections, 'canTick' => $isStarted, 'quickChecks' => $quickChecks])
    @elseif($quickChecks->isNotEmpty())
        <div class="card p-6 space-y-3">
            <h3 class="text-white font-semibold text-lg">⚡ Check your understanding</h3>
            @foreach($quickChecks as $check)
                @include('partials.lesson.quick-check', ['check' => $check])
            @endforeach
        </div>
    @endif
    @if($sandbox)
        @include('partials.lesson.sandbox', ['sandbox' => $sandbox, 'colabUrl' => $colabUrl])
    @endif
    @if(!empty($labQuestions))
        @include('partials.lesson.lab-questions', ['questions' => $labQuestions, 'progress' => $progress, 'activity' => $activity])
    @endif
    @if($activity->instructions && !$lessonSections)
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-blue-400">📋</span> Step-by-Step Instructions
        </h3>
        <div class="lesson-md">
            {{ \App\Support\LessonMarkdown::render($activity->instructions) }}
        </div>
    </div>
    @endif

    {{-- TALK IT THROUGH (a short spoken conversation with someone from the track's team) --}}
    @if($talk)
        @include('partials.lesson.talk', ['talk' => $talk, 'focus' => $talkFocus, 'talks' => $talkHistory])
    @endif

    {{-- SPEAK LIKE A PRO (chapter projects: key-word check + spoken moment before submitting) --}}
    @php $speakGate = $progress ? app(\App\Services\Language\LanguageService::class)->gate(auth()->user(), $activity) : null; @endphp
    @if($speakGate)
        @include('partials.lesson.speak-gate', ['gate' => $speakGate, 'settings' => app(\App\Services\Language\LanguageService::class)->settings($activity->track)])
    @endif

    {{-- SHOW & TELL VIDEO (chapter projects) --}}
    @if($activity->requires_video)
    <div class="card p-6" id="show-tell" style="border-color: rgba(239,68,68,.3);">
        <h3 class="text-white font-semibold text-lg mb-1 flex items-center gap-2">🎬 Show &amp; Tell video</h3>
        @if($progress?->show_tell_video)
            <p class="text-dark-400 text-sm mb-4">Your video for this project. Recruiters and classmates can watch you explain real work.</p>
            <div style="max-width: 560px;">@include('partials.lesson.show-tell-video', ['video' => $progress->show_tell_video])</div>
        @else
            <p class="text-dark-400 text-sm mb-4">This is the chapter project, so you will also <b class="text-white">explain it on video</b>: 2 to 4 minutes, your screen and your voice (face optional), published <b class="text-white">Public</b> on your own YouTube channel. You paste the link when you submit. Plan it while you work: it is much easier to explain something you understood step by step.</p>
            <details class="rounded-lg bg-dark-800/60 p-4">
                <summary class="cursor-pointer text-white font-medium">How to make and publish your video</summary>
                <div class="mt-4">@include('partials.lesson.show-tell-guide', ['activity' => $activity])</div>
            </details>
        @endif
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- WHAT TO SUBMIT (Evidence Requirements) --}}
    {{-- ============================================= --}}
    @if($activity->evidence_requirements && count($activity->evidence_requirements) > 0)
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-green-400">📎</span> What to Submit
        </h3>
        <p class="text-dark-400 text-sm mb-4">You'll need to provide the following evidence when submitting:</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach($activity->evidence_requirements as $evType)
            @php
                $evEnum = \App\Enums\EvidenceType::tryFrom($evType);
            @endphp
            <div class="flex items-center gap-3 text-dark-300 text-sm bg-dark-800 rounded-lg px-4 py-3 border border-dark-700">
                <span class="text-lg">{{ $evEnum?->icon() ?? '📎' }}</span>
                <span class="font-medium">{{ $evEnum?->label() ?? $evType }}</span>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- EVALUATION CRITERIA (Rubric) --}}
    {{-- ============================================= --}}
    @if($activity->evaluation_rubric && count($activity->evaluation_rubric) > 0)
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-amber-400">⚖️</span> How You'll Be Graded
        </h3>
        <p class="text-dark-400 text-sm mb-4">Your submission will be evaluated on these criteria:</p>
        <div class="space-y-3">
            @foreach($activity->evaluation_rubric as $criteria)
            <div class="flex items-start gap-3 bg-dark-800 rounded-lg p-4 border border-dark-700">
                <div class="w-10 h-10 rounded-full bg-amber-500/10 flex items-center justify-center text-amber-400 text-xs font-bold flex-shrink-0 border border-amber-500/30">
                    {{ $criteria['weight'] ?? 25 }}%
                </div>
                <div>
                    <p class="text-white text-sm font-medium">{{ $criteria['criterion'] ?? 'Criterion' }}</p>
                    @if(!empty($criteria['description']))
                    <p class="text-dark-400 text-sm mt-1">{{ $criteria['description'] }}</p>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- RESOURCES --}}
    {{-- ============================================= --}}
    @if($activity->resources && count($activity->resources) > 0)
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-cyan-400">📚</span> Helpful Resources
        </h3>
        <p class="text-dark-400 text-sm mb-4">These resources will help you complete this activity:</p>
        <div class="space-y-2">
            @foreach($activity->resources as $resource)
                @php
                    // Resources are stored as {title, type, content}; older rows may still be plain URLs.
                    $res = is_array($resource) ? $resource : ['type' => 'link', 'title' => null, 'content' => $resource];
                    $resType = $res['type'] ?? 'link';
                    $resUrl = (string) ($res['content'] ?? '');
                    $resTitle = $res['title'] ?? null;
                    if ($resType === 'link' && (str_contains($resUrl, 'youtube.com') || str_contains($resUrl, 'youtu.be'))) {
                        $resType = 'youtube';
                    }
                    $videoId = $resType === 'youtube' && preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i', $resUrl, $m) ? $m[1] : null;
                @endphp
                @continue($resUrl === '')

                @if($videoId)
                    <div class="bg-dark-800 rounded-lg border border-dark-700 overflow-hidden">
                        @if($resTitle)
                            <p class="text-white text-sm font-medium px-4 py-3">{{ $resTitle }}</p>
                        @endif
                        <div class="relative w-full bg-black" style="padding-top: 56.25%;">
                            <iframe src="https://www.youtube.com/embed/{{ $videoId }}?rel=0" frameborder="0" allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen class="absolute top-0 left-0 w-full h-full"></iframe>
                        </div>
                    </div>
                @else
                    <a href="{{ $resUrl }}" target="_blank" rel="noopener"
                       class="flex items-center gap-3 text-primary-400 hover:text-primary-300 text-sm bg-dark-800 rounded-lg px-4 py-3 border border-dark-700 hover:border-primary-500/30 transition group">
                        <span class="flex-shrink-0">{{ $resType === 'file' ? '📄' : '🔗' }}</span>
                        <span class="min-w-0">
                            <span class="block truncate {{ $resTitle ? 'text-white font-medium' : '' }}">{{ $resTitle ?? $resUrl }}</span>
                            @if($resTitle && $resType !== 'file')
                                <span class="block truncate text-dark-500 text-xs">{{ $resUrl }}</span>
                            @endif
                        </span>
                    </a>
                @endif
            @endforeach
        </div>
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- DEADLINE & POLICIES --}}
    {{-- ============================================= --}}
    @if($activity->deadline_days || $activity->late_penalty_percent || $activity->grace_period_days)
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-orange-400">⏰</span> Deadline & Policies
        </h3>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            @if($activity->deadline_days)
            <div class="bg-dark-800 rounded-lg p-4 border border-dark-700 text-center">
                <p class="text-2xl font-bold text-white">{{ $activity->deadline_days }}</p>
                <p class="text-dark-400 text-xs mt-1">days to complete</p>
            </div>
            @endif
            @if($activity->grace_period_days)
            <div class="bg-dark-800 rounded-lg p-4 border border-dark-700 text-center">
                <p class="text-2xl font-bold text-amber-400">+{{ $activity->grace_period_days }}</p>
                <p class="text-dark-400 text-xs mt-1">grace period (days)</p>
            </div>
            @endif
            @if($activity->late_penalty_percent)
            <div class="bg-dark-800 rounded-lg p-4 border border-dark-700 text-center">
                <p class="text-2xl font-bold text-red-400">-{{ $activity->late_penalty_percent }}%</p>
                <p class="text-dark-400 text-xs mt-1">late penalty</p>
            </div>
            @endif
        </div>
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- ACTIVITY CHAIN (if part of a sequence) --}}
    {{-- ============================================= --}}
    @if($activity->is_chained && ($activity->chainParent || $activity->chainChildren->count() > 0))
    <div class="card p-6">
        <h3 class="text-white font-semibold text-lg mb-3 flex items-center gap-2">
            <span class="text-indigo-400">🔗</span> Activity Chain
        </h3>
        <p class="text-dark-400 text-sm mb-4">This activity is part of a sequence. Complete them in order:</p>
        <div class="space-y-2">
            @foreach($activity->chain as $chainAct)
            @php
                $chainProgress = \App\Models\FellowCurriculumProgress::where('fellow_id', auth()->id())
                    ->where('curriculum_activity_id', $chainAct->id)->first();
                $chainStatus = $chainProgress?->status?->value ?? 'not_started';
                $isCurrent = $chainAct->id === $activity->id;
            @endphp
            <div class="flex items-center gap-3 p-3 rounded-lg border transition
                {{ $isCurrent ? 'bg-primary-500/10 border-primary-500/30' : 'bg-dark-800 border-dark-700' }}">
                <span class="text-lg flex-shrink-0">
                    @if($chainStatus === 'completed') ✅
                    @elseif($isCurrent) 👉
                    @elseif(in_array($chainStatus, ['in_progress', 'submitted'])) 🔄
                    @else 🔒
                    @endif
                </span>
                @if($chainAct->id !== $activity->id)
                <a href="{{ route('curriculum.activity.show', $chainAct) }}"
                   class="text-sm {{ $isCurrent ? 'text-primary-400 font-medium' : 'text-dark-300 hover:text-white' }} transition truncate">
                    {{ $chainAct->title }}
                </a>
                @else
                <span class="text-sm text-primary-400 font-medium truncate">{{ $chainAct->title }} (current)</span>
                @endif
                <span class="text-dark-500 text-xs ml-auto flex-shrink-0">{{ $chainAct->points }} pts</span>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- EXPLAIN IT BACK --}}
    {{-- ============================================= --}}
    @php
        $activityType = $activity->type?->value ?? (string) $activity->type;
        $lastExplanation = \App\Models\Explanation::where('fellow_id', auth()->id())->where('curriculum_activity_id', $activity->id)->latest('id')->first();
    @endphp
    @if(!$talk && in_array($activityType, ['research', 'project', 'case_study'], true) && $progress && !in_array($statusValue, ['locked', 'available'], true))
    <div class="card p-6" x-data="{ text: '', busy: false, result: @js($lastExplanation ? ['score' => $lastExplanation->score] + ($lastExplanation->feedback ?? []) : null), error: '', xp: 0 }">
        <h3 class="text-white font-semibold text-lg mb-1">🧠 Explain it back</h3>
        <p class="text-dark-300 text-sm">{{ app(\App\Services\ExplainBackService::class)->prompt($activity) }}</p>
        <p class="text-dark-500 text-xs mt-1">Explaining an idea simply is the best test of whether you understand it. Your mentor gives feedback; it doesn't affect your grade. +{{ \App\Services\ExplainBackService::XP }} practice XP the first time you score 3 or more.</p>
        <textarea x-model="text" rows="4" maxlength="2000" class="w-full mt-3 bg-dark-800 border border-dark-600 rounded-lg px-4 py-2.5 text-white placeholder-dark-500 focus:border-primary-500 focus:ring-1 focus:ring-primary-500"
                  placeholder="In plain words..."></textarea>
        <div class="flex items-center gap-3 mt-2">
            <button type="button" class="btn btn-primary btn-sm" :disabled="busy || text.trim().length < 60"
                    @click="busy = true; error = ''; fetch('{{ route('curriculum.activity.explain', $activity) }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body: JSON.stringify({ text }) })
                        .then(r => r.json()).then(d => { if (d.ok) { result = d; xp = d.xp || 0; } else { error = d.error || d.message || 'Try again.'; } }).catch(() => error = 'No connection. Try again.').finally(() => busy = false)"
                    x-text="busy ? 'Your mentor is reading...' : 'Get feedback'"></button>
            <span class="text-dark-500 text-xs" x-text="text.trim().length < 60 ? (60 - text.trim().length) + ' more characters' : ''"></span>
        </div>
        <p class="text-amber-300 text-sm mt-2" x-show="error" x-text="error"></p>
        <template x-if="result">
            <div class="mt-4 p-4 rounded-lg bg-dark-800 space-y-2">
                <p class="text-white font-semibold"><span x-text="'⭐'.repeat(result.score) + '☆'.repeat(5 - result.score)"></span> <span class="text-dark-300 font-normal" x-text="result.verdict"></span>
                    <span class="text-green-400 text-sm" x-show="xp > 0" x-text="' +' + xp + ' XP'"></span></p>
                <template x-if="result.strengths && result.strengths.length"><p class="text-sm text-dark-200"><span class="text-green-400">Strong:</span> <span x-text="result.strengths.join(' · ')"></span></p></template>
                <template x-if="result.missing && result.missing.length"><p class="text-sm text-dark-200"><span class="text-amber-300">Missing:</span> <span x-text="result.missing.join(' · ')"></span></p></template>
                <p class="text-sm text-dark-200" x-show="result.tip"><span class="text-primary-300">Tip:</span> <span x-text="result.tip"></span></p>
            </div>
        </template>
    </div>
    @endif

    {{-- ============================================= --}}
    {{-- LESSON FEEDBACK --}}
    {{-- ============================================= --}}
    @php
        $myFeedback = \App\Models\LessonFeedback::where('curriculum_activity_id', $activity->id)->where('fellow_id', auth()->id())->first();
    @endphp
    <div id="lesson-feedback" class="card p-6" x-data="{ choice: @js($myFeedback ? ($myFeedback->is_clear ? '1' : '0') : null), editing: @js(!$myFeedback) }">
        @if(session('feedback_saved'))
            <p class="text-green-400 text-sm mb-3">Thanks, your feedback helps us improve this lesson.</p>
        @endif
        <template x-if="!editing">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-dark-300 text-sm">You said this lesson was <span class="text-white font-medium" x-text="choice === '1' ? 'clear' : 'not clear enough'"></span>.</p>
                <button type="button" @click="editing = true" class="text-primary-400 hover:text-primary-300 text-sm">Change</button>
            </div>
        </template>
        <form x-show="editing" method="POST" action="{{ route('curriculum.activity.feedback', $activity) }}" class="space-y-3">
            @csrf
            <p class="text-white font-semibold">Was this lesson clear?</p>
            <div class="flex flex-wrap gap-3">
                <label class="flex items-center gap-2 px-4 py-2 rounded-lg border border-dark-600 cursor-pointer" :class="choice === '1' ? 'border-primary-500 bg-primary-500/10' : ''">
                    <input type="radio" name="is_clear" value="1" x-model="choice" class="accent-primary-500" required>
                    <span class="text-dark-200 text-sm">👍 Yes, clear</span>
                </label>
                <label class="flex items-center gap-2 px-4 py-2 rounded-lg border border-dark-600 cursor-pointer" :class="choice === '0' ? 'border-primary-500 bg-primary-500/10' : ''">
                    <input type="radio" name="is_clear" value="0" x-model="choice" class="accent-primary-500">
                    <span class="text-dark-200 text-sm">👎 Not really</span>
                </label>
            </div>
            <div x-show="choice === '0'" x-cloak>
                <textarea name="comment" rows="2" maxlength="1000" placeholder="What was confusing or missing? (optional)"
                          class="w-full bg-dark-800 border border-dark-600 rounded-lg px-4 py-2.5 text-white placeholder-dark-500 focus:border-primary-500 focus:ring-1 focus:ring-primary-500">{{ $myFeedback?->comment }}</textarea>
            </div>
            <button type="submit" class="btn-secondary" x-show="choice !== null">Send feedback</button>
        </form>
    </div>

    {{-- ============================================= --}}
    {{-- BOTTOM ACTION BAR --}}
    {{-- ============================================= --}}
    <div class="flex items-center justify-between gap-3 py-2">
        <a href="{{ route('curriculum.index') }}" class="btn-secondary">← Back to Curriculum</a>

        <div class="flex items-center gap-3">
            @if($isInterviewActivity && $canSubmit)
                @if($activeSession)
                    @if($activeSession->mode === \App\Enums\InterviewMode::AI)
                    <a href="{{ route('interviews.room', $activeSession) }}" class="btn-primary">
                        🎤 Continue Interview
                    </a>
                    @else
                    <a href="{{ route('interviews.show', $activeSession) }}" class="btn-primary">
                        📋 View Session
                    </a>
                    @endif
                @elseif(empty($interviewStanding['retake_at']))
                    <form action="{{ route('curriculum.activity.interview', $activity) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-primary">
                            🎤 {{ $completedSessions->count() > 0 ? 'Retake Interview' : 'Start Interview' }}
                        </button>
                    </form>
                @endif
            @elseif($canSubmit && $progress)
                <a href="{{ route('curriculum.submit.form', $progress) }}" class="btn-primary">
                    {{ $statusValue === 'rejected' ? '📝 Resubmit Work' : '📤 Submit Work' }}
                </a>
            @elseif($canStart && $orientationRequired)
                <a href="{{ route('curriculum.orientation') }}" class="btn-primary">🪪 Start orientation first</a>
            @elseif($canStart)
                <form action="{{ route('curriculum.activity.start', $activity) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-primary">
                        {{ $isInterviewActivity ? '🎤 Start Interview' : '🚀 Start Activity' }}
                    </button>
                </form>
            @endif
        </div>
    </div>
</div>
@if($activity->track)
    @include('partials.mentor.chat', ['track' => $activity->track, 'contextType' => 'activity', 'contextId' => $activity->id])
@endif
@endsection
