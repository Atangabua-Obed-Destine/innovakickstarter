<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Support\TrackExperience;

/**
 * How far a fellow has built each skill of their track: points earned on
 * approved activities tagged with the skill, out of the points available
 * on required activities tagged with it.
 */
class SkillMapService
{
    /**
     * $until shows the map as it was at that moment; $except leaves one activity out (to show what it added).
     *
     * @return array<int, array{key: string, label: string, description: string, earned: int, available: int, percent: int, completed: int, total: int}>
     */
    public function forFellow(User $fellow, Track $track, ?\DateTimeInterface $until = null, ?string $except = null): array
    {
        $skills = TrackExperience::for($track)?->skills() ?? [];

        $activities = TrackCurriculumActivity::where('track_id', $track->id)
            ->where('is_active', true)
            ->whereNotNull('skills')
            ->get(['id', 'points', 'skills', 'is_required']);

        $done = FellowCurriculumProgress::where('fellow_id', $fellow->id)
            ->whereIn('curriculum_activity_id', $activities->pluck('id'))
            ->where('status', CurriculumStatus::COMPLETED->value)
            ->when($until, fn ($q) => $q->where('completed_at', '<=', $until))
            ->when($except, fn ($q) => $q->where('curriculum_activity_id', '!=', $except))
            ->pluck('points_awarded', 'curriculum_activity_id');

        // Pathway tracks: the target is the fellow's own route (before choosing: the route with the most of this skill).
        $routes = app(PathwayService::class)->routes($fellow, $track);
        $added = app(PathwayService::class)->catchUpIds($fellow)->flip();

        $map = array_map(function (array $skill) use ($activities, $done, $routes, $added) {
            $tagged = $activities->filter(fn ($a) => in_array($skill['key'], (array) $a->skills, true));
            // A lesson that is optional for this fellow does not hold a skill back, unless it is the only one that teaches it.
            $required = PathwayService::withoutAdded($tagged->where('is_required', true), $added);
            if ($routes->isNotEmpty()) {
                $required = $routes->map(fn ($ids) => $required->filter(fn ($a) => $ids->has($a->id)))->sortByDesc(fn ($set) => $set->sum('points'))->first();
            }
            $available = (int) $required->sum('points');
            $earned = (int) $tagged->sum(fn ($a) => (int) ($done[$a->id] ?? 0));

            return [
                'key' => $skill['key'],
                'label' => $skill['label'],
                'description' => $skill['description'] ?? '',
                'earned' => $earned,
                'available' => $available,
                'percent' => $available > 0 ? (int) min(100, round(100 * $earned / $available)) : 0,
                'completed' => $required->filter(fn ($a) => isset($done[$a->id]))->count(),
                'total' => $required->count(),
            ];
        }, $skills);

        // Professional communication: the reviewers' "Communication" scores on approved chapter projects (reviewed work only).
        if (!$until && !$except && app(Language\LanguageService::class)->content($track)) {
            $reviewed = app(Language\LanguageService::class)->reviewedCommunication($fellow, $track);
            if ($reviewed['total'] > 0) {
                $earned = (int) collect($reviewed['scores'])->sum('score');
                $available = $reviewed['total'] * 100;
                $map[] = [
                    'key' => 'communication',
                    'label' => 'Professional communication',
                    'description' => 'How clearly you explain your work: point first, the right words, numbers with context, honest limits and a next step. Scored by reviewers on every chapter project.',
                    'earned' => $earned,
                    'available' => $available,
                    'percent' => (int) min(100, round(100 * $earned / $available)),
                    'completed' => count($reviewed['scores']),
                    'total' => $reviewed['total'],
                ];
            }
        }

        return $map;
    }

