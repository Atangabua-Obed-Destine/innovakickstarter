<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Models\AnnouncementRecipient;
use App\Models\AttendanceRecord;
use App\Models\BriefSubmission;
use App\Models\DetectiveAnswer;
use App\Models\Fee;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowNote;
use App\Models\FellowSanction;
use App\Models\FellowTrack;
use App\Models\FlashAnswer;
use App\Models\HelpRequest;
use App\Models\InterviewSession;
use App\Models\Language\LanguageCheck;
use App\Models\Language\LanguageSpeech;
use App\Models\MentorMessage;
use App\Models\PracticeAttempt;
use App\Models\Presentation;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TypingSession;
use App\Models\User;
use App\Models\WeeklyStanding;
use Illuminate\Support\Carbon;

/**
 * Everything one fellow does on the platform, gathered for the admin's fellow page:
 * where they are in the curriculum, their work and reviews, practice, weekly bar,
 * attendance, interviews, money, help requests, messages, sanctions and notes.
 */
class FellowOverviewService
{
    public function __construct(
        protected PathwayService $pathways,
        protected FlashReviewService $flash,
        protected StandingService $standing,
        protected SanctionService $sanctions,
        protected SupportService $support,
        protected AnnouncementService $announcements,
        protected FellowActivityService $activity,
    ) {}

    public function build(User $fellow): array
    {
        $enrolment = FellowTrack::with('track')->where('fellow_id', $fellow->id)->orderByDesc('is_primary')->orderByDesc('updated_at')->first();
        $track = $enrolment?->track;

        $lastActive = $this->activity->lastActiveDay($fellow);

        return [
            'enrolment' => $enrolment,
            'track' => $track,
            'pathway' => $track && $this->pathways->hasPathways($track) ? $this->pathwayLabel($fellow, $track) : null,
            'last_active' => $lastActive,
            'days' => $this->days($fellow),
            'flags' => $this->flags($fellow, $track),
            'chapters' => $track ? $this->chapters($fellow, $track) : [],
            'work' => $this->work($fellow),
            'weeks' => WeeklyStanding::with('fee')->where('fellow_id', $fellow->id)->orderByDesc('week_start')->limit(8)->get(),
            'practice' => $this->practice($fellow),
            'interviews' => InterviewSession::where('fellow_id', $fellow->id)->latest()->limit(8)->get(),
            'attendance' => $this->attendance($fellow),
            'fees' => Fee::where('fellow_id', $fellow->id)->latest()->get(),
            'help' => HelpRequest::with('activity:id,title')->where('fellow_id', $fellow->id)->latest()->limit(10)->get(),
            'presentations' => Presentation::where('fellow_id', $fellow->id)->latest()->limit(5)->get(),
            'briefs' => BriefSubmission::where('fellow_id', $fellow->id)->latest()->limit(5)->get(),
            'messages' => AnnouncementRecipient::with('announcement.sender:id,name')->where('user_id', $fellow->id)->latest('id')->limit(20)->get(),
            'sanctions' => FellowSanction::with('issuer:id,name', 'lifter:id,name', 'announcement.recipients')->where('fellow_id', $fellow->id)->latest('id')->get(),
            'notes' => FellowNote::with('author:id,name', 'doneBy:id,name')->where('fellow_id', $fellow->id)->latest('id')->get(),
            'buddy' => $this->support->buddyFor($fellow),
        ];
    }

    protected function pathwayLabel(User $fellow, $track): ?string
    {
        $major = $this->pathways->major($fellow, $track);
        if (!$major) {
            return 'No pathway chosen yet';
        }
        $label = $this->pathways->definition($track, $major)['title'] ?? ucfirst($major);
        $minors = $this->pathways->minors($fellow, $track);

        return $label . ($minors ? ' + ' . count($minors) . ' minor' . (count($minors) > 1 ? 's' : '') : '');
    }

