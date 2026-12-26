<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Enums\Tier;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\Language\LanguageSpeech;
use App\Models\LessonFeedback;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\Language\LanguageService;
use App\Services\Language\LessonTalkService;
use App\Support\TrackExperience;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * "My growth": where a fellow stands in their track, what changed, how to step up,
 * whether they work at the level they have already shown, and whether the track suits
 * them. Every line comes from something they did; when there is not enough to say
 * something true, it says what is still needed instead.
 */
class GrowthService
{
    /** Reviewed pieces needed before comparing a fellow's best with their usual. */
    protected const REVIEWS_NEEDED = 3;

    public function __construct(
        protected SkillMapService $skills,
        protected LanguageService $language,
        protected LessonTalkService $talks,
        protected UnderstandingService $understanding,
        protected CurriculumPageService $page,
        protected JobMarketService $market,
        protected CareerCapitalCalculator $capital,
    ) {}

    public function page(User $fellow, Track $track): array
    {
        $reviewed = $this->reviewed($fellow, $track);
        $speeches = $this->language->content($track) ? LanguageSpeech::where('fellow_id', $fellow->id)->where('track_id', $track->id)->orderBy('id')->get() : collect();
        $skills = $this->skillsNow($fellow, $track);
        $marks = $this->understanding->marks($fellow, $track);
        $lessons = TrackCurriculumActivity::whereIn('id', array_keys($marks))->get(['id', 'title'])->keyBy('id');

        return [
            'line' => $this->line($fellow, $track),
            'path' => $this->path($fellow, $track),
            'steps' => $this->stepUps($fellow, $track, $marks, $lessons),
            'skills' => $skills,
            'strong' => collect($marks)->filter(fn ($l) => $l === 'strong')->keys()->map(fn ($id) => $lessons->get($id))->filter()->values(),
            'voice' => $this->voice($track, $speeches),
            'potential' => $this->potential($reviewed),
            'goal' => $this->goal($fellow, $track),
            'capital' => $this->capitalParts($fellow, $track),
            'fit' => $this->fit($fellow, $track, $skills, $speeches),
        ];
    }

    /**
     * The fellow's own road: every chapter on their route with how much of its required work is approved.
     * This moves with each approved lesson. The level (Career Capital) is shown beside it: finishing the
     * road reaches the first level up; the levels above it still need interviews, presentations and more.
     */
    protected function path(User $fellow, Track $track): array
    {
        $exp = TrackExperience::for($track);
        $enrolment = FellowTrack::where('fellow_id', $fellow->id)->where('track_id', $track->id)->first();
        $next = $this->capital->getPointsToNextTier($fellow, $track);
        $route = app(CurriculumService::class)->fellowRoute($fellow, $track);
        $done = FellowCurriculumProgress::where('fellow_id', $fellow->id)->where('status', CurriculumStatus::COMPLETED->value)->pluck('completed_at', 'curriculum_activity_id');
        $numbers = $route['pathwayInfo']['chapter_numbers'] ?? [];
        $current = null;
        $chapters = $route['milestones']->filter(fn ($m) => ($m->pathway_role ?? null) !== 'minor')->values()->map(function ($m, $i) use ($done, $numbers, &$current) {
            $ids = ($m->curriculumActivities ?? collect())->where('is_required', true)->pluck('id');
            $n = $ids->filter(fn ($id) => $done->has($id))->count();
            $finished = $ids->isNotEmpty() && $n === $ids->count();
            $c = ['id' => $m->id, 'number' => $numbers[$m->id] ?? $i + 1, 'title' => preg_replace('/^Chapter\s+\d+\s*[:·.-]\s*/i', '', (string) ($m->story['chapter'] ?? $m->title)),
                'done' => $n, 'total' => $ids->count(), 'percent' => $ids->count() ? (int) round(100 * $n / $ids->count()) : 0, 'finished' => $finished, 'current' => !$finished && $current === null];
            $current = $c['current'] ? $c : $current;

            return $c;
        });
        $ids = $route['milestones']->flatMap(fn ($m) => ($m->curriculumActivities ?? collect())->pluck('id'));
        $mine = $done->only($ids->all());

        return [
            'level' => $exp->levelTitle($enrolment?->tier), 'next' => $next['tier'] ? $exp->levelTitle($next['tier']) : null,
            'score' => round((float) ($enrolment?->score ?? 0), 2), 'at' => $next['threshold'] ?? null,
            // Finishing the road is enough for the first level up (see CareerCapitalCalculator::curriculumFloor).
            'road_to' => ($next['tier'] ?? null) === Tier::INTERN ? $exp->levelTitle(Tier::INTERN) : null,
            // Before a pathway is chosen, its chapters are not on the road yet.
            'to_choose' => max(0, (int) $chapters->max('number') - $chapters->count()), 'chapters' => $chapters->all(), 'current' => $current, 'finished' => $chapters->where('finished', true)->count(),
            'done' => $chapters->sum('done'), 'total' => $chapters->sum('total'),
            'recent' => $mine->filter(fn ($at) => $at && $at->gte(now()->subDays(30)))->count(),
        ];
    }

