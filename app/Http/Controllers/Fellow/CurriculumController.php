<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Models\FellowCurriculumProgress;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Services\AccountabilityService;
use App\Services\CurriculumService;
use App\Services\StreakService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Fellow Curriculum Controller
 * 
 * Fellow-facing curriculum features:
 * - View track curriculum with milestone progression
 * - Start and submit curriculum activities
 * - View personal progress, streaks, and badges
 * - Complete peer reviews for accountability partner
 * 
 * @author IKS Engineering Team
 * @version 1.0
 */
class CurriculumController extends Controller
{
    public function __construct(
        protected CurriculumService $curriculumService,
        protected StreakService $streakService,
        protected AccountabilityService $accountabilityService
    ) {}

    // ==========================================
    // CURRICULUM DASHBOARD
    // ==========================================

    /**
     * Show the curriculum progress page for the fellow's primary track.
     * GET /curriculum
     */
    public function index(Request $request)
    {
        $fellow = Auth::user();
        
        // Use the global active track from session (set by header track switcher)
        $activeTrack = $request->attributes->get('activeTrack');
        $primaryTrack = $activeTrack?->track ?? $fellow->primaryTrack?->track;

        if (!$primaryTrack) {
            return redirect()->route('tracks.select')
                ->with('warning', 'Please select a track first to access your curriculum.');
        }

        return $this->showForTrack($primaryTrack);
    }

    /**
     * Show curriculum for a specific track.
     * GET /curriculum/{track}
     */
    public function track(Track $track)
    {
        $fellow = Auth::user();

        if (!$fellow->isEnrolledIn($track)) {
            return redirect()->route('curriculum.index')
                ->with('error', 'You are not enrolled in this track.');
        }

        return $this->showForTrack($track);
    }

    /**
     * Internal method to render the curriculum dashboard.
     */
    protected function showForTrack(Track $track)
    {
        return app(\App\Services\PathwayService::class)->reading(fn () => $this->roadOf(Auth::user(), $track));
    }

    protected function roadOf(User $fellow, Track $track)
    {
        // Initialize curriculum if needed
        $this->curriculumService->initializeFellowCurriculum($fellow, $track);

        // Get full dashboard data
        $dashboard = $this->curriculumService->getFellowCurriculumDashboard($fellow, $track);

        $orientation = app(\App\Services\OrientationService::class);
        $orientationRequired = $orientation->isRequired($fellow, $track);
        $page = app(\App\Services\CurriculumPageService::class);
        $milestones = $dashboard['milestones'] ?? collect();
        $progressRows = $dashboard['progress'] ?? collect();

        // "You are here": the first chapter whose required work isn't finished (same rule as the journey bar).
        $completedIds = $progressRows->filter(fn ($p) => ($p->status?->value ?? $p->status) === 'completed')->pluck('curriculum_activity_id')->flip();
        $currentIndex = $page->currentChapterIndex($milestones, $completedIds);
        $pathwayInfo = $dashboard['pathwayInfo'] ?? null;
        if ($pathwayInfo && !$pathwayInfo['major'] && $pathwayInfo['core_complete']) {
            $currentIndex = null; // between the shared core and the pathway they still have to choose
        }

        // Job market: readiness for the target role, and why the next step matters to employers.
        $market = app(\App\Services\JobMarketService::class);
        $career = null;
        if ($market->data($track)) {
            $market->checkOffer($fellow, $track);
            $career = $market->readiness($fellow, $track) + ['offer' => (bool) $market->enrolment($fellow, $track)?->offer_unlocked_at];
        }
        $nextStep = $page->nextStep($fellow, $track, $milestones, $progressRows, $orientationRequired, $dashboard['pathwayInfo'] ?? null);
        if (!empty($nextStep['activity'])) {
            $nextStep['why'] = $market->whyItMatters($track, $nextStep['activity']);
        }

        // An optional lesson of an earlier chapter can be the next step: it does not move "You are here" back.
        $currentId = $currentIndex === null ? null : (!empty($nextStep['activity']) && $nextStep['activity']->is_required ? $nextStep['activity']->milestone_id : $milestones->values()[$currentIndex]->id);

        return view('fellow.curriculum.index', [
            'milestones' => $milestones,
            'pathwayInfo' => $pathwayInfo,
            'career' => $career,
            'orientationRequired' => $orientationRequired,
            'orientationDone' => $orientation->isComplete($fellow, $track),
            'nextStep' => $nextStep,
            'currentTrack' => $track,
            'road' => app(\App\Services\RoadService::class)->road($fellow, $track, $dashboard, $currentId, $page->classmates($fellow, $track, $milestones),
                app(\App\Services\UnderstandingService::class)->marks($fellow, $track)),
        ]);
    }

