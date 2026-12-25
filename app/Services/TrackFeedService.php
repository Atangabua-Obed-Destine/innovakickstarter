<?php

namespace App\Services;

use App\Models\FellowCurriculumProgress;
use App\Models\Presentation;
use App\Models\Track;
use App\Models\TrackFeedEvent;
use App\Models\TrackFeedKudo;
use App\Models\TrackMilestone;
use App\Models\User;
use App\Support\TrackExperience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * The track community feed. Events are recorded once per achievement; fellows
 * who hide themselves from the feed are filtered out when it is shown.
 * Recording never breaks the action that triggered it.
 */
class TrackFeedService
{
    public const STREAK_MILESTONES = [7, 14, 30, 60, 100];

    /** What the community page can be narrowed to => the kinds of moments. */
    public const SHOW = [
        'work' => ['What they built', ['project', 'presentation', 'detective', 'brief']],
        'posts' => ['Posts to read', ['brand_post']],
        'steps' => ['Steps forward', ['chapter', 'level_up', 'certificate', 'orientation', 'practice_streak']],
    ];

    public function record(User $fellow, string $trackId, string $type, string $title, ?string $body = null, ?string $url = null, ?string $subjectKey = null): ?TrackFeedEvent
    {
        try {
            return TrackFeedEvent::firstOrCreate(
                ['fellow_id' => $fellow->id, 'type' => $type, 'subject_key' => $subjectKey ?? md5($title)],
                ['track_id' => $trackId, 'title' => $title, 'body' => $body, 'url' => $this->safeUrl($url)]
            );
        } catch (QueryException $e) {
            report($e);

            return null;
        }
    }

    public function chapterCompleted(User $fellow, TrackMilestone $milestone): void
    {
        $chapter = $milestone->story['chapter'] ?? $milestone->title;
        $this->record($fellow, $milestone->track_id, 'chapter', "{$this->firstName($fellow)} completed {$chapter}", null, null, "milestone:{$milestone->id}");
    }

    /** Approved projects, case studies and Brand posts (with the public link when there is one). */
    public function workApproved(FellowCurriculumProgress $progress): void
    {
        $activity = $progress->curriculumActivity;
        $type = $activity?->type?->value ?? (string) $activity?->type;
        $name = $this->firstName($progress->fellow);
        $url = $progress->evidence_url;

        match (true) {
            $type === 'blog_post' => $this->record($progress->fellow, $activity->track_id, 'brand_post', "{$name} published a Brand post: {$activity->title}",
                $url ? 'Read it and leave a comment to support them.' : null, $url, "activity:{$activity->id}"),
            in_array($type, ['project', 'case_study'], true) && $progress->show_tell_video => $this->record($progress->fellow, $activity->track_id, 'project', "{$name} completed {$activity->title}",
                '🎬 Watch the Show & Tell video and leave a comment to support them.', $progress->show_tell_video['watch'], "activity:{$activity->id}"),
            in_array($type, ['project', 'case_study'], true) => $this->record($progress->fellow, $activity->track_id, 'project', "{$name} completed {$activity->title}",
                null, $this->isPortfolioLink($url) ? $url : null, "activity:{$activity->id}"),
            default => null,
        };
    }

    public function presentationApproved(Presentation $presentation): void
    {
        $this->record($presentation->fellow, $presentation->track_id, 'presentation',
            "{$this->firstName($presentation->fellow)} presented \"{$presentation->title}\"", "{$presentation->kindLabel()} at {$presentation->event_name}", null, "presentation:{$presentation->id}");
    }

    public function levelUp(User $fellow, Track $track, string $tier): void
    {
        $title = TrackExperience::for($track)?->levelTitle($tier) ?? ucfirst($tier);
        $this->record($fellow, $track->id, 'level_up', "{$this->firstName($fellow)} is now a {$title}", null, null, "tier:{$track->id}:{$tier}");
    }

    public function practiceStreak(User $fellow, string $trackId, int $streak): void
    {
        if (in_array($streak, self::STREAK_MILESTONES, true)) {
            $this->record($fellow, $trackId, 'practice_streak', "{$this->firstName($fellow)} reached a {$streak}-day practice streak", null, null, "streak:{$trackId}:{$streak}:" . now()->format('Y-m-d'));
        }
    }

    public function feed(Track $track, User $viewer, int $perPage = 20, ?string $show = null): LengthAwarePaginator
    {
        return $this->seen($track, $viewer)
            ->with('fellow:id,name,avatar_url,is_public,is_active,profile_completed_at')
            ->withCount('kudos')
            ->withExists(['kudos as given_kudos' => fn ($q) => $q->where('fellow_id', $viewer->id)])
            ->when($show && isset(self::SHOW[$show]), fn ($q) => $q->whereIn('type', self::SHOW[$show][1]))
            ->latest()
            ->paginate($perPage)->withQueryString();
    }