    /**
     * At most three concrete things to do next, the most useful first.
     *
     * @return array<int, array{icon: string, title: string, why: string, url: string, cta: string}>
     */
    protected function stepUps(User $fellow, Track $track, array $marks, Collection $lessons): array
    {
        $out = [];
        $step = app(OrientationService::class)->isRequired($fellow, $track->id) ? null : $this->page->stepFor($fellow, $track);
        $skillNames = collect(TrackExperience::for($track)->skills())->pluck('label', 'key');
        if ($step === null) {
            $out[] = ['icon' => 'user', 'title' => 'Do your orientation', 'why' => 'Your growth starts to count when Chapter 1 opens.', 'url' => route('curriculum.orientation'), 'cta' => 'Start'];
        } elseif ($step['kind'] === 'fix') {
            $out[] = ['icon' => 'back', 'title' => 'Fix and send again: ' . Str::after($step['title'], 'Project: '), 'why' => 'You already did most of the work. The advice tells you the part that is missing.', 'url' => $step['url'], 'cta' => 'Open'];
        }
        if ($id = array_search('shaky', $marks, true)) {
            if ($lessons->has($id) && $step && ($step['activity']->id ?? null) !== $id) {
                $out[] = ['icon' => 'eye', 'title' => 'Go back once to: ' . $lessons[$id]->title, 'why' => 'Your answers show one idea there is not clear yet. Later lessons use it.', 'url' => route('curriculum.activity.show', $id), 'cta' => 'Look again'];
            }
        }
        if ($step && in_array($step['kind'], ['continue', 'start'], true)) {
            $grows = $skillNames->only((array) $step['activity']->skills)->take(2)->implode(' and ');
            $out[] = ['icon' => 'book', 'title' => ($step['kind'] === 'start' ? 'Start: ' : 'Finish: ') . $step['title'], 'why' => ($grows ? "It builds {$grows}" : 'It moves you along your chapter') . " and is worth up to {$step['points']} points.", 'url' => $step['url'], 'cta' => 'Open'];
        } elseif ($step && in_array($step['kind'], ['pathway', 'unopened'], true)) {
            $out[] = ['icon' => 'route', 'title' => $step['title'], 'why' => 'Your next chapter waits for this.', 'url' => $step['url'], 'cta' => 'Open'];
        }
        if ($lesson = $this->talks->waiting($fellow, $track)) {
            $focus = $this->talks->focus($fellow, $track);
            $out[] = ['icon' => 'mic', 'title' => "Tell {$this->talks->talk($lesson)['from']['name']} about: {$lesson->title}", 'why' => "Work on one thing: {$focus['label']}.", 'url' => route('curriculum.activity.show', $lesson) . '#talk', 'cta' => 'Talk'];
        }

        return array_slice($out, 0, 3);
    }

    /** Each skill now and 30 days ago, with the lessons that built it and the one that grows it next. */
    protected function skillsNow(User $fellow, Track $track): array
    {
        $before = collect($this->skills->forFellow($fellow, $track, now()->subDays(30)))->keyBy('key');
        $more = $this->skills->details($fellow, $track);

        // The reviewers' score for professional communication has its own place on the page (how you speak, and your best).
        return collect($this->skills->forFellow($fellow, $track))->where('total', '>', 0)->where('label', '!=', 'Professional communication')
            ->map(fn ($s) => $s + ['before' => (int) ($before[$s['key']]['percent'] ?? 0), 'more' => $more[$s['key']] ?? null])
            ->sortByDesc('percent')->values()->all();
    }