    // ==========================================
    // ACTIVITY INTERACTION
    // ==========================================

    /**
     * Show a specific curriculum activity.
     * GET /curriculum/activities/{activity}
     */
    public function showActivity(TrackCurriculumActivity $activity)
    {
        $fellow = Auth::user();

        if (!$fellow->isEnrolledIn($activity->track_id)) {
            return redirect()->route('curriculum.index')
                ->with('error', 'You are not enrolled in this track.');
        }

        $progress = FellowCurriculumProgress::where('fellow_id', $fellow->id)
            ->where('curriculum_activity_id', $activity->id)
            ->first();

        $activity->load(['milestone', 'track', 'chainParent', 'chainChildren', 'comments.user', 'comments.replies.user']);

        // For mock_interview activities, load linked interview sessions
        $linkedInterviews = collect();
        $interviewStanding = null;
        if ($activity->requiresInterviewSession()) {
            $engine = app(\App\Services\Interview\InterviewEngine::class);
            $linkedInterviews = $this->curriculumService->getLinkedInterviews($fellow, $activity)
                ->each(fn ($s) => $engine->isExpired($s) && $engine->expire($s));
            $interviewStanding = $this->curriculumService->interviewStanding($fellow, $activity);
            // One of them counts, but nothing sent it to a reviewer (the rule changed, or handing in failed once): do it now.
            if ($interviewStanding['passed'] && $progress && in_array($progress->status, [\App\Enums\CurriculumStatus::IN_PROGRESS, \App\Enums\CurriculumStatus::REJECTED, \App\Enums\CurriculumStatus::OVERDUE], true)
                && rescue(fn () => $this->curriculumService->handInReached($progress), false)) {
                $progress->refresh();
                $linkedInterviews = $this->curriculumService->getLinkedInterviews($fellow, $activity);
                $interviewStanding = $this->curriculumService->interviewStanding($fellow, $activity);
            }
        }

        // Collaborative activities: find (or show) the fellow's review partner.
        $reviewPartner = null;
        // Squad chapters (e.g. the Squad Sprint) work in teams of 3-5 instead of review pairs.
        $squads = app(\App\Services\SquadService::class);
        $squadChapter = $squads->isSquadChapter($activity->milestone);
        $squad = $squadChapter ? $squads->squadFor($fellow, $activity->milestone) : null;
        $squadWaiting = $squadChapter && !$squad ? $squads->waiting($activity->milestone)->count() : 0;
        if (!$squadChapter && $activity->is_collaborative && $progress && in_array($progress->status, [\App\Enums\CurriculumStatus::AVAILABLE, \App\Enums\CurriculumStatus::IN_PROGRESS, \App\Enums\CurriculumStatus::SUBMITTED, \App\Enums\CurriculumStatus::UNDER_REVIEW, \App\Enums\CurriculumStatus::COMPLETED, \App\Enums\CurriculumStatus::REJECTED], true)) {
            $reviewPartner = app(\App\Services\ReviewPartnerService::class)->matchFellow($fellow, $activity);
        }

        // Interactive lesson: steps to tick, quick checks, the starter notebook and a code sandbox.
        $isOpen = $progress && $progress->status !== \App\Enums\CurriculumStatus::LOCKED;
        $lessonSections = \App\Support\LessonSteps::parse($activity->instructions);
        // Pages of the portal the steps send the fellow to, with the results that are already there.
        \App\Services\LessonToolService::arrived(request(), $activity);
        $toolbox = app(\App\Services\LessonToolService::class);
        $tools = $isOpen ? $toolbox->forSteps($fellow, $activity, $lessonSections) : [];
        if ($tools && in_array($progress->status, [\App\Enums\CurriculumStatus::IN_PROGRESS, \App\Enums\CurriculumStatus::OVERDUE, \App\Enums\CurriculumStatus::REJECTED], true)) {
            $toolbox->tick($progress, $tools);
        }
        $quickChecks = $isOpen ? app(\App\Services\FlashReviewService::class)->quickChecks($fellow, $activity) : collect();
        $orientationRequired = app(\App\Services\OrientationService::class)->isRequired($fellow, $activity->track_id);
        $colabUrl = null;
        $notebookPath = null;
        foreach ((array) $activity->resources as $resource) {
            $url = is_array($resource) ? (string) ($resource['content'] ?? '') : (string) $resource;
            if (!$colabUrl && str_starts_with($url, 'https://colab.research.google.com/')) {
                $colabUrl = $url;
            }
            $path = (string) parse_url($url, PHP_URL_PATH);
            if (!$notebookPath && str_starts_with($path, '/course-files/') && str_ends_with($path, '.ipynb') && !str_contains($url, 'colab.')) {
                $notebookPath = $path;
            }
        }
        $practice = $activity->track?->experience['practice'] ?? null;
        // Sandbox languages come from the track (Data Science: Python + SQL; Software Engineering: Web + SQL).
        $codeSkills = ['python', 'pandas', 'sql', 'statistics', 'cleaning', 'visualization', 'javascript', 'html_css', 'dom', 'http_apis', 'frontend', 'testing', 'scripting'];
        $skills = (array) $activity->skills;
        $languages = array_values((array) ($practice['languages'] ?? ['python']));
        $sandbox = $isOpen && is_array($practice) && ($notebookPath || array_intersect($skills, $codeSkills))
            ? ['notebook' => $notebookPath, 'sqlTables' => $practice['sql_tables'] ?? [], 'pythonData' => array_values($practice['python_files'] ?? [])[0] ?? null,
                'languages' => $languages,
                'startWith' => in_array('sql', $skills, true) && !array_intersect($skills, ['python', 'javascript', 'dom', 'html_css', 'http_apis']) ? 'sql'
                    : (in_array('python', $languages, true) && (!in_array('web', $languages, true) || in_array('scripting', $skills, true)) ? 'python' : 'web')]
            : null;

        // Browser labs: a simulated terminal scenario and/or a dataset of logs, opened on the lab's own tab.
        $lab = $isOpen ? \App\Support\LabWorkspace::resolve((string) $activity->track?->slug, $activity->lab) : null;
        if ($lab) {
            $labLangs = array_values(array_filter([$lab['terminal'] ? 'terminal' : null, $lab['dataset'] ? 'sql' : null, $lab['iam'] ? 'iam' : null]));
            $sandbox = [
                'notebook' => $sandbox['notebook'] ?? null,
                'sqlTables' => $lab['dataset']['tables'] ?? ($sandbox['sqlTables'] ?? []),
                'sqlTypes' => $lab['dataset']['types'] ?? [],
                'dataset' => $lab['dataset'],
                'terminal' => $lab['terminal'] ? $lab['terminal'] + ['storageKey' => \App\Support\LabWorkspace::storageKey($fellow->id . ':' . $activity->id, $lab['terminal']['name'])] : null,
                'iam' => $lab['iam'] ? $lab['iam'] + ['storageKey' => $fellow->id . ':' . $activity->id . ':' . $lab['iam']['name']] : null,
                'pythonData' => $sandbox['pythonData'] ?? null,
                'languages' => array_values(array_unique(array_merge($labLangs, $sandbox ? array_diff($sandbox['languages'], ['sql']) : []))),
                'startWith' => $lab['type'],
            ];
        }
        $labQuestions = $isOpen && $activity->hasLabChecks() ? app(\App\Services\LabCheckService::class)->state($progress, $activity) : [];

        // Job market: why employers care about this lesson, and work tickets for projects/case studies.
        $why = app(\App\Services\JobMarketService::class)->whyItMatters($activity->track, $activity);
        $stakeholder = in_array($activity->type?->value, ['project', 'case_study'], true) && $isOpen
            && \App\Support\TrackExperience::for($activity->track)?->hasStory()
            ? app(\App\Services\StakeholderService::class)->stakeholder($activity) : null;

        // Base Camp: the foundations this lesson leans on that the fellow has not made ready yet.
        $foundationNeeds = $isOpen && ($progress?->status !== \App\Enums\CurriculumStatus::COMPLETED)
            ? app(\App\Services\FoundationLinkService::class)->forFellow($fellow, $activity) : [];

        // Key words: plain-English meanings of the technical words this lesson uses.
        $glossary = $isOpen ? app(\App\Services\GlossaryService::class)->forActivity($activity) : [];

        // Talk it through with the track's team, how well the lesson is known, and what approved work added.
        $started = $isOpen && $progress->status !== \App\Enums\CurriculumStatus::AVAILABLE && !$activity->requiresInterviewSession();
        $talks = app(\App\Services\Language\LessonTalkService::class);
        $talk = $started && $talks->available($activity) ? $talks->talk($activity) : null;
        $talkFocus = $talk ? $talks->focus($fellow, $activity->track) : null;
        $talkHistory = $talk ? $talks->history($fellow, $activity) : collect();
        $understanding = $started ? app(\App\Services\UnderstandingService::class)->forLesson($fellow, $activity, $progress) : null;
        $changed = $progress?->status === \App\Enums\CurriculumStatus::COMPLETED ? app(\App\Services\GrowthService::class)->changedBy($fellow, $activity) : [];

        // Can it be started, and if not, why.
        [$canStart, $lockReason] = $this->canStart($fellow, $activity, $progress);
        $desk = app(\App\Services\LessonDeskService::class)->forLesson($fellow, $activity, $progress, compact('understanding', 'canStart'));

        return view('fellow.curriculum.activity-show', compact('desk', 'tools', 'canStart', 'lockReason', 'talk', 'talkFocus', 'talkHistory', 'understanding', 'changed', 'activity', 'progress', 'linkedInterviews', 'interviewStanding', 'reviewPartner', 'lessonSections', 'quickChecks', 'orientationRequired', 'colabUrl', 'sandbox', 'isOpen', 'why', 'stakeholder', 'foundationNeeds', 'glossary', 'squadChapter', 'squad', 'squadWaiting', 'labQuestions'));
    }

