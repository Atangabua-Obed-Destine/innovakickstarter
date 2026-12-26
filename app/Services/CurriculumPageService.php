<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\FlashCard;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The interactive curriculum page: the fellow's single next step, where
 * classmates are on the chapter map, and who recently finished each activity.
 * Classmates who opted out of the track feed are never shown.
 */
class CurriculumPageService
{
    protected const WAITING = ['submitted', 'peer_review', 'under_review'];

    protected function status($progress): string
    {
        return $progress?->status?->value ?? (string) ($progress?->status ?? 'locked');
    }

    /** Activities in curriculum order with their chapter number and progress. */
    protected function ordered(Collection $milestones, Collection $progress, array $numbers = []): Collection
    {
        return $milestones->values()->flatMap(fn ($m, $i) => ($m->curriculumActivities ?? collect())->sortBy('sequence_order')
            ->map(fn ($a) => ['activity' => $a, 'milestone' => $m, 'chapter' => $numbers ? ($numbers[$m->id] ?? null) : $i + 1, 'progress' => $progress->firstWhere('curriculum_activity_id', $a->id)]))->values();
    }

    /** The next step, worked out from the database (for pages other than the curriculum page). Orientation is checked by the caller. */
    public function stepFor(User $fellow, Track $track): array
    {
        $curriculum = app(CurriculumService::class);
        $progress = $curriculum->fellowProgress($fellow, $track);
        if ($progress->isEmpty()) {
            return ['kind' => 'unopened', 'title' => 'Open your curriculum', 'url' => route('curriculum.index')];
        }
        ['milestones' => $milestones, 'pathwayInfo' => $pathwayInfo] = $curriculum->fellowRoute($fellow, $track);

        return $this->nextStep($fellow, $track, $milestones, $progress, false, $pathwayInfo);
    }

    /** The one thing to do now. */
    public function nextStep(User $fellow, Track $track, Collection $milestones, Collection $progress, bool $orientationRequired, ?array $pathwayInfo = null): array
    {
        if ($orientationRequired) {
            return ['kind' => 'orientation', 'title' => 'Start your orientation', 'url' => route('curriculum.orientation'), 'cta' => 'Begin orientation',
                'note' => 'About 20 minutes. Meet the team, see the whole path to senior level, and plan your weeks. Chapter 1 opens when you finish.'];
        }

        // Pathway tracks: numbers along the fellow's route, and their own pathway before any minor.
        $items = $this->ordered($milestones, $progress, $pathwayInfo['chapter_numbers'] ?? [])
            ->sortBy(fn ($i) => ($i['milestone']->pathway_role ?? null) === 'minor' ? 1 : 0)->values();
        $with = fn (string $status) => $items->filter(fn ($i) => $this->status($i['progress']) === $status);

        if ($fix = $with('rejected')->first()) {
            return $this->card('fix', $fix, 'Fix and resubmit', 'The team sent this back with feedback. Read it, improve your work and resubmit.');
        }
        $later = fn ($i) => (bool) $i['progress']?->catch_up; // came into a chapter they had finished: optional for them
        [$begun, $working] = $with('in_progress')->merge($with('overdue'))->sortBy(fn ($i) => $i['progress']->deadline_at?->timestamp ?? PHP_INT_MAX)->partition($later);
        if ($go = $working->first()) {
            return $this->card('continue', $go, 'Continue', null);
        }
        [$added, $open] = $with('available')->partition($later);
        if ($start = $open->first()) {
            return $this->card('start', $start, 'Start', null);
        }
        if ($pathwayInfo && !$pathwayInfo['major'] && $pathwayInfo['core_complete']) {
            return ['kind' => 'pathway', 'title' => 'Choose your pathway', 'url' => route('curriculum.pathway'), 'cta' => 'Choose',
                'note' => 'You finished the shared chapters. Your next chapter opens as soon as you choose.'];
        }
        $finished = $items->isNotEmpty() && $items->every(fn ($i) => $this->status($i['progress']) === 'completed' || !$i['activity']->is_required);
        // An optional one of those is an offer while nothing else is open, never in front of their road.
        if (!$finished && ($extra = $begun->first() ?? $added->first())) {
            return $begun->isNotEmpty() ? $this->card('continue', $extra, 'Continue', 'Added later, optional for you.') : $this->card('start', $extra, 'Start', 'Added later, optional for you.');
        }
        $waiting = $items->filter(fn ($i) => in_array($this->status($i['progress']), self::WAITING, true))->count();
        if ($waiting) {
            return ['kind' => 'waiting', 'title' => $waiting . ' ' . ($waiting === 1 ? 'activity is' : 'activities are') . ' with the reviewers', 'url' => null, 'cta' => null,
                'note' => 'Nothing new is open yet. Use the time for your daily review, the Practice Lab or this week\'s case.'];
        }
        if ($finished) {
            return ['kind' => 'done', 'title' => 'You finished the track!', 'url' => null, 'cta' => null,
                'note' => 'Present your capstone at the next Presentation Day and share your portfolio with employers.'];
        }

        return ['kind' => 'none', 'title' => 'Your next activity opens soon', 'url' => null, 'cta' => null, 'note' => null];
    }

