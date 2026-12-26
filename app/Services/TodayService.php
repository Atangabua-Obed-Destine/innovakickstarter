<?php

namespace App\Services;

use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowDayPlan;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Services\Language\LanguageService;
use App\Support\LessonShape;
use App\Support\TrackExperience;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The fellow's short list for today: the next lesson, the daily review, one practice
 * challenge and at most one more thing. Tasks tick themselves from what the fellow
 * really did (FellowActivityService); nobody ticks anything by hand.
 */
class TodayService
{
    /** @var array<string, array|null> One plan per fellow and track per request. */
    protected array $plans = [];

    public function __construct(
        protected CurriculumService $curriculum,
        protected CurriculumPageService $page,
        protected FlashReviewService $flash,
        protected PracticeService $practice,
        protected FoundationService $foundations,
        protected LanguageService $language,
        protected StandingService $standing,
        protected SanctionService $sanctions,
    ) {}

    /**
     * @return array{tasks: array<int, array>, total: int, done: int, left: int, minutes: int, next: ?array, hold: ?string, week: ?array}|null
     *         null when the track has no curriculum (nothing to plan)
     */
    public function plan(User $fellow, ?Track $track): ?array
    {
        if (!$track) {
            return null;
        }

        return $this->plans[$fellow->id . ':' . $track->id] ??= $this->build($fellow, $track);
    }

    /** The next open task of today, without the one the fellow is just doing: where a finished practice page leads to. */
    public function after(User $fellow, ?Track $track, ?string $not = null): ?array
    {
        return collect($this->plan($fellow, $track)['tasks'] ?? [])->first(fn ($t) => !$t['done'] && $t['key'] !== $not);
    }

    /** How many of today's tasks are left, for the menu badge (kept for 10 minutes, dropped when the fellow does something). */
    public function left(User $fellow, ?Track $track): int
    {
        if (!$track) {
            return 0;
        }
        $kept = Cache::get(self::cacheKey($fellow->id));
        if (is_array($kept) && $kept['track'] === $track->id && $kept['day'] === now()->toDateString()) {
            return $kept['left'];
        }

        return $this->plan($fellow, $track)['left'] ?? 0;
    }

    public static function cacheKey(int|string $fellowId): string
    {
        return "today-left:{$fellowId}";
    }

    protected function build(User $fellow, Track $track): ?array
    {
        if (TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->doesntExist()) {
            return null;
        }

        $kinds = FellowActivityDay::where('fellow_id', $fellow->id)->whereDate('day', now()->toDateString())->first()?->kinds ?? [];
        $hold = $this->standing->onHold($fellow) ? 'penalty' : ($this->sanctions->activeHold($fellow) ? 'team' : null);
        $orientation = app(OrientationService::class)->isRequired($fellow, $track);
        $gaps = $this->foundations->gaps($fellow);

        // New fellows: one or two things only, until orientation is done.
        $tasks = $orientation
            ? [$this->learn($fellow, $track, $kinds, $hold, true), $gaps === ['skills check'] ? $this->baseCamp($gaps, $kinds) : null]
            : [
                $this->learn($fellow, $track, $kinds, $hold, false),
                $this->review($fellow, $track),
                $this->challenge($fellow, $track, $kinds),
                $this->peerReview($fellow, $track) ?? $this->talk($fellow, $track, $kinds) ?? ($gaps ? $this->baseCamp($gaps, $kinds) : $this->words($fellow, $track, $kinds)),
            ];
        $tasks = array_values(array_filter($tasks));
        $this->remember($fellow, $tasks);
        $open = array_values(array_filter($tasks, fn ($t) => !$t['done']));
        Cache::put(self::cacheKey($fellow->id), ['track' => $track->id, 'day' => now()->toDateString(), 'left' => count($open)], now()->addMinutes(10));

        return [
            'tasks' => $tasks, 'total' => count($tasks), 'done' => count($tasks) - count($open), 'left' => count($open),
            'minutes' => array_sum(array_column($open, 'minutes')), 'next' => $open[0] ?? null,
            'hold' => $hold, 'week' => $this->standing->outlook($fellow),
        ];
    }