    /**
     * What opens when a fellow taps a skill: the next lesson that builds it (and whether it is open yet),
     * the lessons that already built it, its Practice Lab challenges, and how often real job adverts ask for it.
     *
     * @return array<string, array{next: ?array, built: array, practice: ?array, market: ?array}> by skill key
     */
    public function details(User $fellow, Track $track): array
    {
        $keys = array_column(TrackExperience::for($track)?->skills() ?? [], 'key');
        $activities = TrackCurriculumActivity::with('milestone')->where('track_id', $track->id)->where('is_active', true)
            ->whereNotNull('skills')->get(['id', 'title', 'skills', 'is_required', 'milestone_id', 'sequence_order'])
            ->sortBy(fn ($a) => sprintf('%06d-%06d', $a->milestone?->sequence_order ?? 0, $a->sequence_order ?? 0))->values();
        $progress = FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereIn('curriculum_activity_id', $activities->pluck('id'))->get(['curriculum_activity_id', 'status', 'completed_at'])
            ->keyBy('curriculum_activity_id');
        $routes = app(PathwayService::class)->routes($fellow, $track);
        $added = app(PathwayService::class)->catchUpIds($fellow)->flip();
        $onRoute = fn ($a) => $routes->isEmpty() || $routes->contains(fn ($ids) => $ids->has($a->id));
        $unlocked = [];
        $isOpen = function ($a) use ($fellow, $progress, &$unlocked) {
            $status = $progress[$a->id]->status ?? null;
            if ($status && !in_array($status instanceof \BackedEnum ? $status->value : $status, ['locked'], true)) {
                return true;
            }

            return $a->milestone ? ($unlocked[$a->milestone_id] ??= $a->milestone->isUnlockedFor($fellow)) : true;
        };
        $done = fn ($a) => ($progress[$a->id]->status ?? null) === CurriculumStatus::COMPLETED || ($progress[$a->id]->status ?? null) === CurriculumStatus::COMPLETED->value;

        $practice = \App\Models\PracticeChallenge::where('track_id', $track->id)->where('is_active', true)->get(['id', 'skill'])->groupBy('skill');
        $solved = \App\Models\PracticeAttempt::where('fellow_id', $fellow->id)->where('correct', true)->distinct()->pluck('challenge_id')->flip();
        $market = app(JobMarketService::class)->data($track);

        $out = [];
        foreach ($keys as $key) {
            $tagged = $activities->filter(fn ($a) => in_array($key, (array) $a->skills, true) && $onRoute($a));
            $next = PathwayService::withoutAdded($tagged->where('is_required', true), $added)->first(fn ($a) => !$done($a));
            $chapter = fn ($a) => (string) ($a->milestone?->story['chapter'] ?? $a->milestone?->title ?? '');
            $challenges = $practice[$key] ?? collect();

            $out[$key] = [
                'next' => $next ? ['title' => $next->title, 'chapter' => $chapter($next), 'open' => $isOpen($next), 'url' => route('curriculum.activity.show', $next)] : null,
                'built' => $tagged->filter($done)->sortByDesc(fn ($a) => $progress[$a->id]->completed_at)->take(3)
                    ->map(fn ($a) => ['title' => $a->title, 'url' => route('curriculum.activity.show', $a), 'when' => $progress[$a->id]->completed_at?->diffForHumans()])->values()->all(),
                'practice' => $challenges->isNotEmpty() ? ['total' => $challenges->count(), 'solved' => $challenges->filter(fn ($c) => $solved->has($c->id))->count(),
                    'url' => route('practice.index') . '#skill-' . $key] : null,
                'market' => $market ? $this->asked($market, $key) : null,
            ];
        }

        return $out;
    }

    /** The job-advert skill this track skill prepares for (the most asked one), with a real line from an advert. */
    protected function asked(array $market, string $key): ?array
    {
        $skill = collect($market['skills'] ?? [])
            ->filter(fn ($s) => ($s['frequency'] ?? 0) > 0 && !empty($s['count']) && in_array($key, (array) ($s['curriculum']['skills'] ?? []), true))
            ->filter(fn ($s) => ($s['scope'] ?? null) !== 'game' || $key === 'game')
            ->sortByDesc('frequency')->first();
        if (!$skill) {
            return null;
        }
        $quotes = collect($skill['quotes'] ?? []);
        $quote = $quotes->firstWhere('market', 'Africa') ?? $quotes->first();

        return ['label' => $skill['label'], 'count' => (int) $skill['count'], 'of' => (int) round($skill['count'] / $skill['frequency']),
            'percent' => (int) round(100 * $skill['frequency']), 'why' => $skill['why'] ?? null,
            'quote' => $quote ? ['text' => $quote['text'], 'company' => $quote['company'] ?? null, 'market' => $quote['market'] ?? null] : null];
    }
}