    /** Things the admin should see first, most serious first. */
    protected function flags(User $fellow, $track): array
    {
        $out = [];
        if (!$fellow->is_active) {
            $out[] = ['red', 'Account switched off', 'They cannot sign in.'];
        }
        if ($fellow->suspended_at) {
            $out[] = ['red', 'Suspended' . ($fellow->suspended_until ? ' until ' . $fellow->suspended_until->format('j M Y') : ''), $fellow->suspension_reason];
        }
        if ($hold = $this->sanctions->activeHold($fellow)) {
            $out[] = ['orange', 'Progress hold by the team' . ($hold->ends_at ? ' until ' . $hold->ends_at->format('j M Y') : ''), $hold->reason];
        }
        if ($this->standing->onHold($fellow)) {
            $out[] = ['orange', 'On hold: unpaid weekly-bar penalty', 'Starting and submitting work is blocked until it is paid or waived.'];
        }
        $warnings = FellowSanction::where('fellow_id', $fellow->id)->where('level', FellowSanction::WARNING)->whereNull('lifted_at')->where('created_at', '>=', now()->subDays(90))->count();
        if ($warnings) {
            $out[] = ['amber', $warnings . ' formal warning' . ($warnings > 1 ? 's' : '') . ' in the last 90 days', null];
        }
        $unread = $this->announcements->pendingCount($fellow);
        if ($unread) {
            $out[] = ['amber', $unread . ' message' . ($unread > 1 ? 's' : '') . ' from the team not yet acknowledged', null];
        }
        $due = FellowNote::where('fellow_id', $fellow->id)->openFollowUps()->where('follow_up_on', '<=', today())->count();
        if ($due) {
            $out[] = ['amber', $due . ' follow-up' . ($due > 1 ? 's' : '') . ' due', 'See Notes & follow-ups below.'];
        }
        $openHelp = HelpRequest::where('fellow_id', $fellow->id)->where('status', 'open')->count();
        if ($openHelp) {
            $out[] = ['amber', $openHelp . ' unanswered help request' . ($openHelp > 1 ? 's' : ''), 'Answer them on the Support page.'];
        }
        $owing = Fee::where('fellow_id', $fellow->id)->whereNotIn('status', [Fee::STATUS_PAID, Fee::STATUS_WAIVED])->get();
        if ($owing->isNotEmpty()) {
            $out[] = ['amber', number_format($owing->sum(fn ($f) => max(0, $f->amount_total - $f->amount_paid))) . ' ' . ($owing->first()->currency ?? 'XAF') . ' owed on ' . $owing->count() . ' fee' . ($owing->count() > 1 ? 's' : ''), null];
        }
        foreach ($track ? $this->support->signals($fellow, $track) : [] as $s) {
            if ($s['key'] !== 'weekly_bar' || !$this->standing->onHold($fellow)) {
                $out[] = [$s['weight'] >= 3 ? 'orange' : 'blue', $s['label'], $s['detail']];
            }
        }

        return $out;
    }

    /** Active days over the last 8 weeks (Monday first), for the activity strip. */
    protected function days(User $fellow): array
    {
        $start = now()->startOfWeek()->subWeeks(7);
        $rows = FellowActivityDay::where('fellow_id', $fellow->id)->where('day', '>=', $start->toDateString())->get()
            ->keyBy(fn ($d) => Carbon::parse($d->day)->toDateString());
        $out = [];
        for ($d = $start->copy(); $d->lte(today()); $d->addDay()) {
            $kinds = (array) ($rows[$d->toDateString()]->kinds ?? []);
            $out[] = ['date' => $d->copy(), 'count' => array_sum(array_map('intval', $kinds)), 'kinds' => $kinds];
        }

        return $out;
    }