    /**
     * Keep today's list as it was first given (its tasks and titles); later views only tick tasks done.
     * That is what "Yesterday" compares against the next day.
     */
    protected function remember(User $fellow, array $tasks): void
    {
        $day = now()->toDateString();
        $row = FellowDayPlan::where('fellow_id', $fellow->id)->whereDate('day', $day)->first();
        if (!$row) {
            if ($tasks) {
                FellowDayPlan::insertOrIgnore([['fellow_id' => $fellow->id, 'day' => $day, 'created_at' => now(), 'updated_at' => now(),
                    'tasks' => json_encode(array_map(fn ($t) => ['key' => $t['key'], 'title' => $t['title'], 'done' => $t['done']], $tasks))]]);
            }

            return;
        }
        $done = collect($tasks)->where('done', true)->pluck('key')->all();
        $kept = array_map(fn ($t) => ['done' => $t['done'] || in_array($t['key'], $done, true)] + $t, $row->tasks ?? []);
        if ($kept !== $row->tasks) {
            $row->update(['tasks' => $kept]);
        }
    }

    /** Which kinds of activity (FellowActivityService) tick each task. */
    protected const TICKS = [
        'learn' => FellowActivityService::PROGRESS, 'review' => ['review'], 'practice' => ['practice'], 'talk' => ['speak'],
        'words' => ['words'], 'base_camp' => ['base_camp', 'typing'],
    ];

    /**
     * What happened yesterday and what it means: the tasks that were missed, the practice streak
     * (ended, or at risk today) and what the weekly bar counts. Null when there is nothing to say.
     *
     * @return array{done: int, total: int, missed: string[], away: bool, streak_lost: int, streak_at_risk: int, bar: ?string}|null
     */
    public function yesterday(User $fellow, ?Track $track): ?array
    {
        if (!$track) {
            return null;
        }
        $day = now()->subDay();
        $plan = FellowDayPlan::where('fellow_id', $fellow->id)->whereDate('day', $day->toDateString())->first();
        $kinds = FellowActivityDay::where('fellow_id', $fellow->id)->whereDate('day', $day->toDateString())->first()?->kinds ?? [];
        // Away all day: only worth saying if they were already using the list before.
        $away = !$plan && !$kinds && FellowDayPlan::where('fellow_id', $fellow->id)->whereDate('day', '<', $day->toDateString())->exists();

        $tasks = collect($plan?->tasks ?? [])->map(fn ($t) => ['done' => $t['done'] || (bool) array_intersect(array_keys($kinds), self::TICKS[$t['key']] ?? [])] + $t);
        $missed = $tasks->where('done', false)->pluck('title')->map(fn ($t) => self::short($t))->values()->all();

        $practice = $this->practice->stats($fellow, $track);
        $days = $this->practice->streakDays($fellow, $track);
        $atRisk = $practice['practiced_today'] ? 0 : $practice['streak'];
        $lost = !$practice['practiced_today'] && $practice['streak'] === 0 ? PracticeService::runEndingOn($days, now()->subDays(2)) : 0;

        if (!$missed && !$away && !$lost && !$atRisk) {
            return null;
        }

        return ['done' => $tasks->where('done', true)->count(), 'total' => $tasks->count(), 'missed' => $missed, 'away' => $away,
            'streak_lost' => $lost, 'streak_at_risk' => $atRisk, 'bar' => ($missed || $away) ? $this->barLine($fellow) : null];
    }

    /** "Start your next lesson: X" → "Lesson: X", for the missed list. */
    protected static function short(string $title): string
    {
        return trim(preg_replace('/^(Start your next lesson|Continue your lesson|Next lesson|Fix and send again):\s*/', 'Lesson: ', $title));
    }

