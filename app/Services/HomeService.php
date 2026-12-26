<?php

namespace App\Services;

use App\Enums\CurriculumStatus as S;
use App\Enums\Tier;
use App\Models\AdminSetting;
use App\Models\FellowActivityDay;
use App\Models\FellowTrack;
use App\Models\Track;
use App\Models\User;
use App\Support\TrackExperience;
use Carbon\Carbon;
use Illuminate\Support\Str;

/** What the home page shows beside today's list: the current chapter, the week, the last weeks and the level. */
class HomeService
{
    public const WEEKS = 18;

    /** What each kind of activity is called on a day. */
    public const DID = [
        'step' => 'lesson steps', 'start' => 'a new lesson', 'submit' => 'work sent in', 'interview' => 'an interview', 'review' => 'daily review', 'quick_check' => 'quick checks', 'practice' => 'practice', 'detective' => 'a case',
        'typing' => 'typing', 'explain' => 'explaining', 'base_camp' => 'Base Camp', 'words' => 'key words', 'speak' => 'speaking', 'round' => 'a round', 'mentor' => 'a question', 'orientation' => 'orientation', 'help' => 'a question', 'race' => 'a race',
    ];

    public function __construct(protected CurriculumService $curriculum, protected CareerCapitalCalculator $capital) {}

    /**
     * The chapters as a path and the current one as small pieces, one per lesson.
     *
     * @return array{chapters: array<int, array>, now: ?array, with: array<int, array{first: string, initials: string}>}|null null when the curriculum was never opened
     */
    public function chapter(User $fellow, Track $track): ?array
    {
        $progress = $this->curriculum->fellowProgress($fellow, $track)->keyBy('curriculum_activity_id');
        if ($progress->isEmpty()) {
            return null;
        }
        $route = $this->curriculum->fellowRoute($fellow, $track);
        $numbers = $route['pathwayInfo']['chapter_numbers'] ?? [];
        $status = fn ($a) => ($p = $progress->get($a->id)) ? ($p->status instanceof S ? $p->status : S::tryFrom((string) $p->status)) ?? S::LOCKED : S::LOCKED;
        $now = null;
        $chapters = [];
        foreach ($route['milestones']->filter(fn ($m) => ($m->pathway_role ?? null) !== 'minor')->values() as $i => $m) {
            $lessons = ($m->curriculumActivities ?? collect())->sortBy('sequence_order')->values();
            $must = $lessons->where('is_required', true);
            $done = $must->filter(fn ($a) => $status($a) === S::COMPLETED)->count();
            $finished = $must->isNotEmpty() && $done === $must->count();
            $c = ['id' => $m->id, 'number' => $numbers[$m->id] ?? $i + 1, 'title' => preg_replace('/^Chapter\s+\d+\s*[:·.-]\s*/i', '', (string) ($m->story['chapter'] ?? $m->title)),
                'done' => $done, 'total' => $must->count(), 'finished' => $finished, 'now' => !$finished && $now === null];
            if ($c['now']) {
                $now = $c + ['bits' => $lessons->map(fn ($a) => [
                    'title' => \App\Support\LessonShape::kind($a)['name'] . ': ' . $a->title, 'url' => $status($a) === S::LOCKED ? null : route('curriculum.activity.show', $a),
                    ...match ($status($a)) {
                        S::COMPLETED => ['is' => 'p-done', 'says' => 'approved'], S::SUBMITTED, S::PEER_REVIEW, S::UNDER_REVIEW => ['is' => 'p-wait', 'says' => 'with the reviewers'],
                        S::REJECTED => ['is' => 'p-back', 'says' => 'came back with advice'], S::IN_PROGRESS, S::OVERDUE => ['is' => 'p-go', 'says' => 'in progress'],
                        S::AVAILABLE => ['is' => 'p-open', 'says' => 'open'], default => ['is' => '', 'says' => 'opens later'],
                    },
                ])->all()];
            }
            $chapters[] = $c;
        }

        // Before the choice of a pathway, its chapters are not in the list: the gap in the numbers is shown as the choice it is.
        foreach ($chapters as $i => $c) {
            $gap = $i > 0 ? $c['number'] - $chapters[$i - 1]['number'] - 1 : 0;
            if ($gap > 0) {
                array_splice($chapters, $i, 0, [['choice' => $gap, 'title' => 'Your pathway', 'finished' => false, 'now' => false]]);
                break;
            }
        }

        $near = $now ? app(CurriculumPageService::class)->classmates($fellow, $track, $route['milestones'])['chapters'][$now['id']] ?? [] : [];

        return ['chapters' => $chapters, 'now' => $now, 'with' => $near];
    }

