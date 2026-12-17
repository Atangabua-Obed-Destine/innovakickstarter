<?php

namespace App\Services;

use App\Models\FellowActivityDay;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Services\Language\LanguageService;
use App\Support\TrackExperience;
use Illuminate\Support\Facades\Cache;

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
        $open = array_values(array_filter($tasks, fn ($t) => !$t['done']));
        Cache::put(self::cacheKey($fellow->id), ['track' => $track->id, 'day' => now()->toDateString(), 'left' => count($open)], now()->addMinutes(10));

        return [
            'tasks' => $tasks, 'total' => count($tasks), 'done' => count($tasks) - count($open), 'left' => count($open),
            'minutes' => array_sum(array_column($open, 'minutes')), 'next' => $open[0] ?? null,
            'hold' => $hold, 'week' => $this->standing->outlook($fellow),
        ];
    }

    protected function task(string $key, string $icon, string $title, string $note, int $minutes, string $url, string $cta, bool $done): array
    {
        return compact('key', 'icon', 'title', 'note', 'minutes', 'url', 'cta', 'done');
    }

    protected function learn(User $fellow, Track $track, array $kinds, ?string $hold, bool $orientation): ?array
    {
        if ($orientation) {
            return $this->task('learn', '🪪', 'Do your orientation', 'See the whole path and plan your weeks. Chapter 1 opens when you finish.', 20, route('curriculum.orientation'), 'Start', false);
        }

        $done = (bool) array_intersect(array_keys($kinds), FellowActivityService::PROGRESS);
        $step = $this->page->stepFor($fellow, $track);
        // On hold, work can't be started or sent in, so only offer a lesson that is already open.
        if ($hold && in_array($step['kind'], ['start', 'fix'], true)) {
            return null;
        }

        return match ($step['kind']) {
            'fix' => $this->task('learn', '🛠️', 'Fix and send again: ' . $step['title'], 'A reviewer left feedback. Read it, improve your work, then submit again.', 20, $step['url'], 'Open', $done),
            'continue' => $this->task('learn', '📚', 'Continue your lesson: ' . $step['title'], ($step['deadline'] ? $step['deadline'] . '. ' : '') . 'Do a few steps and tick them.', 20, $step['url'], $done ? 'Keep going' : 'Continue', $done),
            'start' => $this->task('learn', '📚', ($done ? 'Next lesson: ' : 'Start your next lesson: ') . $step['title'], $done ? 'You already moved forward today. Open the next one if you have time.' : 'Open it, press Start, and do the first steps.', 20, $step['url'], 'Open', $done),
            'pathway' => $this->task('learn', '🧭', 'Choose your pathway', 'Your next chapter opens as soon as you choose.', 10, $step['url'], 'Choose', false),
            'unopened' => $this->task('learn', '📚', 'Open your curriculum', 'Your first lesson is waiting there.', 20, $step['url'], 'Open', $done),
            default => null, // everything is with the reviewers, or the track is finished
        };
    }

    protected function review(User $fellow, Track $track): ?array
    {
        $left = $this->flash->todaysCards($fellow, $track)->count();
        if ($left === 0 && $this->flash->answeredToday($fellow, $track)->isEmpty()) {
            return null;
        }

        return $this->task('review', '🧠', 'Daily review', $left ? "{$left} quick " . ($left === 1 ? 'question' : 'questions') . ' from chapters you already know.' : 'Done. New questions tomorrow.',
            2, route('flash-review.index'), 'Start', $left === 0);
    }

    protected function challenge(User $fellow, Track $track, array $kinds): ?array
    {
        $pick = $this->practice->suggested($fellow, $track, $this->flash->currentChapter($fellow, $track));
        if ($pick && !empty($kinds['practice'])) {
            return $this->task('practice', '💻', 'One practice challenge', 'Done for today.', 10, route('practice.index'), 'Try another', true);
        }

        return $pick ? $this->task('practice', '💻', 'One practice challenge: ' . $pick->title, 'Try it in your browser. A wrong answer still counts as practice.',
            10, route('practice.show', $pick), 'Try it', false) : null;
    }

    protected function peerReview(User $fellow, Track $track): ?array
    {
        $waiting = $this->curriculum->getPeerReviewsForFellow($fellow, $track)->first();

        return $waiting ? $this->task('peer', '🤝', 'Review a classmate\'s work', 'Someone is waiting for your feedback before they can move on.', 15,
            route('curriculum.peer-review.form', $waiting), 'Review', false) : null;
    }

    /** A lesson they finished lately and have not told their team about yet. */
    protected function talk(User $fellow, Track $track, array $kinds): ?array
    {
        $talks = app(Language\LessonTalkService::class);
        if (!empty($kinds['speak'])) {
            return $this->task('talk', '🎙️', 'Talk with your team', 'Done for today. Your next talk is in your next lesson.', 3, route('growth.index'), 'See my growth', true);
        }
        $lesson = $talks->waiting($fellow, $track);

        return $lesson ? $this->task('talk', '🎙️', "Tell {$talks->talk($lesson)['from']['name']} about: {$lesson->title}", 'Answer one question out loud. If you can explain it, you know it.', 3,
            route('curriculum.activity.show', $lesson) . '#talk', 'Talk', false) : null;
    }

    protected function baseCamp(array $gaps, array $kinds): array
    {
        if ($gaps === ['skills check']) {
            return $this->task('base_camp', '⛺', 'Take your skills check', 'It finds the basics you may need help with, so no chapter feels too hard.', 15, route('base-camp.check'), 'Start', false);
        }

        return $this->task('base_camp', '⛺', 'A short Base Camp lesson', 'To strengthen: ' . implode(', ', $gaps) . '.', 10, route('base-camp.index'), 'Open',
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

        return $this->task('words', '🗣️', 'Professional words', $left ? "{$left} " . ($left === 1 ? 'word' : 'words') . ' that employers use.' : 'Done. New words tomorrow.', 3, route('language.practice'), 'Practise', $left === 0);
    }
}