    /** The fellow's own route through the track, chapter by chapter. */
    protected function chapters(User $fellow, $track): array
    {
        $hasPathways = $this->pathways->hasPathways($track);
        $all = TrackMilestone::where('track_id', $track->id)->where('is_active', true)->orderBy('sequence_order')->get();
        $route = $hasPathways ? $this->pathways->milestones($fellow, $track) : $all;
        $major = $hasPathways ? $this->pathways->major($fellow, $track) : null;
        $current = $this->flash->currentChapter($fellow, $track);

        $progress = FellowCurriculumProgress::where('fellow_id', $fellow->id)
            ->whereIn('curriculum_activity_id', TrackCurriculumActivity::where('track_id', $track->id)->select('id'))
            ->get(['curriculum_activity_id', 'status', 'updated_at'])->keyBy('curriculum_activity_id');

        return $route->values()->map(function (TrackMilestone $m, $i) use ($fellow, $progress, $all, $major, $hasPathways, $current) {
            $ids = $hasPathways ? $this->pathways->requiredIdsIn($fellow, $m)
                : $m->curriculumActivities()->where('is_required', true)->where('is_active', true)->pluck('id');
            $rows = $ids->map(fn ($id) => $progress[$id] ?? null)->filter();
            $status = fn (array $s) => $rows->filter(fn ($p) => in_array($p->status, $s, true))->count();
            $done = $status([CurriculumStatus::COMPLETED]);
            $waiting = $status([CurriculumStatus::SUBMITTED, CurriculumStatus::PEER_REVIEW, CurriculumStatus::UNDER_REVIEW]);
            $returned = $status([CurriculumStatus::REJECTED]);
            $started = $status([CurriculumStatus::IN_PROGRESS, CurriculumStatus::OVERDUE]);
            $total = $ids->count();

            return [
                'label' => $hasPathways ? $this->pathways->chapterNumber($m, $all, $major) : $i + 1,
                'title' => $m->title,
                'role' => $m->pathway_role ?? null,
                'total' => $total, 'done' => $done, 'waiting' => $waiting, 'returned' => $returned, 'started' => $started,
                'state' => $total > 0 && $done >= $total ? 'done' : ((int) $m->sequence_order === $current ? 'current' : ($rows->isEmpty() ? 'not_started' : 'in_progress')),
                'last' => $rows->max('updated_at'),
            ];
        })->all();
    }

    /** Lesson work, newest first, with what the admin can do about it. */
    protected function work(User $fellow)
    {
        return FellowCurriculumProgress::with('curriculumActivity:id,title,milestone_id,type', 'curriculumActivity.milestone:id,title', 'reviewer:id,name')
            ->where('fellow_id', $fellow->id)
            ->whereNotIn('status', [CurriculumStatus::LOCKED->value, CurriculumStatus::AVAILABLE->value])
            ->orderByDesc('updated_at')->limit(15)->get();
    }

    protected function practice(User $fellow): array
    {
        $since = now()->subDays(30);
        $flash = FlashAnswer::where('fellow_id', $fellow->id)->where('created_at', '>=', $since)->get(['correct']);
        $practice = PracticeAttempt::where('fellow_id', $fellow->id)->get(['correct', 'created_at']);
        $speeches = LanguageSpeech::where('fellow_id', $fellow->id)->get(['overall', 'created_at']);
        $typing = TypingSession::where('fellow_id', $fellow->id)->orderByDesc('wpm')->first();

        return [
            'base_camp' => app(FoundationService::class)->status($fellow),
            'typing_best' => $typing,
            'typing_sessions' => TypingSession::where('fellow_id', $fellow->id)->count(),
            'typing_last' => TypingSession::where('fellow_id', $fellow->id)->max('created_at'),
            'practice_total' => $practice->count(),
            'practice_right' => $practice->where('correct', true)->count(),
            'practice_last' => $practice->max('created_at'),
            'flash_30' => $flash->count(),
            'flash_right_30' => $flash->where('correct', true)->count(),
            'detective' => DetectiveAnswer::where('fellow_id', $fellow->id)->count(),
            'speak_checks_passed' => LanguageCheck::where('fellow_id', $fellow->id)->where('passed', true)->distinct()->pluck('chapter')->sort()->values()->all(),
            'speak_checks_failed' => LanguageCheck::where('fellow_id', $fellow->id)->whereNotNull('finished_at')->where('passed', false)->count(),
            'speeches' => $speeches->count(),
            'speech_avg' => $speeches->whereNotNull('overall')->avg('overall'),
            'mentor_30' => MentorMessage::where('fellow_id', $fellow->id)->where('role', 'user')->where('created_at', '>=', $since)->count(),
            'mentor_recent' => MentorMessage::where('fellow_id', $fellow->id)->where('role', 'user')->latest('id')->limit(8)->get(['content', 'created_at']),
        ];
    }

    protected function attendance(User $fellow): array
    {
        $rows = AttendanceRecord::with('session:id,date')->where('fellow_id', $fellow->id)->latest('id')->get();

        return ['counts' => $rows->countBy('status')->all(), 'total' => $rows->count(), 'recent' => $rows->take(10)];
    }
}