    /** First and latest talk side by side, and how each part moved. */
    protected function voice(Track $track, Collection $speeches): ?array
    {
        $standard = collect($this->language->content($track)['standard'] ?? []);
        if ($standard->isEmpty()) {
            return null;
        }
        if ($speeches->isEmpty()) {
            return ['count' => 0];
        }
        // One talk can be lucky: compare the first three with the last three when there are enough.
        $few = $speeches->count() < 6;
        $first = $few ? $speeches->take(1) : $speeches->take(3);
        $last = $speeches->count() === 1 ? collect() : ($few ? $speeches->take(-1) : $speeches->take(-3));
        // A part that a question left no room for was not rated: leave it out instead of counting it as zero.
        $avg = fn (Collection $set, string $key) => ($rated = $set->map(fn ($s) => $s->scores[$key] ?? null)->filter())->isEmpty() ? null : round($rated->avg(), 1);
        $parts = $standard->map(fn ($d) => ['label' => $d['label'], 'how' => $d['what_it_means'], 'first' => $avg($first, $d['key']), 'now' => $avg($last, $d['key'])])
            ->filter(fn ($p) => $p['first'] !== null || $p['now'] !== null)->map(fn ($p) => ['first' => $p['first'] ?? $p['now']] + $p)->values();

        return [
            'count' => $speeches->count(), 'averaged' => !$few, 'parts' => $parts->all(), 'first' => $speeches->first(), 'latest' => $speeches->count() > 1 ? $speeches->last() : null,
            'better' => $parts->filter(fn ($p) => $p['now'] !== null && $p['now'] > $p['first'])->sortByDesc(fn ($p) => $p['now'] - $p['first'])->first(),
            'trend' => $speeches->take(-10)->map(fn ($s) => ['score' => (float) $s->overall, 'on' => $s->created_at->format('j M')])->values()->all(),
        ];
    }

    protected function reviewed(User $fellow, Track $track): Collection
    {
        return FellowCurriculumProgress::where('fellow_id', $fellow->id)->where('status', CurriculumStatus::COMPLETED->value)->where('score_awarded', '>', 0)
            ->whereHas('curriculumActivity', fn ($q) => $q->where('track_id', $track->id))->with('curriculumActivity:id,title,evaluation_rubric')->orderBy('completed_at')->get();
    }

    /** Their best reviewed work against their usual: the level they can reach, because they already did. */
    protected function potential(Collection $reviewed): array
    {
        $n = $reviewed->count();
        if ($n < self::REVIEWS_NEEDED) {
            return ['ready' => false, 'have' => $n, 'need' => self::REVIEWS_NEEDED];
        }
        $best = $reviewed->sortByDesc('score_awarded')->first();
        $usual = (int) round($reviewed->take(-6)->avg('score_awarded'));
        // The criterion where the reviewers take most away, over the last six pieces.
        $criteria = [];
        foreach ($reviewed->take(-6) as $p) {
            foreach ((array) $p->curriculumActivity?->evaluation_rubric as $i => $c) {
                $score = ((array) $p->rubric_scores)[$i] ?? null;
                if (is_numeric($score) && !empty($c['criterion'])) {
                    $criteria[trim($c['criterion'])][] = (int) $score;
                }
            }
        }
        $weak = collect($criteria)->filter(fn ($s) => count($s) >= 2)->map(fn ($s) => (int) round(array_sum($s) / count($s)))->sort();

        return [
            // The last seven, and the best one in front when it is older.
            'ready' => true, 'last' => $reviewed->take(-7)->prepend($best)->unique('id')->map(fn ($p) => ['title' => (string) $p->curriculumActivity?->title, 'score' => (int) $p->score_awarded, 'best' => $p->is($best), 'when' => $p->completed_at?->format('j M'), 'url' => route('curriculum.activity.show', $p->curriculum_activity_id)])->values()->all(),
            'best' => (int) $best->score_awarded, 'best_title' => $best->curriculumActivity?->title, 'usual' => $usual, 'gap' => max(0, (int) $best->score_awarded - $usual), 'count' => $n,
            'weak' => $weak->isNotEmpty() && $weak->first() < 85 ? ['label' => $weak->keys()->first(), 'score' => $weak->first()] : null,
        ];
    }

