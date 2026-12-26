<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FlashReview;
use App\Models\PracticeAttempt;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Services\Language\LessonTalkService;
use App\Support\LessonShape;
use App\Support\LessonSteps;
use App\Support\TrackExperience;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What Kick knows about a fellow. It reads what the fellow really did and turns it into a few
 * plain sentences: what matters most now, why, and the exact place to continue.
 *
 * Two rules. Every sentence comes from the database, never from a guess: when there is too little
 * to go on, it says nothing. And it is for the fellow only: it changes no grade and tells nobody.
 *
 * The same reading goes to the AI mentor (brief()), so its answers are about this fellow.
 */
class CoachService
{
    /** The goals from the application form, as they are said back to the fellow. */
    protected const GOALS = [
        'first_job' => 'get your first job', 'first_internship' => 'do your first internship', 'career_switch' => 'move into tech', 'freelance' => 'find paying clients',
        'startup' => 'build your own product', 'promotion' => 'grow in your job', 'portfolio' => 'have projects to show',
    ];

    /** @var array<string, array> one reading per fellow and track per request */
    protected array $read = [];

    /** @var array<string, Collection> */
    protected array $habit = [];

    public function __construct(
        protected CurriculumPageService $page,
        protected GrowthService $growth,
        protected UnderstandingService $understanding,
        protected PracticeService $practice,
        protected OrientationService $orientation,
    ) {}

    /**
     * The most useful things to know now, the most important first.
     *
     * @return array<int, array{key: string, mood: string, title: string, why: string, url: ?string, cta: ?string, weight: int}> mood: act | care | good
     */
    public function insights(User $fellow, Track $track): array
    {
        return $this->read["{$fellow->id}:{$track->id}"] ??= $this->build($fellow, $track);
    }

    protected function build(User $fellow, Track $track): array
    {
        if ($this->orientation->isRequired($fellow, $track)) {
            return []; // the first day has its own welcome: nothing to read yet
        }
        $progress = FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereHas('curriculumActivity', fn ($q) => $q->where('track_id', $track->id)->where('is_active', true))
            ->with('curriculumActivity')->get();

        return collect([
            $this->sentBack($progress),
            $this->paused($progress),
            $this->answers($progress),
            $this->cleanUp($progress),
            $this->pathway($fellow, $track, $progress),
            $this->deadline($progress),
            $this->caughtTwice($fellow, $track),
            $this->shaky($fellow, $track, $progress),
            $this->hardChallenge($fellow, $track),
            $this->goal($fellow, $track),
            $this->record($fellow, $track),
            $this->bestWeek($progress),
            $this->rhythm($fellow),
            $this->waiting($progress),
            $this->reason($fellow, $track),
        ])->filter()->sortByDesc('weight')->values()->all();
    }

    /** Work that came back, with the part of the marking where most points were lost. */
    protected function sentBack(Collection $progress): ?array
    {
        $p = $progress->where('status', CurriculumStatus::REJECTED)->sortByDesc('reviewed_at')->first();
        if (!$p) {
            return null;
        }
        $weak = $this->weakestPart($p);

        return $this->say('sent_back', 'act', 100, $weak ? "Fix one part first: {$weak['label']}" : 'Your work came back with advice',
            "\"{$this->title($p)}\" " . ($weak ? "lost most of its points there ({$weak['score']} out of 100). The rest is closer than it looks." : 'needs a change before it is approved. The advice says which one.'),
            route('curriculum.activity.show', $p->curriculumActivity) . '#status', 'Read the advice');
    }

