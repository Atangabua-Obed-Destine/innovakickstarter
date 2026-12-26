<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Pathways inside a track: a shared core, then one chosen pathway (the "major"),
 * optional chapters from other pathways ("minors"), then shared chapters again.
 *
 * Definitions live in tracks.experience.pathways:
 *   [{"key": "backend", "title": "Backend", "icon": "🛠️", "stack": "PHP + Laravel + MySQL",
 *     "alternatives": ["Node/Express", ...], "summary": "...", "demand": "...", "requirements"?: "laptop needs..."}]
 * Chapters (milestones) carry `pathways` (null = everyone). Activities may also carry
 * `pathways` for role-specific work inside a shared chapter.
 *
 * A track without definitions behaves exactly as before (every method answers "applies").
 *
 * Gating for pathway tracks: a chapter unlocks when every EARLIER chapter that counts for
 * the fellow (core + major) is complete. Minors unlock once the core is complete and never
 * block anything. Lessons marked catch_up for a fellow never block a chapter either.
 */
class PathwayService
{
    /** @var array<string, bool>|null which chapters are complete, while a page only reads (see reading()) */
    protected ?array $complete = null;

    /** @var array<string, Collection> the chapters of a track in order, for the same time */
    protected array $chapters = [];

    /**
     * Run $read while each chapter's "complete for this fellow" is looked up once. A chapter is open when all the ones
     * before it are complete, so a page that lists the chapters asks the same questions over and over. Only for code
     * that completes no lesson: outside of it every answer comes fresh from the database.
     */
    public function reading(\Closure $read): mixed
    {
        $outer = $this->complete;
        $this->complete ??= [];
        try {
            return $read();
        } finally {
            $this->complete = $outer;
            $this->chapters = $outer === null ? [] : $this->chapters;
        }
    }

    /** The open chapters of a track in order: looked up once while a page only reads. */
    protected function chaptersOf(string $trackId, ?Track $track = null): Collection
    {
        $look = fn () => TrackMilestone::where('track_id', $trackId)->where('is_active', true)->orderBy('sequence_order')->get();
        $all = $this->complete === null ? $look() : $this->chapters[$trackId] ??= $look();

        return $track ? $all->each->setRelation('track', $track) : $all;
    }

    /** Is the chapter complete for this fellow? $look asks the database. */
    public function complete(User $fellow, TrackMilestone $milestone, \Closure $look): bool
    {
        return $this->complete === null ? $look() : $this->complete[$fellow->id . ':' . $milestone->id] ??= $look();
    }

    /** @var array<string, ?FellowTrack> */
    private array $enrolments = [];

    public function definitions(?Track $track): array
    {
        return array_values(array_filter((array) ($track?->experience['pathways'] ?? []), fn ($p) => is_array($p) && !empty($p['key'])));
    }

    public function hasPathways(?Track $track): bool
    {
        return $this->definitions($track) !== [];
    }

    /** The pathway's name for people ("Machine Learning" for "ml"). */
    public function title(?Track $track, ?string $key): ?string
    {
        if (!$key) {
            return null;
        }

        return collect($this->definitions($track))->firstWhere('key', $key)['title'] ?? ucfirst($key);
    }

    public function definition(Track $track, ?string $key): ?array
    {
        return collect($this->definitions($track))->firstWhere('key', $key);
    }

    public function enrolment(User $fellow, Track $track): ?FellowTrack
    {
        $k = $fellow->id . ':' . $track->id;
        if (!array_key_exists($k, $this->enrolments)) {
            $this->enrolments[$k] = FellowTrack::where('fellow_id', $fellow->id)->where('track_id', $track->id)->first();
        }

        return $this->enrolments[$k];
    }

    public function forget(User $fellow, Track $track): void
    {
        unset($this->enrolments[$fellow->id . ':' . $track->id]);
    }

    public function major(User $fellow, Track $track): ?string
    {
        return $this->enrolment($fellow, $track)?->pathway;
    }

    /** @return string[] milestone ids taken as minors */
    public function minors(User $fellow, Track $track): array
    {
        return array_values(array_map('strval', (array) ($this->enrolment($fellow, $track)?->minors ?? [])));
    }

    /**
     * How a chapter relates to a fellow: 'core' (everyone), 'major', 'minor', or null (not theirs).
     */
    public function role(User $fellow, TrackMilestone $milestone): ?string
    {
        $tags = (array) ($milestone->pathways ?? []);
        if ($tags === []) {
            return 'core';
        }
        $track = $milestone->relationLoaded('track') ? $milestone->track : Track::find($milestone->track_id);
        $major = $track ? $this->major($fellow, $track) : null;
        if ($major && in_array($major, $tags, true)) {
            return 'major';
        }
        if ($track && in_array((string) $milestone->id, $this->minors($fellow, $track), true)) {
            return 'minor';
        }

        return null;
    }