    /**
     * Is the fellow on pace for the goal month they chose at orientation? Required lessons left on their road
     * against how many they finished in the last four weeks.
     *
     * @return array{state: 'done'|'start'|'on'|'behind', left: int, per_week: float, finish: ?Carbon, need: ?int}
     */
    public function commitmentPace(User $fellow, Track $track, ?string $goalMonth): array
    {
        $pathways = app(PathwayService::class);
        $required = TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->where('is_required', true)
            ->whereNotIn('id', $pathways->catchUpIds($fellow))->pluck('id');
        $routes = $pathways->routes($fellow, $track);
        $sets = $routes->isEmpty() ? collect([$required->flip()]) : $routes->map(fn ($ids) => $ids->only($required->all()));
        $done = FellowCurriculumProgress::where('fellow_id', $fellow->id)->where('status', CurriculumStatus::COMPLETED->value)
            ->whereIn('curriculum_activity_id', $required)->pluck('completed_at', 'curriculum_activity_id');
        // Before a pathway is chosen: the longest road still ahead, so nothing looks shorter than it is.
        $left = (int) $sets->map(fn ($ids) => $ids->keys()->reject(fn ($id) => $done->has($id))->count())->max();
        $perWeek = round($done->filter(fn ($at) => $at && $at->gte(now()->subDays(28)))->count() / 4, 1);
        $goalEnd = $goalMonth ? Carbon::createFromFormat('Y-m-d', $goalMonth . '-01')->endOfMonth() : null;
        $weeksToGoal = $goalEnd ? max(1, (int) ceil(now()->diffInDays($goalEnd, false) / 7)) : null;
        $need = $weeksToGoal ? (int) ceil($left / $weeksToGoal) : null;

        if ($left === 0) {
            return ['state' => 'done', 'left' => 0, 'per_week' => $perWeek, 'finish' => null, 'need' => null];
        }
        if ($perWeek <= 0) {
            return ['state' => 'start', 'left' => $left, 'per_week' => 0.0, 'finish' => null, 'need' => $need];
        }
        $finish = now()->addDays((int) ceil(7 * $left / $perWeek));

        return ['state' => !$goalEnd || $finish->lte($goalEnd) ? 'on' : 'behind', 'left' => $left, 'per_week' => $perWeek, 'finish' => $finish, 'need' => $need];
    }

    /**
     * The goal month the fellow promised at orientation, the pace it needs, and the letter to themselves.
     * What the letter says stays closed until they open it.
     */
    protected function goal(User $fellow, Track $track): array
    {
        $record = TrackOrientation::where('fellow_id', $fellow->id)->where('track_id', $track->id)->first();
        $promise = $record?->commitment ?? [];
        $month = preg_match('/^\d{4}-\d{2}$/', (string) ($promise['goal_month'] ?? '')) ? $promise['goal_month'] : null;
        $why = trim((string) ($promise['why'] ?? ''));

        return $this->commitmentPace($fellow, $track, $month) + [
            'month' => $month, 'hours' => (int) ($promise['weekly_hours'] ?? 0) ?: null,
            'letter' => $record?->completed_at && $why !== '' ? ['can' => app(OrientationService::class)->letterCanOpen($fellow, $track), 'text' => $record->letter_opened_at ? $why : null,
                'on' => isset($promise['signed_at']) ? Carbon::parse($promise['signed_at'])->format('j F Y') : null] : null,
        ];
    }