    /** A lesson they stopped in the middle of: the exact step to continue from. */
    protected function paused(Collection $progress): ?array
    {
        $p = $progress->where('status', CurriculumStatus::IN_PROGRESS)->filter(fn ($p) => $p->checked_steps)->sortByDesc('updated_at')->first();
        if (!$p) {
            return null;
        }
        $at = self::place($p);
        if (!$at || !$at['next']) {
            return $at ? $this->say('paused', 'act', 70, 'Only sending it is left', "You ticked all {$at['total']} steps of \"{$this->title($p)}\". Check your work once and send it.", route('curriculum.activity.show', $p->curriculumActivity) . '#submit', 'Go and send it') : null;
        }
        $days = (int) $p->updated_at->copy()->startOfDay()->diffInDays(now()->startOfDay());
        $since = $days === 0 ? 'earlier today' : ($days === 1 ? 'yesterday' : "{$days} days ago");

        return $this->say('paused', 'act', $days >= 2 ? 85 : 60, "Continue at {$at['at']}", "You stopped there {$since} in \"{$this->title($p)}\". Next: " . Str::limit(trim((string) preg_replace('/\s*\bCheck:.*$/s', '', $at['next'])), 100, '…', true),
            route('curriculum.activity.show', $p->curriculumActivity) . '#step-' . $at['key'], 'Take me there');
    }

    /** Lab questions still open in a lesson (Cyber, Cloud): the answers are checked at once, so the count is exact. */
    protected function answers(Collection $progress): ?array
    {
        foreach ($progress->where('status', CurriculumStatus::IN_PROGRESS)->sortByDesc('updated_at') as $p) {
            $all = (array) ($p->curriculumActivity?->lab_checks['checks'] ?? []);
            $mine = (array) ($p->evidence['lab']['checks'] ?? []);
            $found = collect($mine)->where('found', true)->count();
            if (!$all || !$mine || $found >= count($all)) {
                continue;
            }
            $hard = collect($all)->first(fn ($c) => empty($mine[$c['key']]['found']) && (int) ($mine[$c['key']]['attempts'] ?? 0) >= 4);

            return $this->say('answers', 'act', $hard ? 75 : 62, "{$found} of " . count($all) . ' lab answers found', $hard
                ? "\"" . Str::limit(strip_tags($hard['label'] ?: $hard['prompt']), 90) . "\" took you {$mine[$hard['key']]['attempts']} tries. Ask for a hint before the next one."
                : "What you found in \"{$this->title($p)}\" is saved. Go on with the next question.", route('curriculum.activity.show', $p->curriculumActivity) . '#lab-questions', 'Back to the lab');
        }

        return null;
    }

    /** Cloud lessons done in the fellow's own AWS account: something left running costs real money. */
    protected function cleanUp(Collection $progress): ?array
    {
        $recent = $progress->filter(fn ($p) => $p->checked_steps && $p->updated_at->gt(now()->subDays(21)) && $p->updated_at->lt(now()->subHours(6))
            && $p->curriculumActivity && LessonShape::onAws($p->curriculumActivity))->sortByDesc('updated_at')->take(3);
        foreach ($recent as $p) {
            $parts = LessonShape::parts($p->curriculumActivity);
            $open = array_values(array_diff($parts['clean'], (array) $p->checked_steps));
            if ($open && count(array_intersect($parts['work'], (array) $p->checked_steps)) >= 3) {
                return $this->say('clean_up', 'care', 88, 'Is your lab cleaned up?', "The clean-up steps of \"{$this->title($p)}\" are not ticked. If you worked in your own AWS account, a forgotten server can cost you money.",
                    route('curriculum.activity.show', $p->curriculumActivity) . '#step-' . str_replace(':', '-', $open[0]), 'Clean up now');
            }
        }

        return null;
    }

    /** The choice of a pathway is close: time to look at the options before it is needed. */
    protected function pathway(User $fellow, Track $track, Collection $progress): ?array
    {
        $paths = app(PathwayService::class);
        if (!$paths->hasPathways($track) || $paths->major($fellow, $track)) {
            return null;
        }
        $first = TrackMilestone::where('track_id', $track->id)->where('is_active', true)->whereNotNull('pathways')->orderBy('sequence_order')->get(['id', 'sequence_order', 'pathways'])->first(fn ($m) => !empty($m->pathways));
        if (!$first) {
            return null;
        }
        $core = TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->where('is_required', true)
            ->whereIn('milestone_id', TrackMilestone::where('track_id', $track->id)->where('is_active', true)->where('sequence_order', '<', $first->sequence_order)->pluck('id'))
            ->whereNotIn('id', $paths->catchUpIds($fellow))->pluck('id');
        $left = $core->diff($progress->where('status', CurriculumStatus::COMPLETED)->pluck('curriculum_activity_id'))->count();
        if ($core->isEmpty() || $left === 0 || $left > 6) {
            return null; // at 0 the choice itself is the next step
        }
        $names = collect($paths->definitions($track))->pluck('title')->filter();

        return $this->say('pathway', 'good', 40, $left === 1 ? 'One more lesson, then you choose your pathway' : "{$left} more lessons, then you choose your pathway", $names->join(', ', ' or ') . '. A short quiz shows which one fits you.', route('curriculum.pathway'), 'Look at them');
    }