    /** @return array{0: bool, 1: ?string} can the fellow start this lesson now, and the reason when not */
    protected function canStart(User $fellow, TrackCurriculumActivity $activity, ?FellowCurriculumProgress $progress): array
    {
        if ($progress && $progress->status !== \App\Enums\CurriculumStatus::AVAILABLE && $progress->status !== \App\Enums\CurriculumStatus::LOCKED) {
            return [false, null];
        }
        try {
            if ($progress?->status !== \App\Enums\CurriculumStatus::LOCKED && $activity->isAvailableFor($fellow)) {
                return [true, null];
            }

            return [false, match (true) {
                !$activity->milestone->isUnlockedFor($fellow) => app(\App\Services\PathwayService::class)->waitsForChoice($fellow, $activity->milestone)
                    ? 'This chapter comes after your pathway. Choose your pathway on the Curriculum page and complete its chapters first.' : 'It opens when the chapter before it is finished.',
                !$activity->prerequisitesMet($fellow) => 'It builds on another lesson. Finish that one first.',
                default => 'It opens when the lesson before it is approved.',
            }];
        } catch (\Exception $e) {
            return [false, null];
        }
    }

    /** All key words of the fellow's track, grouped by the chapter that introduces them. */
    public function keyWords()
    {
        $track = Auth::user()->primaryTrack?->track;
        // The word bank now lives in "Speak like a pro" (meaning, when to use, how a professional says it, progress).
        if ($track && is_file(database_path("data/language/{$track->slug}.json"))) {
            return redirect()->route('language.words');
        }
        $terms = app(\App\Services\GlossaryService::class)->terms($track);
        $chapters = $track ? $track->milestones()->where('is_active', true)->orderBy('sequence_order')->pluck('title')->values() : collect();

        return view('fellow.curriculum.key-words', compact('track', 'terms', 'chapters'));
    }