    /**
     * One square per day, Monday to Sunday, the oldest week first.
     *
     * @return array{weeks: array<int, array{month: ?string, days: array<int, ?array>}>, active: int, best: int, run: int}
     */
    public function days(User $fellow, int $weeks = self::WEEKS): array
    {
        $from = now()->startOfWeek()->subWeeks($weeks - 1);
        $rows = FellowActivityDay::where('fellow_id', $fellow->id)->whereDate('day', '>=', $from->toDateString())->get()->keyBy(fn ($d) => $d->day->toDateString());
        $out = [];
        $month = null;
        for ($w = 0; $w < $weeks; $w++) {
            $days = [];
            $name = null;
            for ($d = 0; $d < 7; $d++) {
                $day = $from->copy()->addDays($w * 7 + $d);
                if ($day->isFuture()) {
                    $days[] = null;
                    continue;
                }
                $kinds = $rows->get($day->toDateString())?->kinds ?? [];
                $n = array_sum($kinds);
                $did = collect(array_keys($kinds))->map(fn ($k) => self::DID[$k] ?? null)->filter()->unique()->take(4)->implode(', ');
                $days[] = ['level' => $n === 0 ? 0 : ($n === 1 ? 1 : ($n < 5 ? 2 : ($n < 10 ? 3 : 4))), 'today' => $day->isToday(),
                    'tip' => $day->format('D j M') . ': ' . ($n ? $did : ($day->isToday() ? 'nothing yet' : 'nothing'))];
                if ($day->day === 1 || ($w === 0 && $d === 0)) {
                    $name = $day->format('M');
                }
            }
            $out[] = ['month' => $name !== $month ? $name : null, 'days' => $days];
            $month = $name ?? $month;
        }
        // Two names side by side would run into each other: the first one gives way.
        for ($w = 0; $w < 2; $w++) {
            if ($out[$w]['month'] && ($out[$w + 1]['month'] || ($out[$w + 2]['month'] ?? null))) {
                $out[$w]['month'] = null;
            }
        }

        return ['weeks' => $out, 'active' => $rows->count()];
    }

    /** Monday to Sunday of this week: which days counted. @return array<int, array{name: string, long: string, did: bool, now: bool, later: bool}> */
    public function week(User $fellow): array
    {
        $start = now()->startOfWeek();
        $did = FellowActivityDay::where('fellow_id', $fellow->id)->whereDate('day', '>=', $start->toDateString())->get('day')->map(fn ($d) => $d->day->toDateString())->flip();

        return array_map(function ($i) use ($start, $did) {
            $day = $start->copy()->addDays($i);

            return ['name' => $day->format('D')[0], 'long' => $day->format('l'), 'did' => $did->has($day->toDateString()), 'now' => $day->isToday(), 'later' => $day->isFuture()];
        }, range(0, 6));
    }

    /**
     * The level in this track and the way to the next one.
     *
     * @return array{name: string, next: ?string, percent: ?int, how: string}
     */
    public function level(User $fellow, Track $track): array
    {
        $x = TrackExperience::for($track);
        $tier = FellowTrack::where('fellow_id', $fellow->id)->where('track_id', $track->id)->first()?->tier;
        $tier = $tier instanceof Tier ? $tier : (Tier::tryFrom((string) $tier) ?? Tier::ROOKIE);
        $at = (float) (AdminSetting::getTierThresholds()['intern'] ?? 25);

        return match ($tier) {
            // Finishing the road is enough for the first step up (CareerCapitalCalculator::curriculumFloor).
            Tier::ROOKIE => ['name' => $x->levelTitle($tier), 'next' => $x->levelTitle(Tier::INTERN), 'percent' => $at > 0 ? (int) round(100 * min(1, $this->capital->curriculumFloor($fellow, $track) / $at)) : 0, 'how' => 'Every approved lesson moves this.'],
            Tier::ELITE => ['name' => $x->levelTitle($tier), 'next' => null, 'percent' => null, 'how' => 'You reached the highest level.'],
            default => ['name' => $x->levelTitle($tier), 'next' => $x->levelTitle($tier === Tier::INTERN ? Tier::PROFESSIONAL : Tier::ELITE), 'percent' => null, 'how' => 'The next level comes from interviews, presentations and work beyond the lessons.'],
        };
    }

    /**
     * What Nova says when he is clicked: first what is true about this fellow today, then small helps with the portal.
     *
     * @return string[]
     */
    public function kick(User $fellow, ?array $today, array $insights, int $streak): array
    {
        $good = collect($insights)->firstWhere('mood', 'good');
        $lines = array_filter([
            $good ? Str::finish($good['title'], '.') . ' ' . $good['why'] : null,
            $streak >= 2 ? "{$streak} days of practice in a row. One right answer today makes it " . ($streak + 1) . '.' : null,
            ($today['left'] ?? 0) === 1 ? 'Only one thing left on your list. You can do it.' : null,
            'Short on time? Press 5, 15 or 30 minutes above your list and I choose what fits.',
            'Press / and ask me anything: "What should I fix first?" works too.',
            'Stuck on a step? Every step in a lesson has a "Stuck?" button. Use it early.',
        ]);

        return array_values($lines);
    }
}