    /** A deadline that is closer than the time this fellow usually needs. */
    protected function deadline(Collection $progress): ?array
    {
        $p = $progress->where('status', CurriculumStatus::IN_PROGRESS)->filter(fn ($p) => $p->deadline_at?->isFuture())->sortBy('deadline_at')->first();
        if (!$p) {
            return null;
        }
        $took = $progress->filter(fn ($x) => $x->started_at && $x->submitted_at && $x->submitted_at->gt($x->started_at))->sortByDesc('submitted_at')->take(8)
            ->map(fn ($x) => $x->started_at->diffInHours($x->submitted_at) / 24)->sort()->values();
        $left = now()->diffInHours($p->deadline_at) / 24;
        if ($took->count() < 3) {
            return $left <= 1 ? $this->say('deadline', 'care', 90, 'Due ' . ($p->deadline_at->isToday() ? 'today' : 'tomorrow') . ': ' . Str::limit($this->title($p), 60), 'Late work loses some points, so send what you have in time. You can improve it after the review.', route('curriculum.activity.show', $p->curriculumActivity), 'Open it') : null;
        }
        $usual = $took[intdiv($took->count(), 2)];
        if ($left > max(1, $usual)) {
            return null;
        }
        $days = max(1, (int) round($usual));

        return $this->say('deadline', 'care', 90, 'Start with "' . Str::limit($this->title($p), 60) . '"', "A lesson usually takes you about {$days} " . Str::plural('day', $days) . ', and this one is due ' . ($p->deadline_at->isToday() ? 'today' : ($p->deadline_at->isTomorrow() ? 'tomorrow' : 'on ' . $p->deadline_at->format('l'))) . '.',
            route('curriculum.activity.show', $p->curriculumActivity), 'Open it');
    }

    /** A review question that keeps catching them: back to where the idea was taught. */
    protected function caughtTwice(User $fellow, Track $track): ?array
    {
        $r = FlashReview::where('fellow_id', $fellow->id)->where('times_wrong', '>=', 2)->where('box', '<=', 2)->whereHas('card', fn ($q) => $q->where('track_id', $track->id)->where('is_active', true))
            ->with('card')->orderByDesc('times_wrong')->orderByDesc('last_reviewed_on')->first();
        if (!$r) {
            return null;
        }
        $lesson = $r->card->curriculum_activity_id ? TrackCurriculumActivity::find($r->card->curriculum_activity_id) : null;
        $ask = 'Explain this to me with one small example: ' . $r->card->question;

        return $this->say('caught', 'care', 65, 'One question has caught you ' . ($r->times_wrong === 2 ? 'twice' : "{$r->times_wrong} times"), '"' . Str::limit($r->card->question, 120) . '" Five minutes on it now saves you later.',
            $lesson ? route('curriculum.activity.show', $lesson) . '#steps' : route('ai-mentor.index', ['ask' => $ask]), $lesson ? 'See it again' : 'Explain it to me');
    }

    /** A finished or current lesson whose answers show it is not clear yet. */
    protected function shaky(User $fellow, Track $track, Collection $progress): ?array
    {
        $id = array_search('shaky', $this->understanding->marks($fellow, $track), true);
        $a = $id ? $progress->firstWhere('curriculum_activity_id', $id) : null;
        if (!$a || $a->status === CurriculumStatus::REJECTED) {
            return null; // work that came back is said already
        }

        return $this->say('shaky', 'care', 55, 'Worth another look: ' . Str::limit($this->title($a), 60), 'Your answers there show one idea is not clear yet, and later lessons build on it.', route('curriculum.activity.show', $a->curriculumActivity), 'Look again');
    }