    public function appliesTo(User $fellow, TrackMilestone $milestone): bool
    {
        return $this->role($fellow, $milestone) !== null;
    }

    /** Does a (possibly role-specific) activity apply to this fellow? */
    public function activityApplies(User $fellow, TrackCurriculumActivity $activity): bool
    {
        $tags = (array) ($activity->pathways ?? []);
        if ($tags === []) {
            return true;
        }
        $track = $activity->relationLoaded('track') ? $activity->track : Track::find($activity->track_id);
        $major = $track ? $this->major($fellow, $track) : null;

        return $major === null || in_array($major, $tags, true);
    }

    /** Required, active activity ids of a chapter that count for this fellow (catch-up lessons excluded). */
    public function requiredIdsIn(User $fellow, TrackMilestone $milestone): Collection
    {
        $acts = $milestone->curriculumActivities()->where('is_required', true)->where('is_active', true)->get(['id', 'pathways', 'track_id']);
        if ($milestone->relationLoaded('track')) {
            $acts->each->setRelation('track', $milestone->track);
        }
        $acts = $acts->filter(fn ($a) => $this->activityApplies($fellow, $a));

        return $acts->pluck('id')->diff($this->catchUpIds($fellow, $acts->pluck('id')))->values();
    }

    /**
     * Lessons that were added to a chapter after this fellow had finished it, and that they have not done: recommended,
     * never required of them. Every count of "what this fellow must do" leaves them out.
     */
    public function catchUpIds(User $fellow, ?Collection $among = null): Collection
    {
        return FellowCurriculumProgress::where('fellow_id', $fellow->id)->when($among, fn ($q) => $q->whereIn('curriculum_activity_id', $among))
            ->where('catch_up', true)->where('status', '!=', CurriculumStatus::COMPLETED->value)->pluck('curriculum_activity_id');
    }

    /** The lessons without those of catchUpIds() (as keys), unless nothing would be left. */
    public static function withoutAdded(Collection $lessons, Collection $added): Collection
    {
        $rest = $lessons->reject(fn ($a) => $added->has($a->id));

        return $rest->isEmpty() ? $lessons : $rest;
    }

    /** The chapters that count for this fellow, in order, each with its role. */
    public function milestones(User $fellow, Track $track): Collection
    {
        return TrackMilestone::where('track_id', $track->id)->where('is_active', true)->orderBy('sequence_order')->get()
            ->each->setRelation('track', $track)->map(fn ($m) => $m->setAttribute('pathway_role', $this->role($fellow, $m)))
            ->filter(fn ($m) => $m->pathway_role !== null)->values();
    }

    /** Required activity ids across the track for this fellow (core + major; minors and catch-up excluded). */
    public function requiredActivityIds(User $fellow, Track $track): Collection
    {
        if (!$this->hasPathways($track)) {
            return TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->where('is_required', true)->pluck('id')
                ->diff($this->catchUpIds($fellow))->values();
        }

        return $this->milestones($fellow, $track)->whereIn('pathway_role', ['core', 'major'])
            ->flatMap(fn ($m) => $this->requiredIdsIn($fellow, $m))->values();
    }

    /**
     * The activity ids a fellow's work is measured against, one set per possible route: shared chapters
     * plus one pathway (role-specific work included). One set when the fellow has chosen; one per pathway
     * before that, so callers take the largest and nothing drops when the fellow chooses. Minors are
     * extras: they can earn points but never make the target bigger. Empty for tracks without pathways.
     *
     * @return Collection<string, Collection> pathway key => ids as keys
     */
    public function routes(User $fellow, Track $track): Collection
    {
        $keys = collect($this->definitions($track))->pluck('key');
        if ($keys->isEmpty()) {
            return collect();
        }
        $major = $this->major($fellow, $track);
        $tags = TrackMilestone::where('track_id', $track->id)->where('is_active', true)->get(['id', 'pathways'])->keyBy('id');
        $activities = TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->get(['id', 'milestone_id', 'pathways']);
        $on = fn (?array $t, string $key) => !$t || in_array($key, $t, true);

        return ($major ? collect([$major]) : $keys)->mapWithKeys(fn ($key) => [$key => $activities
            ->filter(fn ($a) => $on($a->pathways, $key) && (!$a->milestone_id || ($tags->has($a->milestone_id) && $on($tags[$a->milestone_id]->pathways, $key))))
            ->pluck('id')->flip()]);
    }