    protected function card(string $kind, array $item, string $cta, ?string $note): array
    {
        $p = $item['progress'];
        $deadline = $p?->catch_up ? null : $p?->deadline_at;
        $left = null;
        if ($deadline && $kind !== 'fix') {
            $left = self::dueIn($deadline) ?? 'Past the deadline: submit as soon as you can (late penalty applies)';
        }

        return [
            'kind' => $kind, 'title' => $item['activity']->title, 'url' => route('curriculum.activity.show', $item['activity']), 'cta' => $cta,
            'activity' => $item['activity'],
            'chapter' => $item['chapter'],
            'chapter_title' => preg_replace('/^Chapter\s+\d+\s*[:·.-]\s*/i', '', (string) ($item['milestone']->story['chapter'] ?? $item['milestone']->title)),
            'type' => trim(($item['activity']->type?->icon() ?? '') . ' ' . ($item['activity']->type?->label() ?? '')),
            'points' => (int) $item['activity']->points, 'deadline' => $left, 'urgent' => $deadline && now()->diffInHours($deadline, false) < 24,
            'note' => $note,
        ];
    }

    /** The current chapter of the fellow (index into $milestones), i.e. the first with unfinished required work. $required: ids as keys, when the chapters carry another fellow's marks. */
    public function currentChapterIndex(Collection $milestones, Collection $completedIds, ?Collection $required = null): ?int
    {
        foreach ($milestones->values() as $i => $m) {
            if (($m->pathway_role ?? null) === 'minor') {
                continue; // an extra beside the route, never "where you are"
            }
            $ids = ($m->curriculumActivities ?? collect())->filter(fn ($a) => $required ? $required->has($a->id) : $a->is_required)->pluck('id');
            if ($ids->isEmpty() || $ids->contains(fn ($id) => !$completedIds->has($id))) {
                return $i;
            }
        }

        return null; // finished
    }