    /** A challenge tried again and again without the right answer: a hint is better than a fifth try. */
    protected function hardChallenge(User $fellow, Track $track): ?array
    {
        $tries = PracticeAttempt::where('fellow_id', $fellow->id)->where('created_at', '>=', now()->subDays(7))->whereHas('challenge', fn ($q) => $q->where('track_id', $track->id)->where('is_active', true))->with('challenge')->get()->groupBy('challenge_id');
        $hard = $tries->filter(fn ($t) => $t->count() >= 3 && !$t->contains('correct', true))->sortByDesc(fn ($t) => $t->count())->first();
        if (!$hard || PracticeAttempt::where('fellow_id', $fellow->id)->where('challenge_id', $hard->first()->challenge_id)->where('correct', true)->exists()) {
            return null;
        }

        return $this->say('hard', 'care', 45, 'Ask for a hint on "' . Str::limit($hard->first()->challenge->title, 50) . '"', "You tried it {$hard->count()} times. That is real effort. One hint will take you further than another try alone.", route('practice.show', $hard->first()->challenge), 'Open it');
    }

    /** Will they reach the goal month they chose at orientation? */
    protected function goal(User $fellow, Track $track): ?array
    {
        $c = TrackOrientation::where('fellow_id', $fellow->id)->where('track_id', $track->id)->value('commitment');
        $month = is_array($c) ? ($c['goal_month'] ?? null) : null;
        if (!$month) {
            return null;
        }
        $pace = $this->growth->commitmentPace($fellow, $track, $month);
        $goal = Carbon::createFromFormat('Y-m', $month)->format('F');
        $per = rtrim(rtrim(number_format($pace['per_week'], 1), '0'), '.');
        if ($pace['state'] === 'behind' && $pace['need'] && $pace['need'] <= 12) {
            return $this->say('goal', 'care', 50, "{$pace['need']} lessons a week keep your goal of {$goal}", "You finish about {$per} a week now, which takes you to {$pace['finish']->format('F Y')}. A small change is enough if you start this week.", route('growth.index'), 'See my road');
        }
        if ($pace['state'] === 'on' && $pace['finish']) {
            return $this->say('goal', 'good', 20, "You are on time for {$goal}", "At {$per} lessons a week, you finish around {$pace['finish']->format('F Y')}.", route('growth.index'), 'See my road');
        }

        return null;
    }

    /** Close to their own longest run of practice days. */
    protected function record(User $fellow, Track $track): ?array
    {
        $days = $this->practice->streakDays($fellow, $track);
        $now = $this->practice->stats($fellow, $track)['streak'];
        $best = self::longest($days);
        if ($now >= 3 && $best > $now && $best - $now <= 2) {
            return $this->say('record', 'good', 35, 'Your record is ' . $best . ' days. You are at ' . $now, ($best - $now + 1) . ' more ' . Str::plural('day', $best - $now + 1) . ' of practice and you have a new one.', route('practice.index'), 'Practise');
        }

        return $now >= 5 && $now === $best ? $this->say('record', 'good', 25, "{$now} days in a row: your best ever", 'One right practice answer today keeps it going.', route('practice.index'), 'Practise') : null;
    }

    /** More finished in the last seven days than in any week before. */
    protected function bestWeek(Collection $progress): ?array
    {
        $done = $progress->where('status', CurriculumStatus::COMPLETED)->filter(fn ($p) => $p->completed_at);
        $ago = $done->countBy(fn ($p) => intdiv((int) $p->completed_at->diffInDays(now()), 7));
        $now = (int) ($ago[0] ?? 0);

        return $now >= 3 && $ago->except(0)->isNotEmpty() && $now > $ago->except(0)->max()
            ? $this->say('best_week', 'good', 30, "{$now} lessons approved in 7 days", 'That is more than in any week before.', route('growth.index'), 'See my growth') : null;
    }