    /**
     * The five kinds of work behind the score, with what raises each. Until the first level up the score is
     * the share of the road that is finished, so the page says that first.
     */
    protected function capitalParts(User $fellow, Track $track): array
    {
        $b = $this->capital->getScoreBreakdown($fellow, $track);
        $floor = $this->capital->curriculumFloor($fellow, $track);
        $how = [
            'technical' => ['code', 'Technical work', 'Projects and hands-on lessons', route('curriculum.index')],
            'interview' => ['talk', 'Interviews', 'Mock interviews and research lessons', route('interviews.index')],
            'portfolio' => ['folder', 'Portfolio', 'Case studies, posts and presentations', route('presentations.index')],
            'collaboration' => ['users', 'Work with others', 'Reviews and team work you present', route('presentations.index')],
            'learning' => ['book', 'Learning', 'Reflections, workshops and talks', route('presentations.index')],
        ];

        return [
            'total' => $b['total'], 'by_road' => $b['total'] > 0 && $floor >= $b['total'] - .001,
            'parts' => collect($how)->map(fn ($h, $key) => ['icon' => $h[0], 'label' => $h[1], 'how' => $h[2], 'url' => $h[3], 'score' => (float) $b['categories'][$key]['score'], 'weight' => (int) round($b['categories'][$key]['weight'])])->sortByDesc('weight')->values()->all(),
        ];
    }

    /** A new goal month. The first one stays on record: a plan that changes is still a plan. */
    public function moveGoal(User $fellow, Track $track, string $month): void
    {
        $record = TrackOrientation::where('fellow_id', $fellow->id)->where('track_id', $track->id)->whereNotNull('completed_at')->firstOrFail();
        $promise = $record->commitment ?? [];
        $record->update(['commitment' => ['goal_month' => $month, 'first_goal_month' => $promise['first_goal_month'] ?? $promise['goal_month'] ?? $month] + $promise]);
    }

    /**
     * Signs that the track suits them. Each sign is yes, not yet, or still open with what
     * would answer it. Signs, never a verdict: the page always offers a person to talk to.
     */
    protected function fit(User $fellow, Track $track, array $skills, Collection $speeches): array
    {
        $signs = [];
        $asks = collect($this->market->data($track)['skills'] ?? [])->filter(fn ($s) => ($s['kind'] ?? 'skill') !== 'info');
        $top = collect($skills)->where('key', '!=', 'communication')->where('percent', '>', 0)->first();
        $wanted = $top ? $asks->filter(fn ($s) => in_array($top['key'], $s['curriculum']['skills'] ?? [], true))->sortByDesc('frequency')->first() : null;
        $signs[] = $top
            ? ['state' => $wanted && $wanted['frequency'] >= 0.2 ? 'yes' : 'open', 'title' => 'Your strongest skill is one employers want',
                'text' => $wanted ? "{$top['label']} is your strongest skill so far. " . (int) round(100 * $wanted['frequency']) . '% of the job adverts we studied ask for ' . $wanted['label'] . '.' : "{$top['label']} is your strongest skill so far."]
            : ['state' => 'open', 'title' => 'Your strongest skill is one employers want', 'text' => 'We can tell you after your first piece of approved work.'];

        $clear = LessonFeedback::where('fellow_id', $fellow->id)->whereHas('activity', fn ($q) => $q->where('track_id', $track->id))->pluck('is_clear');
        $yes = $clear->filter()->count();
        $signs[] = $clear->count() >= 3
            ? ['state' => $yes * 3 >= $clear->count() * 2 ? 'yes' : 'not_yet', 'title' => 'The lessons make sense to you', 'text' => "You called {$yes} of {$clear->count()} lessons clear."]
            : ['state' => 'open', 'title' => 'The lessons make sense to you', 'text' => 'Answer "Was this lesson clear?" at the end of ' . (3 - $clear->count()) . ' more ' . (3 - $clear->count() === 1 ? 'lesson' : 'lessons') . ' and we can see.'];

        if ($this->language->content($track) !== null) {
            $talked = $speeches->whereNotNull('understanding')->groupBy('curriculum_activity_id')->map(fn ($s) => (int) $s->last()->understanding);
            $ok = $talked->filter(fn ($u) => $u >= LessonTalkService::UNDERSTOOD)->count();
            $signs[] = $talked->count() >= 3
                ? ['state' => $ok * 3 >= $talked->count() * 2 ? 'yes' : 'not_yet', 'title' => 'You can explain the work', 'text' => "You explained {$ok} of {$talked->count()} lessons correctly in your own words."]
                : ['state' => 'open', 'title' => 'You can explain the work', 'text' => 'Talk about ' . (3 - $talked->count()) . ' more ' . (3 - $talked->count() === 1 ? 'lesson' : 'lessons') . ' with your team and we can see.'];
        }

        $days = FellowActivityDay::where('fellow_id', $fellow->id)->whereDate('day', '>=', now()->subDays(13)->toDateString())->count();
        $signs[] = ['state' => $days >= 6 ? 'yes' : ($days ? 'not_yet' : 'open'), 'title' => 'You keep coming back', 'text' => "You were active on {$days} of the last 14 days." . ($days >= 6 ? '' : ' Short and often works better than long and rare.')];

        $count = fn (string $state) => count(array_filter($signs, fn ($s) => $s['state'] === $state));

        return ['signs' => $signs, 'summary' => match (true) {
            $count('not_yet') >= 2 => 'Some of this is hard right now. That is useful to know, and it is worth ten minutes with a person on our team.',
            $count('yes') >= 3 => 'The signs are good: this track suits you.',
            $count('yes') >= 1 => 'A good start. The open signs fill in as you work.',
            default => 'It is too early to tell, and that is fine. These signs fill in as you work.',
        }];
    }