    /**
     * Classmates per chapter (by milestone id) plus who finished each activity.
     *
     * @return array{chapters: array<string, array>, finished: array, activities: array<string, array{count: int, latest: ?string, when: ?string}>}
     */
    public function classmates(User $fellow, Track $track, Collection $milestones): array
    {
        $fellowIds = FellowTrack::where('track_id', $track->id)->where('fellow_id', '!=', $fellow->id)->pluck('fellow_id');
        $people = User::whereIn('id', $fellowIds)->where('show_in_track_feed', true)->get(['id', 'name', 'avatar_url', 'is_public', 'is_active', 'profile_completed_at'])->keyBy('id');
        $activityIds = $milestones->flatMap(fn ($m) => ($m->curriculumActivities ?? collect())->pluck('id'));
        if ($people->isEmpty() || $activityIds->isEmpty()) {
            return ['chapters' => [], 'finished' => [], 'activities' => []];
        }

        $done = FellowCurriculumProgress::whereIn('fellow_id', $people->keys())->whereIn('curriculum_activity_id', $activityIds)
            ->where('status', CurriculumStatus::COMPLETED->value)->get(['fellow_id', 'curriculum_activity_id', 'completed_at', 'reviewed_at']);

        // What is required of everybody: the chapters passed in carry what is optional for the viewer only.
        $required = \App\Models\TrackCurriculumActivity::whereIn('id', $activityIds)->where('is_required', true)->pluck('id')->flip();
        // Lessons that came into a chapter after a classmate had finished it do not put them back there.
        $added = FellowCurriculumProgress::whereIn('fellow_id', $people->keys())->whereIn('curriculum_activity_id', $activityIds)
            ->where('catch_up', true)->where('status', '!=', CurriculumStatus::COMPLETED->value)->get(['fellow_id', 'curriculum_activity_id'])->groupBy('fellow_id');

        $chapters = [];
        $finished = [];
        foreach ($done->groupBy('fellow_id')->union($people->keys()->mapWithKeys(fn ($id) => [$id => collect()])) as $id => $rows) {
            if (!$people->has($id)) {
                continue;
            }
            $person = $this->person($people[$id]);
            $index = $this->currentChapterIndex($milestones, collect($rows)->concat($added[$id] ?? [])->pluck('curriculum_activity_id')->flip(), $required);
            if ($index === null) {
                $finished[] = $person;
            } else {
                $chapters[$milestones->values()[$index]->id][] = $person;
            }
        }

        $activities = [];
        foreach ($done->groupBy('curriculum_activity_id') as $activityId => $rows) {
            $latest = $rows->sortByDesc(fn ($r) => ($r->completed_at ?? $r->reviewed_at)?->timestamp ?? 0)->first();
            $when = $latest->completed_at ?? $latest->reviewed_at;
            $recent = $when && $when->gt(now()->subDays(30));
            $activities[$activityId] = [
                'count' => $rows->count(),
                'latest' => $recent ? $this->person($people[$latest->fellow_id])['first'] : null,
                'when' => $recent ? $when->diffForHumans(['parts' => 1]) : null,
            ];
        }

        return ['chapters' => $chapters, 'finished' => $finished, 'activities' => $activities];
    }

    protected function person(User $u): array
    {
        $parts = preg_split('/\s+/', trim($u->name));

        return ['id' => $u->id, 'first' => $parts[0] ?? '', 'initials' => mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1)), 'photo' => $u->avatar, 'open' => $u->hasOpenPage()];
    }

    /** Small extras for the next-step card: daily review left and this week's case. */
    public function extras(User $fellow, Track $track): array
    {
        $out = [];
        if (FlashCard::where('track_id', $track->id)->where('is_active', true)->whereNull('curriculum_activity_id')->exists()) {
            $out['review_left'] = app(FlashReviewService::class)->todaysCards($fellow, $track)->count();
        }
        $detective = app(DetectiveService::class);
        if ($case = $detective->caseOfTheWeek($track)) {
            $out['case'] = ['title' => $case->title, 'url' => route('detective.show', $case), 'solved' => $detective->isSolved($fellow, $case)];
        }

        return $out;
    }

    /** "Due in 3 days", or null when the date is behind us. One wording for every page. */
    public static function dueIn(\Carbon\CarbonInterface $deadline): ?string
    {
        $minutes = now()->diffInMinutes($deadline, false);
        if ($minutes < 0) {
            return null;
        }
        $hours = max(1, (int) floor($minutes / 60));

        return 'Due in ' . ($hours < 24 ? $hours . ' ' . \Illuminate\Support\Str::plural('hour', $hours) : intdiv($hours, 24) . ' ' . \Illuminate\Support\Str::plural('day', intdiv($hours, 24)));
    }
}