    /**
     * The chapter number a fellow sees. Without pathways: position in the track. With pathways:
     * shared chapters count in order, a pathway's chapters continue after the core (7, 8, 9 in
     * Software Engineering) whichever pathway it is, and shared chapters after the pathways
     * continue after the longest pathway (10, 11).
     */
    public function chapterNumber(TrackMilestone $milestone, ?Collection $all = null, ?string $pathway = null): int
    {
        $all ??= $this->chaptersOf($milestone->track_id);
        $before = $all->filter(fn ($m) => $m->sequence_order < $milestone->sequence_order);
        $shared = $before->filter(fn ($m) => empty($m->pathways))->count();
        $tags = (array) ($milestone->pathways ?? []);
        if ($tags) {
            // Along one pathway's route (the fellow's, when known; otherwise the shortest one through this chapter).
            $routes = $pathway && in_array($pathway, $tags, true) ? [$pathway] : $tags;

            return $shared + 1 + min(array_map(fn ($t) => $before->filter(fn ($m) => in_array($t, (array) ($m->pathways ?? []), true))->count(), $routes));
        }
        $tagged = $before->filter(fn ($m) => !empty($m->pathways));
        $longest = $tagged->flatMap(fn ($m) => (array) $m->pathways)->unique()
            ->map(fn ($p) => $tagged->filter(fn ($m) => in_array($p, (array) $m->pathways, true))->count())->max() ?? 0;

        return $shared + 1 + $longest;
    }

    /** A shared chapter after the pathways, for a fellow who has not chosen a pathway yet. */
    public function waitsForChoice(User $fellow, TrackMilestone $milestone): bool
    {
        if (!empty($milestone->pathways)) {
            return false;
        }
        $track = $milestone->relationLoaded('track') ? $milestone->track : Track::find($milestone->track_id);

        return $track && $this->hasPathways($track) && !$this->major($fellow, $track)
            && $this->chaptersOf($track->id, $track)->contains(fn ($m) => $m->sequence_order < $milestone->sequence_order && !empty($m->pathways));
    }

    /** Is this pathway-track chapter unlocked for the fellow? */
    public function isUnlocked(User $fellow, TrackMilestone $milestone): bool
    {
        $role = $this->role($fellow, $milestone);
        if ($role === null) {
            return false;
        }
        $earlier = $this->chaptersOf($milestone->track_id, $milestone->relationLoaded('track') ? $milestone->track : null)
            ->filter(fn ($m) => $m->sequence_order < $milestone->sequence_order);
        // Shared chapters after the pathways wait until a pathway is chosen: without one, no pathway chapter
        // would count and the fellow would jump from the shared core straight to the end.
        if ($role === 'core' && $this->waitsForChoice($fellow, $milestone)) {
            return false;
        }
        foreach ($earlier as $m) {
            $r = $this->role($fellow, $m);
            $needed = $role === 'minor' ? $r === 'core' : in_array($r, ['core', 'major'], true);
            if ($needed && !$m->isCompletedBy($fellow)) {
                return false;
            }
        }

        return true;
    }

    /** Is the shared core (all untagged chapters before the first pathway chapter) complete? */
    public function coreComplete(User $fellow, Track $track): bool
    {
        foreach ($this->chaptersOf($track->id, $track) as $m) {
            if (!empty($m->pathways)) {
                return true;
            }
            if (!$m->isCompletedBy($fellow)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Choose a major pathway (and optional minor chapters). Keeps all completed work.
     *
     * @return array{ok: bool, error?: string}
     */
    public function choose(User $fellow, Track $track, string $pathway, array $minorMilestoneIds = []): array
    {
        if (!$this->definition($track, $pathway)) {
            return ['ok' => false, 'error' => 'That pathway does not exist in this track.'];
        }
        $enrolment = $this->enrolment($fellow, $track);
        if (!$enrolment) {
            return ['ok' => false, 'error' => 'You are not enrolled in this track.'];
        }
        $allowed = TrackMilestone::where('track_id', $track->id)->where('is_active', true)->whereNotNull('pathways')->get()
            ->reject(fn ($m) => in_array($pathway, (array) $m->pathways, true))->pluck('id')->map(fn ($id) => (string) $id)->all();
        $minors = array_values(array_unique(array_intersect(array_map('strval', $minorMilestoneIds), $allowed)));

        // The Job Market target role follows the pathway, unless the fellow picked another role themselves.
        $roleFor = fn (?string $p) => app(JobMarketService::class)->pathwayRole($track, $p)['key'] ?? null;
        $role = $enrolment->career_role;
        if (!$role || $role === $roleFor($enrolment->pathway)) {
            $role = $roleFor($pathway) ?? $role;
        }
        $enrolment->forceFill(['pathway' => $pathway, 'minors' => $minors, 'career_role' => $role, 'pathway_chosen_at' => $enrolment->pathway_chosen_at ?? now()])->save();
        $this->forget($fellow, $track);
        app(CurriculumService::class)->initializeFellowCurriculum($fellow, $track);

        return ['ok' => true];
    }
}