    /** What the weekly bar does with days like yesterday: this week's need, or when counting starts. */
    protected function barLine(User $fellow): ?string
    {
        $s = $this->standing->settings();
        if (!$s['enabled']) {
            return null;
        }
        $rules = "{$s['active_days']} active days, {$s['practice_days']} practice days and {$s['progress_actions']} curriculum " . ($s['progress_actions'] === 1 ? 'step' : 'steps') . ' a week';
        if ($s['start']->isFuture()) {
            return 'From ' . $s['start']->format('l j F') . ", the weekly bar counts days like this: {$rules}. Missing it brings a warning, then a " . number_format($s['fee']) . ' FCFA fee.';
        }
        $week = $this->standing->outlook($fellow);
        if (!$week || $week['state'] === 'met') {
            return null;
        }

        return $week['state'] === 'missed'
            ? "This week's bar can't be met any more. That means {$week['stake']}."
            : "This week you still need {$week['text']}. Missing it means {$week['stake']}.";
    }

    protected function task(string $key, string $icon, string $title, string $note, int $minutes, string $url, string $cta, bool $done): array
    {
        return compact('key', 'icon', 'title', 'note', 'minutes', 'url', 'cta', 'done');
    }

    protected function learn(User $fellow, Track $track, array $kinds, ?string $hold, bool $orientation): ?array
    {
        if ($orientation) {
            return $this->task('learn', 'flag', 'Do your orientation', 'See the whole path and plan your weeks. Chapter 1 opens when you finish.', 20, route('curriculum.orientation'), 'Start', false);
        }

        $done = (bool) array_intersect(array_keys($kinds), FellowActivityService::PROGRESS);
        $step = $this->page->stepFor($fellow, $track);
        // On hold, work can't be started or sent in, so only offer a lesson that is already open.
        if ($hold && in_array($step['kind'], ['start', 'fix'], true)) {
            return null;
        }

        return match ($step['kind']) {
            // They moved forward today, but this work still waits: a tick on "Fix and send again" would say that it was sent.
            'fix' => $done ? $this->task('learn', 'pencil', 'Work on your lessons', '"' . $step['title'] . '" came back with advice. Look at it next, if you have time.', 20, $step['url'], 'Open', true)
                : $this->task('learn', 'pencil', 'Fix and send again: ' . $step['title'], 'A reviewer left feedback. Read it, improve your work, then submit again.', 20, $step['url'], 'Open', false),
            'continue' => $this->task('learn', 'book', 'Continue your lesson: ' . $step['title'], ($step['note'] ? $step['note'] . ' ' : '') . ($step['deadline'] ? $step['deadline'] . '. ' : '') . $this->whereAt($fellow, $step['activity']), 20, $step['url'], $done ? 'Keep going' : 'Continue', $done),
            'start' => $this->task('learn', 'book', ($done ? 'Next lesson: ' : 'Start your next lesson: ') . $step['title'], $done ? 'You already moved forward today. Open the next one if you have time.' : ($step['note'] ? $step['note'] . ' ' : '') . 'You work ' . LessonShape::where($step['activity']) . '. Press Start and do the first steps.', 20, $step['url'], 'Open', $done),
            'pathway' => $this->task('learn', 'route', 'Choose your pathway', 'Your next chapter opens as soon as you choose.', 10, $step['url'], 'Choose', false),
            'unopened' => $this->task('learn', 'book', 'Open your first lesson', 'Chapter 1 is ready for you.', 20, route('today.next'), 'Open', $done),
            default => null, // everything is with the reviewers, or the track is finished
        };
    }