    /** The weekday they work least on, said on that day: a small thing is enough. Needs four weeks of history. */
    protected function rhythm(User $fellow): ?array
    {
        $first = FellowActivityDay::where('fellow_id', $fellow->id)->min('day');
        if (!$first || now()->diffInDays($first, true) < 28) {
            return null;
        }
        $weeks = min(8, intdiv((int) now()->diffInDays($first, true), 7));
        $by = FellowActivityDay::where('fellow_id', $fellow->id)->whereDate('day', '>=', now()->subWeeks($weeks)->toDateString())->whereDate('day', '<', now()->toDateString())->get('day')->countBy(fn ($d) => $d->day->dayOfWeekIso);
        $today = (int) ($by[now()->dayOfWeekIso] ?? 0);
        if ($by->sum() < 8 || $today * 4 > $weeks || $by->max() < 3) {
            return null;
        }

        return $this->say('rhythm', 'good', 15, now()->format('l') . ' is usually your quiet day', 'You were active on ' . ($today ? "{$today} of the last {$weeks}" : "none of the last {$weeks}") . '. The daily review takes two minutes and is enough to keep going.', route('flash-review.index'), 'Two minutes');
    }

    /** Work with the reviewers, and how long that usually takes here. */
    protected function waiting(Collection $progress): ?array
    {
        $n = $progress->filter(fn ($p) => in_array($p->status, [CurriculumStatus::SUBMITTED, CurriculumStatus::UNDER_REVIEW], true))->count();
        if (!$n) {
            return null;
        }
        $usual = $this->reviewTime();

        return $this->say('waiting', 'good', 10, $n === 1 ? 'One piece of work is with the reviewers' : "{$n} pieces of work are with the reviewers",
            $usual ? "Half of the reviews are done within {$usual}. You can go on meanwhile." : 'You get a message when it is reviewed. You can go on meanwhile.', null, null);
    }

    /** How long a review usually takes here ("a day", "3 days"), from the last forty; null when too few to say. */
    public function reviewTime(): ?string
    {
        $took = FellowCurriculumProgress::whereNotNull('reviewed_at')->whereNotNull('submitted_at')->whereColumn('reviewed_at', '>', 'submitted_at')->latest('reviewed_at')->limit(40)->get(['submitted_at', 'reviewed_at'])
            ->map(fn ($p) => $p->submitted_at->diffInHours($p->reviewed_at))->sort()->values();
        $usual = $took->count() >= 10 ? $took[intdiv($took->count(), 2)] : null;

        return $usual === null ? null : ($usual <= 24 ? 'a day' : ((int) ceil($usual / 24)) . ' days');
    }

    /**
     * The parts of the marking where this fellow usually loses points: below 70 on average over the last reviews.
     *
     * @return Collection<string, int> name of the part in small letters => average
     */
    public function habits(User $fellow, Track $track): Collection
    {
        return $this->habit["{$fellow->id}:{$track->id}"] ??= FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereNotNull('rubric_scores')->whereNotNull('reviewed_at')
            ->whereHas('curriculumActivity', fn ($q) => $q->where('track_id', $track->id))->with('curriculumActivity:id,evaluation_rubric')->latest('reviewed_at')->limit(12)->get()
            ->flatMap(fn ($p) => collect((array) $p->curriculumActivity?->evaluation_rubric)->map(fn ($c, $i) => ['name' => Str::lower(trim((string) ($c['criterion'] ?? ''))), 'score' => ((array) $p->rubric_scores)[$i] ?? null]))
            ->filter(fn ($c) => $c['name'] !== '' && is_numeric($c['score']))->groupBy('name')->filter(fn ($g) => $g->count() >= 2 && $g->avg('score') < 70)->map(fn ($g) => (int) round($g->avg('score')));
    }

    /** Why they came, tied to what they do next: their own goal, and what job adverts really ask for. */
    protected function reason(User $fellow, Track $track): ?array
    {
        $goals = (array) (((array) $fellow->skills)['goals'] ?? []);
        $why = collect(self::GOALS)->only($goals)->first();
        $step = $this->page->stepFor($fellow, $track);
        if (!$why || !in_array($step['kind'], ['continue', 'start'], true)) {
            return null;
        }
        $ask = app(JobMarketService::class)->whyItMatters($track, $step['activity']);
        if (!$ask || $ask['skill']['frequency'] < 0.2) {
            return null;
        }

        return $this->say('reason', 'good', 18, "You came to {$why}", (int) round(100 * $ask['skill']['frequency']) . "% of the job adverts we studied ask for {$ask['skill']['label']}. Your next lesson builds it.", $step['url'], 'Open the lesson');
    }