    /**
     * Start working on a curriculum activity.
     * For mock_interview activities, auto-creates an interview and redirects to interview room.
     * POST /curriculum/activities/{activity}/start
     */
    public function startActivity(TrackCurriculumActivity $activity)
    {
        $fellow = Auth::user();

        // New fellows complete the track orientation before their first activity.
        if (app(\App\Services\OrientationService::class)->isRequired($fellow, $activity->track_id)) {
            return redirect()->route('curriculum.orientation')
                ->with('warning', 'Welcome! Complete your orientation first: it takes about 20 minutes and opens Chapter 1.');
        }

        try {
            $result = $this->curriculumService->startActivity($fellow, $activity->id);

            // If this is an interview activity, redirect to the interview room
            if (is_array($result) && isset($result['interview'])) {
                $interview = $result['interview'];

                if ($interview->mode === \App\Enums\InterviewMode::AI) {
                    // The briefing comes first; the questions start when the fellow is ready.
                    return redirect()->route('interviews.room', $interview);
                }

                // Human interviews: the team assigns a mentor, a time and a meeting link.
                return redirect()
                    ->route('interviews.show', $interview)
                    ->with('success', 'Interview requested. The team will assign a mentor and a time, and you will be notified.');
            }

            return redirect()
                ->route('curriculum.activity.show', $activity)
                ->with('success', 'Lesson started. Good luck!');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Launch another interview attempt for a curriculum activity.
     * POST /curriculum/activities/{activity}/interview
     */
    public function launchInterview(TrackCurriculumActivity $activity)
    {
        $fellow = Auth::user();

        try {
            $interview = $this->curriculumService->launchInterviewAttempt($fellow, $activity->id);

            if ($interview->mode === \App\Enums\InterviewMode::AI) {
                return redirect()->route('interviews.room', $interview);
            }

            return redirect()
                ->route('interviews.show', $interview)
                ->with('success', 'Interview requested. The team will assign a mentor and a time, and you will be notified.');
        } catch (\Exception $e) {
            return redirect()
                ->route('curriculum.activity.show', $activity)
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Show submission form for a curriculum activity.
     * GET /curriculum/progress/{progress}/submit
     */
    public function submitForm(FellowCurriculumProgress $progress)
    {
        $fellow = Auth::user();

        if ($progress->fellow_id !== $fellow->id) {
            abort(403);
        }

        $progress->load(['curriculumActivity.milestone', 'curriculumActivity.track']);
        if ($blocked = $this->languageGate($progress)) {
            return $blocked;
        }
        // Approved work can be improved: the new version goes for review as an update.
        $isUpdate = $progress->status === \App\Enums\CurriculumStatus::COMPLETED;
        if ($isUpdate && $progress->curriculumActivity->requiresInterviewSession()) {
            return redirect()->route('curriculum.activity.show', $progress->curriculumActivity)
                ->with('info', 'Mock interview activities are completed by the interview itself and cannot be updated.');
        }
        if ($isUpdate && $progress->pendingUpdate()) {
            return redirect()->route('curriculum.activity.show', $progress->curriculumActivity)
                ->with('info', 'Your update is already waiting for review. You can send another one after it is reviewed.');
        }
        $lab = $this->labForSubmit($progress);
        // The fellow's last submission, to start from (an update, or a resubmission after "revision needed").
        $current = is_array($progress->evidence) && $progress->evidence ? $progress : null;

        $marking = app(\App\Services\LessonDeskService::class)->marking($fellow, $progress->curriculumActivity, $progress, $isUpdate ? 'done' : 'back');
        $sendText = collect(\App\Support\LessonSteps::parse($progress->curriculumActivity->instructions) ?? [])
            ->first(fn ($s) => $s['kind'] === 'text' && preg_match('/what to submit|submission/i', (string) $s['title']));

        $asked = app(\App\Services\LessonToolService::class)->asked($fellow, $progress->curriculumActivity);

        return view('fellow.curriculum.submit', compact('progress', 'lab', 'isUpdate', 'current', 'marking', 'sendText', 'asked'));
    }

    /**
     * Chapter projects need the chapter's key-word check passed and its spoken
     * moment done first (tracks with professional-language content only).
     * Returns a redirect back to the lesson when something is missing.
     */
    protected function languageGate(FellowCurriculumProgress $progress): ?\Illuminate\Http\RedirectResponse
    {
        $gate = app(\App\Services\Language\LanguageService::class)->gate($progress->fellow ?? Auth::user(), $progress->curriculumActivity);
        if (!$gate || $gate['ok']) {
            return null;
        }
        $missing = array_values(array_filter([
            $gate['check_passed'] ? null : "pass the Chapter {$gate['label']} key-word check",
            $gate['spoken'] ? null : 'record your spoken moment "' . ($gate['moment']['title'] ?? 'for this chapter') . '"',
        ]));

        return redirect()->route('curriculum.activity.show', $progress->curriculumActivity)
            ->with('error', 'Before you submit this chapter project, ' . implode(' and ', $missing) . '. You find both in the list at the end of this page.');
    }

    /** Lab results and the terminal session key for the submit page (null when the activity has no lab). */
    protected function labForSubmit(FellowCurriculumProgress $progress): ?array
    {
        $activity = $progress->curriculumActivity;
        $workspace = \App\Support\LabWorkspace::resolve((string) $activity->track?->slug, $activity->lab);
        if (!$workspace && !$activity->hasLabChecks()) {
            return null;
        }

        return [
            'summary' => $activity->hasLabChecks() ? app(\App\Services\LabCheckService::class)->summary($activity, $progress->evidence['lab'] ?? null) : null,
            'required' => (bool) $activity->lab_required,
            'terminalKey' => $workspace['terminal'] ?? null
                ? \App\Support\LabWorkspace::storageKey($progress->fellow_id . ':' . $activity->id, $workspace['terminal']['name']) : null,
        ];
    }

    /**
     * Submit a curriculum activity.
     * POST /curriculum/progress/{progress}/submit
     */
    public function submit(Request $request, FellowCurriculumProgress $progress)
    {
        $fellow = Auth::user();

        if ($progress->fellow_id !== $fellow->id) {
            abort(403);
        }

        if ($blocked = $this->languageGate($progress)) {
            return $blocked;
        }

        $validated = $request->validate([
            'evidence_url' => 'nullable|url|max:500',
            'live_url' => 'nullable|url:http,https|max:500',
            'evidence_text' => 'nullable|string|max:5000',
            'evidence_files' => 'nullable|array|max:5',
            'evidence_files.*' => 'file|max:10240',
            'reflection' => 'nullable|string|max:2000',
            'ai_used' => 'required|in:yes,no',
            'ai_used_how' => 'required_if:ai_used,yes|nullable|string|max:1000',
            'attach_terminal' => 'nullable|boolean',
            'terminal_history' => 'nullable|string|max:600000',
            'answers' => 'nullable|json|max:200000',
            'keep_files' => 'nullable|boolean',
        ], [
            'ai_used.required' => 'Tell us whether you used AI tools for this submission.',
            'ai_used_how.required_if' => 'Briefly describe how you used AI tools.',
        ]);

        // Show & Tell: a public YouTube video explaining the work (on the fellow's own channel).
        $video = null;
        if ($progress->curriculumActivity->requires_video) {
            $request->validate([
                'video_url' => 'required|string|max:500',
                'video_public' => 'accepted',
            ], [
                'video_url.required' => 'This project needs your Show & Tell video: publish it on YouTube and paste the link.',
                'video_public.accepted' => 'Confirm that your video is Public and that it is you explaining your own work.',
            ]);
            $check = app(\App\Services\YouTubeVideoService::class)->check($request->input('video_url'));
            if (!$check['ok']) {
                return redirect()->back()->withErrors(['video_url' => $check['error']])->withInput();
            }
            $video = [
                'id' => $check['id'],
                'url' => $check['url'],
                'title' => $check['title'],
                'channel' => $check['channel'],
                'channel_url' => $check['channel_url'],
                'verified' => $check['verified'],
                'checked_at' => now()->toIso8601String(),
                'public_confirmed' => true,
            ];
        }

        // Handle file uploads
        $uploadedFiles = [];
        if ($request->hasFile('evidence_files')) {
            foreach ($request->file('evidence_files') as $file) {
                $path = $file->store('curriculum-evidence/' . $fellow->id);
                $uploadedFiles[] = $path;
            }
        }

        // Backend projects: check the deployed API against the activity's contract (any stack).
        $contractResult = null;
        $contract = $progress->curriculumActivity->api_contract;
        if (is_array($contract) && !empty($contract['checks'])) {
            $request->validate(['api_base_url' => 'required|string|max:300'], ['api_base_url.required' => 'Give the public https address of your deployed API, so it can be checked.']);
            // Only the address is checked now; the full contract runs in the background after submitting.
            $contractResult = app(\App\Services\ApiContractService::class)->validateBaseUrl($request->input('api_base_url'));
            if (!$contractResult['ok']) {
                return redirect()->back()->withErrors(['api_base_url' => $contractResult['error']])->withInput();
            }
        }

        // Game pathway: the Unity project is checked (GitHub repository, and the itch.io page when asked) after submitting.
        $unityCheck = null;
        $buildCheck = $progress->curriculumActivity->build_check;
        $unityService = app(\App\Services\UnityProjectCheckService::class);
        if ($unityService->isUnity($buildCheck)) {
            $repo = $unityService->validateRepoUrl($validated['evidence_url'] ?? null);
            if (!$repo['ok']) {
                return redirect()->back()->withErrors(['evidence_url' => $repo['error']])->withInput();
            }
            $unityCheck = ['repo' => $repo['repo'], 'itch' => null];
            if (!empty($buildCheck['itch'])) {
                $itch = $unityService->validateItchUrl($request->input('itch_url'));
                if (!$itch['ok']) {
                    return redirect()->back()->withErrors(['itch_url' => $itch['error']])->withInput();
                }
                $unityCheck['itch'] = $itch['url'];
            }
        }

        // Keep the files of the last submission (update or resubmission) and add the new ones.
        if (!empty($validated['keep_files'])) {
            $uploadedFiles = array_slice(array_values(array_unique(array_merge((array) $progress->evidence_files, $uploadedFiles))), 0, 5);
        }

        $data = [
            'evidence_url' => $validated['evidence_url'] ?? null,
            'live_url' => $validated['live_url'] ?? null,
            'evidence_text' => $validated['evidence_text'] ?? null,
            'evidence_files' => !empty($uploadedFiles) ? $uploadedFiles : null,
            'reflection' => $validated['reflection'] ?? null,
            'ai_assistance' => [
                'used' => $validated['ai_used'] === 'yes',
                'how' => $validated['ai_used'] === 'yes' ? trim((string) ($validated['ai_used_how'] ?? '')) : null,
            ],
        ];
        if ($video) {
            $data['video'] = $video;
        }
        // The questions answered inside the lesson. What was typed on the send page a moment ago comes with the form.
        $activity = $progress->curriculumActivity;
        if (\App\Support\LessonAnswers::asks($activity)) {
            $typed = array_filter((array) json_decode($validated['answers'] ?? '[]', true), 'is_array');
            if ($typed && ($progress->status->canSubmit() || $progress->status === \App\Enums\CurriculumStatus::COMPLETED)) {
                \App\Support\LessonAnswers::keep($progress, $activity, $typed);
            }
            if ($packed = \App\Support\LessonAnswers::pack($activity, $progress->answers)) {
                $data['answers'] = $packed;
                $data['own_text'] = $data['evidence_text'];
                $data['evidence_text'] = trim(\App\Support\LessonAnswers::text($packed) . "\n\n" . $data['evidence_text']);
            }
        }
        // The typing test, the Base Camp check: the system knows the results, nobody has to take a picture of them.
        if ($measured = app(\App\Services\LessonToolService::class)->evidence($fellow, $progress->curriculumActivity)) {
            $data['portal'] = $measured;
        }
        if ($contractResult) {
            $data['contract'] = ['ok' => true, 'pending' => true, 'base' => $contractResult['base']];
        }
        if ($unityCheck) {
            $data['unity'] = ['ok' => true, 'pending' => true] + $unityCheck;
        }
        // Browser labs: the commands typed in the lab terminal, only if the fellow chose to attach them.
        if (!empty($validated['attach_terminal']) && ($this->labForSubmit($progress)['terminalKey'] ?? null)) {
            $data['terminal_history'] = \App\Services\LabCheckService::cleanHistory($validated['terminal_history'] ?? '[]');
        }

        // Approved work: send the new version as an update; the approved one and its points stay meanwhile.
        if ($progress->status === \App\Enums\CurriculumStatus::COMPLETED) {
            try {
                $update = $this->curriculumService->submitUpdate($fellow, $progress, $data);
            } catch (\Exception $e) {
                return redirect()->back()->with('error', $e->getMessage())->withInput();
            }
            if ($contractResult) {
                \App\Jobs\RunApiContractCheck::dispatch($progress->id, $contractResult['base'], (string) \Illuminate\Support\Str::uuid(), true, $update->id);
            }
            if ($unityCheck) {
                \App\Jobs\RunUnityProjectCheck::dispatch($progress->id, $unityCheck['repo'], $unityCheck['itch'], $update->id);
            }

            return redirect()->route('curriculum.activity.show', $progress->curriculumActivity)
                ->with('success', 'Your new version is with the reviewers. Your approved work and points stay as they are until one accepts it.');
        }

        try {
            $this->curriculumService->submitActivity($fellow, $progress->id, $data);
            if ($contractResult) {
                \App\Jobs\RunApiContractCheck::dispatch($progress->id, $contractResult['base'], (string) \Illuminate\Support\Str::uuid(), true);
            }
            if ($unityCheck) {
                \App\Jobs\RunUnityProjectCheck::dispatch($progress->id, $unityCheck['repo'], $unityCheck['itch']);
            }

            return redirect()
                ->route('curriculum.activity.show', $progress->curriculumActivity)
                ->with('success', 'Sent. You get a message when your work is reviewed.');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage())
                ->withInput();
        }
    }

    // ==========================================
    // PEER REVIEW
    // ==========================================

    /**
     * Show peer review form.
     * GET /curriculum/peer-review/{progress}
     */
    public function peerReviewForm(FellowCurriculumProgress $progress)
    {
        $fellow = Auth::user();

        // Verify this user is assigned to review this submission
        $isReviewer = $progress->peerReviews()->where('reviewer_id', $fellow->id)->exists();

        if (!$isReviewer) {
            return redirect()->route('curriculum.index')
                ->with('error', 'You are not assigned to review this submission.');
        }

        $progress->load(['fellow', 'curriculumActivity']);

        return view('fellow.curriculum.peer-review', compact('progress'));
    }

    /**
     * Submit peer review.
     * POST /curriculum/peer-review/{progress}
     */
    public function peerReviewSubmit(Request $request, FellowCurriculumProgress $progress)
    {
        $fellow = Auth::user();

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'feedback' => 'nullable|string|max:2000',
        ]);

        try {
            $this->curriculumService->completePeerReview(
                $fellow,
                $progress->id,
                $validated['rating'],
                $validated['feedback'] ?? null
            );

            return redirect()
                ->route('curriculum.index')
                ->with('success', 'Peer review submitted. Thank you!');
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Bypass peer review manually.
     * POST /curriculum/progress/{progress}/bypass-peer-review
     */
    public function bypassPeerReview(Request $request, FellowCurriculumProgress $progress)
    {
        $fellow = Auth::user();

        if ($progress->fellow_id !== $fellow->id) {
            abort(403);
        }

        if ($progress->status !== \App\Enums\CurriculumStatus::PEER_REVIEW) {
            return redirect()->back()->with('error', 'This submission is not awaiting peer review.');
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:1000',
        ]);

        $progress->bypassPeerReview($validated['reason']);

        return redirect()
            ->route('curriculum.activity.show', $progress->curriculumActivity)
            ->with('success', 'Peer review bypassed. Your submission is now awaiting admin review.');
    }

    // ==========================================
    // BADGES
    // ==========================================

    /**
     * Show all earned badges.
     * GET /curriculum/badges
     */
    public function badges()
    {
        $fellow = Auth::user();
        $badges = $fellow->badges()->orderBy('earned_at', 'desc')->get();
        $track = request()->attributes->get('activeTrack')?->track ?? $fellow->primaryTrack?->track;
        // The wall shows what is earned and, in the same row, what comes next: the chapters of the fellow's own road.
        $chapters = $track ? collect(app(\App\Services\HomeService::class)->chapter($fellow, $track)['chapters'] ?? []) : collect();
        $streak = $track ? \App\Models\FellowStreak::where('fellow_id', $fellow->id)->where('track_id', $track->id)->first() : null;

        return view('fellow.curriculum.badges', compact('badges', 'chapters', 'streak'));
    }

    /**
     * Mark a badge as shared.
     * POST /curriculum/badges/{badge}/share
     */
    public function shareBadge(\App\Models\FellowBadge $badge)
    {
        $fellow = Auth::user();

        if ($badge->fellow_id !== $fellow->id) {
            abort(403);
        }

        $badge->markShared();

        return response()->json([
            'success' => true,
            'shareable_url' => $badge->shareable_url,
        ]);
    }

    /** A squad member sets the squad's shared repository link. */
    public function squadRepo(Request $request, \App\Models\Squad $squad)
    {
        abort_unless($squad->members()->where('fellow_id', $request->user()->id)->exists(), 403);
        $data = $request->validate(['repo_url' => ['nullable', 'url', 'max:300', 'regex:#^https://#']]);
        $squad->update(['repo_url' => $data['repo_url'] ?: null]);

        return back()->with('success', 'Squad repository saved.');
    }
}