    /** "Step 4 of 9, in a notebook in Google Colab." */
    protected function whereAt(User $fellow, TrackCurriculumActivity $activity): string
    {
        $row = FellowCurriculumProgress::where('fellow_id', $fellow->id)->where('curriculum_activity_id', $activity->id)->first();
        $at = $row ? CoachService::place($row->setRelation('curriculumActivity', $activity)) : null;
        $where = LessonShape::where($activity);

        return match (true) {
            !$at => Str::ucfirst($where) . '.',
            $at['next'] === null => 'All steps are ticked. Check your work once and send it.',
            default => Str::ucfirst($at['at']) . ", {$where}.",
        };
    }

    protected function review(User $fellow, Track $track): ?array
    {
        $left = $this->flash->todaysCards($fellow, $track)->count();
        if ($left === 0 && $this->flash->answeredToday($fellow, $track)->isEmpty()) {
            return null;
        }

        return $this->task('review', 'cards', 'Daily review', $left ? "{$left} quick " . ($left === 1 ? 'question' : 'questions') . ' from chapters you already know.' : 'Done. New questions tomorrow.',
            2, route('flash-review.index'), 'Start', $left === 0);
    }

    protected function challenge(User $fellow, Track $track, array $kinds): ?array
    {
        $pick = $this->practice->suggested($fellow, $track, $this->flash->currentChapter($fellow, $track));
        if ($pick && !empty($kinds['practice'])) {
            return $this->task('practice', 'flask', 'One practice challenge', 'Done for today.', 10, route('practice.index'), 'Try another', true);
        }

        return $pick ? $this->task('practice', 'flask', 'One practice challenge: ' . $pick->title, 'Try it in your browser. A wrong answer still counts as practice.',
            10, route('practice.show', $pick), 'Try it', false) : null;
    }

    protected function peerReview(User $fellow, Track $track): ?array
    {
        $waiting = $this->curriculum->getPeerReviewsForFellow($fellow, $track)->first();

        return $waiting ? $this->task('peer', 'users', 'Review a classmate\'s work', 'Someone is waiting for your feedback before they can move on.', 15,
            route('curriculum.peer-review.form', $waiting), 'Review', false) : null;
    }

    /** A lesson they finished lately and have not told their team about yet. */
    protected function talk(User $fellow, Track $track, array $kinds): ?array
    {
        $talks = app(Language\LessonTalkService::class);
        if (!empty($kinds['speak'])) {
            return $this->task('talk', 'mic', 'Talk with your team', 'Done for today. Your next talk is in your next lesson.', 3, route('growth.index'), 'See my growth', true);
        }
        $lesson = $talks->waiting($fellow, $track);

        return $lesson ? $this->task('talk', 'mic', "Tell {$talks->talk($lesson)['from']['name']} about: {$lesson->title}", 'Answer one question out loud. If you can explain it, you know it.', 3,
            route('curriculum.activity.show', $lesson) . '#talk', 'Talk', false) : null;
    }

    protected function baseCamp(array $gaps, array $kinds): array
    {
        if ($gaps === ['skills check']) {
            return $this->task('base_camp', 'tent', 'Take your skills check', 'It finds the basics you may need help with, so no chapter feels too hard.', 15, route('base-camp.check'), 'Start', false);
        }

        return $this->task('base_camp', 'tent', 'A short Base Camp lesson', 'To strengthen: ' . implode(', ', $gaps) . '.', 10, route('base-camp.index'), 'Open',
            !empty($kinds['base_camp']) || !empty($kinds['typing']));
    }

    protected function words(User $fellow, Track $track, array $kinds): ?array
    {
        if (!$this->language->enabled($track)) {
            return null;
        }
        $left = $this->language->dailyWords($fellow, $track)->count();
        if ($left === 0 && empty($kinds['words'])) {
            return null;
        }

        return $this->task('words', 'words', 'Professional words', $left ? "{$left} " . ($left === 1 ? 'word' : 'words') . ' that employers use.' : 'Done. New words tomorrow.', 3, route('language.practice'), 'Practise', $left === 0);
    }
}