    /**
     * The first thing to say to this fellow today: a moment worth noticing, or nothing.
     * Being away comes first, then good news, then the first days.
     *
     * @return array{text: string, cheer: bool}|null
     */
    public function moment(User $fellow, Track $track): ?array
    {
        $mine = fn () => FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereHas('curriculumActivity', fn ($q) => $q->where('track_id', $track->id))->with('curriculumActivity');
        $last = FellowActivityDay::where('fellow_id', $fellow->id)->whereDate('day', '<', now()->toDateString())->max('day');
        $today = FellowActivityDay::where('fellow_id', $fellow->id)->whereDate('day', now()->toDateString())->exists();
        $away = $last && !$today ? (int) Carbon::parse($last)->startOfDay()->diffInDays(now()->startOfDay()) : 0;
        if ($away >= 5) {
            $p = $mine()->where('status', CurriculumStatus::IN_PROGRESS->value)->latest('updated_at')->first();
            $at = $p ? self::place($p) : null;

            return ['text' => "You were away for {$away} days. Nothing is lost: " . ($at && $at['next'] && $p->checked_steps ? "{$at['name']} of \"{$this->title($p)}\" is where you left it." : 'your work is where you left it.'), 'cheer' => false];
        }
        $done = $mine()->where('status', CurriculumStatus::COMPLETED->value)->where('completed_at', '>=', now()->subDays(2))->latest('completed_at')->first();
        if ($done) {
            return ['text' => "\"{$this->title($done)}\" is approved" . ($done->score_awarded ? " with {$done->score_awarded} out of 100" : '') . '. Well done.', 'cheer' => true];
        }
        $started = TrackOrientation::where('fellow_id', $fellow->id)->where('track_id', $track->id)->value('completed_at');
        $day = $started ? (int) Carbon::parse($started)->startOfDay()->diffInDays(now()->startOfDay()) + 1 : null;

        return $day && $day <= 7 ? ['text' => $day === 1 ? 'Your first day with the team. Take it one step at a time.' : "Day {$day} with the team. One small thing today is enough.", 'cheer' => false] : null;
    }

    /**
     * Where the fellow stands inside a lesson.
     *
     * @return array{n: int, total: int, key: ?string, next: ?string}|null null when the lesson has no steps
     */
    public static function place(FellowCurriculumProgress $p): ?array
    {
        $lists = collect(LessonSteps::parse($p->curriculumActivity?->instructions) ?? [])->where('kind', 'steps');
        $steps = $lists->flatMap(fn ($s) => $s['items'])->values();
        if ($steps->isEmpty()) {
            return null;
        }
        $done = array_flip((array) $p->checked_steps);
        // The first open step after the last tick: a step left out on the way does not pull them back to the start.
        $last = $steps->keys()->last(fn ($i) => isset($done[$steps[$i]['key']])) ?? -1;
        $i = $steps->keys()->first(fn ($i) => $i > $last && !isset($done[$steps[$i]['key']])) ?? $steps->search(fn ($s) => !isset($done[$s['key']]));

        // "step 4 of 9" only when the lesson has one list. With several, the step is named by its part: "Part 2, question 3".
        return $i === false ? ['n' => $steps->count(), 'total' => $steps->count(), 'key' => null, 'next' => null, 'name' => null, 'at' => null]
            : ['n' => $i + 1, 'total' => $steps->count(), 'key' => str_replace(':', '-', $steps[$i]['key']), 'next' => $steps[$i]['plain'], 'name' => $steps[$i]['name'],
                'at' => $steps[$i]['name'] . ($lists->count() === 1 && str_starts_with($steps[$i]['name'], 'step ') ? " of {$steps->count()}" : '')];
    }

    /** The marking part with the lowest score, when it is clearly low. */
    protected function weakestPart(FellowCurriculumProgress $p): ?array
    {
        $scores = (array) $p->rubric_scores;
        $part = collect((array) $p->curriculumActivity?->evaluation_rubric)->map(fn ($c, $i) => ['label' => trim((string) ($c['criterion'] ?? '')), 'score' => $scores[$i] ?? null])
            ->filter(fn ($c) => $c['label'] !== '' && is_numeric($c['score']))->sortBy('score')->first();

        return $part && $part['score'] < 70 ? ['label' => $part['label'], 'score' => (int) $part['score']] : null;
    }