    /** What one approved piece of work added to the skill map. @return array<int, array{label: string, from: int, to: int}> */
    public function changedBy(User $fellow, TrackCurriculumActivity $activity): array
    {
        $keys = (array) $activity->skills;
        if (!$keys || !$activity->track) {
            return [];
        }
        $without = collect($this->skills->forFellow($fellow, $activity->track, null, $activity->id))->keyBy('key');

        return collect($this->skills->forFellow($fellow, $activity->track))->whereIn('key', $keys)
            ->map(fn ($s) => ['label' => $s['label'], 'from' => (int) ($without[$s['key']]['percent'] ?? 0), 'to' => $s['percent']])->filter(fn ($s) => $s['to'] > $s['from'])->values()->all();
    }

    /** One sentence from their manager about what this fellow did last; null when there is nothing true and personal to say. */
    public function line(User $fellow, Track $track): ?string
    {
        if (!TrackExperience::for($track)?->hasStory()) {
            return null;
        }
        $mine = FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereHas('curriculumActivity', fn ($q) => $q->where('track_id', $track->id))->with('curriculumActivity:id,title');
        $title = fn ($p) => '"' . Str::limit((string) $p->curriculumActivity?->title, 70) . '"';

        if ($back = (clone $mine)->where('status', CurriculumStatus::REJECTED->value)->latest('reviewed_at')->first()) {
            return "{$title($back)} came back with advice. Read it, fix that part and send it again. We all get work back.";
        }
        $done = (clone $mine)->where('status', CurriculumStatus::COMPLETED->value)->where('completed_at', '>=', now()->subDays(4))->latest('completed_at')->first();
        if ($done) {
            return "{$title($done)} is approved." . ($done->score_awarded >= 85 ? " {$done->score_awarded} out of 100: that is work I would show a client." : ' Good. Look at the advice before you start the next one.');
        }
        $talk = $this->language->content($track) === null ? null : LanguageSpeech::talks()->where('fellow_id', $fellow->id)->where('track_id', $track->id)->where('created_at', '>=', now()->subDays(4))->latest('id')->first();
        if ($talk && $talk->focus) {
            $part = collect($this->language->content($track)['standard'])->firstWhere('key', $talk->focus);
            $label = mb_strtolower($part['label'] ?? '');
            if ($label !== '') {
                return (int) ($talk->scores[$talk->focus] ?? 0) >= 3 ? "I noticed it when we last talked: \"{$label}\" is getting easier for you. Keep it up." : "When we talk next, work on one thing for me: {$label}.";
            }
        }
        $open = (clone $mine)->where('status', CurriculumStatus::IN_PROGRESS->value)->latest('started_at')->first();
        if ($open) {
            return $open->started_at?->lt(now()->subDays(5)) ? "You have been on {$title($open)} for a while. If something blocks you, say it early. Asking is part of the job." : "How is {$title($open)} going? Tell me the main idea when you have it.";
        }

        return null;
    }
}