    /** The moments this fellow may see in the track. */
    protected function seen(Track $track, User $viewer): Builder
    {
        return TrackFeedEvent::where('track_id', $track->id)
            ->whereHas('fellow', fn ($q) => $q->where('show_in_track_feed', true)->orWhere('id', $viewer->id));
    }

    /** How many moments each filter would show; a filter without any is left out. @return array<string, int> */
    public function counts(Track $track, User $viewer): array
    {
        $types = $this->seen($track, $viewer)->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type');

        return array_filter(array_map(fn ($s) => (int) $types->only($s[1])->sum(), self::SHOW));
    }

    /**
     * Who applauded the fellow, the newest first.
     *
     * @return array{total: int, last: Collection<int, array{name: string, person: ?User, what: string}>}
     */
    public function received(User $fellow, Track $track): array
    {
        $kudos = TrackFeedKudo::with(['fellow:id,name,avatar_url', 'event'])
            ->whereHas('event', fn ($q) => $q->where('fellow_id', $fellow->id)->where('track_id', $track->id))->latest();

        return ['total' => (clone $kudos)->count(), 'last' => $kudos->limit(4)->get()->map(fn ($k) => [
            'name' => explode(' ', trim((string) $k->fellow?->name))[0] ?: 'A classmate', 'person' => $k->fellow, 'what' => $k->event->said()['what'],
        ])];
    }

    /**
     * The classmates around the fellow on the road: in the same chapter now, and already past it (they had the same questions).
     *
     * @return array{chapter: ?string, here: array, past: array}
     */
    public function around(User $fellow, Track $track): array
    {
        $milestones = app(CurriculumService::class)->fellowRoute($fellow, $track)['milestones']->filter(fn ($m) => ($m->pathway_role ?? null) !== 'minor')->values();
        $page = app(CurriculumPageService::class);
        $mine = FellowCurriculumProgress::where('fellow_id', $fellow->id)->where('status', \App\Enums\CurriculumStatus::COMPLETED->value)->pluck('curriculum_activity_id')->flip();
        $at = $page->currentChapterIndex($milestones, $mine);
        $all = $page->classmates($fellow, $track, $milestones);
        if ($at === null) {
            return ['chapter' => null, 'here' => $all['finished'], 'past' => []];
        }
        $past = $milestones->slice($at + 1)->reverse()->flatMap(fn ($m) => $all['chapters'][$m->id] ?? [])->all();

        return ['chapter' => preg_replace('/^Chapter\s+\d+\s*[:·.-]\s*/i', '', (string) ($milestones[$at]->story['chapter'] ?? $milestones[$at]->title)),
            'here' => $all['chapters'][$milestones[$at]->id] ?? [], 'past' => [...$all['finished'], ...$past]];
    }

    /** Toggle kudos; you can't give kudos to yourself. Returns [given, count]. */
    public function toggleKudos(User $fellow, TrackFeedEvent $event): array
    {
        abort_if($event->fellow_id === $fellow->id, 422, "You can't give kudos to yourself.");
        $existing = TrackFeedKudo::where('event_id', $event->id)->where('fellow_id', $fellow->id)->first();
        $existing ? $existing->delete() : TrackFeedKudo::create(['event_id' => $event->id, 'fellow_id' => $fellow->id]);
        $count = TrackFeedKudo::where('event_id', $event->id)->count();

        // Tell the person, once per giver and moment (taking kudos back and giving again doesn't send it twice).
        if (!$existing && $event->fellow && \Illuminate\Support\Facades\Cache::add("kudos-told:{$event->id}:{$fellow->id}", 1, now()->addDays(60))) {
            $first = explode(' ', trim($fellow->name))[0];
            $what = \Illuminate\Support\Str::limit($event->title, 90);
            \App\Models\Notification::send($event->fellow, \App\Models\Notification::TYPE_ACHIEVEMENT, "👏 {$first} gave you kudos", "For: {$what}",
                ['action_url' => route('community.index'), 'action_label' => 'See your track']);
            app(PushService::class)->send($event->fellow, "👏 {$first} gave you kudos", "For: {$what}", route('community.index'), 'kudos-' . $event->id);
        }

        return [!$existing, $count];
    }

    protected function firstName(?User $fellow): string
    {
        $parts = preg_split('/\s+/', trim((string) $fellow?->name));

        return ($parts[0] ?? 'A fellow') . (isset($parts[1]) ? ' ' . mb_substr($parts[1], 0, 1) . '.' : '');
    }

    protected function safeUrl(?string $url): ?string
    {
        return $url && preg_match('#^https?://#i', $url) && mb_strlen($url) <= 500 ? $url : null;
    }

    protected function isPortfolioLink(?string $url): bool
    {
        return (bool) ($url && preg_match('#^https?://(www\.)?(github\.com|lookerstudio\.google\.com|datastudio\.google\.com|kaggle\.com|colab\.research\.google\.com)/#i', $url));
    }
}
