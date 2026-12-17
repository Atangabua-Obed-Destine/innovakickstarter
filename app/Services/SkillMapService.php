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

        $map = array_map(function (array $skill) use ($activities, $done, $routes) {
            $tagged = $activities->filter(fn ($a) => in_array($skill['key'], (array) $a->skills, true));
            $required = $tagged->where('is_required', true);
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
}