    /** The longest run of days in a row (days newest first, Y-m-d). */
    public static function longest(Collection $days): int
    {
        $best = $run = 0;
        $before = null;
        foreach ($days as $d) {
            $run = $before !== null && Carbon::parse($d)->addDay()->toDateString() === $before ? $run + 1 : 1;
            $best = max($best, $run);
            $before = $d;
        }

        return $best;
    }

    protected function title(FellowCurriculumProgress $p): string
    {
        return (string) $p->curriculumActivity?->title;
    }

    protected function say(string $key, string $mood, int $weight, string $title, string $why, ?string $url, ?string $cta): array
    {
        return compact('key', 'mood', 'weight', 'title', 'why', 'url', 'cta');
    }

    /**
     * What the AI mentor should know about the fellow it talks to: learning facts only, no contact details,
     * no money, no reasons for sanctions.
     */
    public function brief(User $fellow, Track $track): string
    {
        $lines = [];
        $step = $this->orientation->isRequired($fellow, $track) ? null : $this->page->stepFor($fellow, $track);
        $lines[] = $step === null ? '- They have not done their orientation yet. It comes first.'
            : '- Next in their curriculum: ' . $step['title'] . (isset($step['chapter_title']) ? " (chapter: {$step['chapter_title']})" : '') . (!empty($step['deadline']) ? ". {$step['deadline']}" : '');
        foreach (array_slice($this->insights($fellow, $track), 0, 5) as $i) {
            $lines[] = "- {$i['title']}. {$i['why']}";
        }
        $today = app(TodayService::class)->plan($fellow, $track);
        foreach ($today['tasks'] ?? [] as $t) {
            $lines[] = '- On today\'s list' . ($t['done'] ? ' (done)' : " (about {$t['minutes']} minutes)") . ": {$t['title']}";
        }
        $skills = collect(app(SkillMapService::class)->forFellow($fellow, $track))->where('total', '>', 0)->sortByDesc('percent')->take(4)->map(fn ($s) => "{$s['label']} {$s['percent']}%");
        if ($skills->isNotEmpty()) {
            $lines[] = '- Skills proven by reviewed work: ' . $skills->implode(', ');
        }
        if (($weak = $this->habits($fellow, $track))->isNotEmpty()) {
            $lines[] = '- Parts of the marking where they usually lose points: ' . $weak->sort()->take(3)->map(fn ($avg, $name) => "{$name} ({$avg} of 100 on average)")->implode(', ');
        }
        $talks = app(LessonTalkService::class);
        if (app(Language\LanguageService::class)->content($track)) {
            $lines[] = '- When they speak about their work, they practise: ' . $talks->focus($fellow, $track)['label'];
        }

        return implode("\n", $lines);
    }

    /** What each page of the portal is for, so the mentor can point to it. */
    public static function map(): string
    {
        $pages = [
            ['curriculum.index', 'Curriculum: chapters and lessons, start and submit work'], ['flash-review.index', 'Daily review: up to three questions a day'], ['practice.index', 'Practice Lab: short challenges in the browser'],
            ['language.index', 'Speak like a pro: professional words and speaking'], ['interviews.index', 'Mock interviews'], ['base-camp.index', 'Base Camp: typing, computer, maths, reading and spreadsheet basics'], ['typing.index', 'Typing'],
            ['career.index', 'Job Market: what adverts ask for and how ready they are'], ['growth.index', 'My growth: road, skills, pace'], ['standing.show', 'Weekly bar: what each week needs, warnings and fees for missing it'],
            ['help.index', 'Ask a person: write to the I-NNOVA team'], ['community.index', 'Community'], ['fees.index', 'Fees: what is due and how to pay'], ['profile.show', 'Profile and public portfolio'], ['notifications.index', 'Notifications'],
        ];

        return implode("\n", array_map(fn ($p) => "- [{$p[1]}](" . route($p[0]) . ')', $pages));
    }
}
