<?php

namespace App\Services\Language;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\Language\LanguageCheck;
use App\Models\Language\LanguageQuestion;
use App\Models\Language\LanguageSpeech;
use App\Models\Language\LanguageWord;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use App\Services\FlashReviewService;
use App\Services\GlossaryService;
use App\Services\PathwayService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Professional language for a track: the fellow gets used to the field's words
 * (what they mean, how and when to use them), proves it in a short key-word
 * check per chapter, speaks one workplace moment per chapter, and sees honest
 * growth: words owned, share of the words real job adverts use, and how their
 * speaking improves on the communication standard.
 *
 * A word is OWNED when the fellow answered it right on two different days (the
 * latest answer right), or right once and used it well in their own speech.
 */
class LanguageService
{
    /** Spaced practice: days until the next review for boxes 1-5. */
    public const INTERVALS = [1, 3, 7, 14, 30];
    public const DAILY_WORDS = 5;
    public const SPEECHES_PER_DAY = 8;

    /** Which question type to ask as a word moves up: meaning first, then using it, then choosing it, then nuance. */
    protected const TYPE_BY_BOX = [0 => ['meaning'], 1 => ['meaning', 'context'], 2 => ['context', 'pick'], 3 => ['pick', 'confuse'], 4 => ['polish', 'confuse', 'pick'], 5 => ['polish', 'confuse', 'context']];

    public function __construct(protected GlossaryService $glossary, protected FlashReviewService $flash) {}

    /** The track's language content (standard, guide, moments, capabilities), or null. */
    public function content(?Track $track): ?array
    {
        $file = $track ? database_path("data/language/{$track->slug}.json") : null;
        if (!$file || !is_file($file)) {
            return null;
        }

        return Cache::remember("language:{$track->slug}:" . filemtime($file), now()->addDay(), fn () => json_decode((string) file_get_contents($file), true) ?: null);
    }

    /** The track has language content and imported key-word questions. */
    public function enabled(?Track $track): bool
    {
        return $track && $this->content($track) !== null
            && Cache::remember("language-q:{$track->id}", now()->addMinutes(10), fn () => LanguageQuestion::where('track_id', $track->id)->where('is_active', true)->exists());
    }

    public function settings(Track $track): array
    {
        return array_merge(['questions' => 10, 'pass_percent' => 80, 'own_percent' => 70], (array) ($this->content($track)['check'] ?? []));
    }

    public function moment(Track $track, int $chapter): ?array
    {
        return collect($this->content($track)['moments'] ?? [])->firstWhere('chapter', $chapter);
    }

    // ------------------------------------------------------------------ chapters ("units")

    /*
     * Language data names a chapter by its UNIT: the `chapter` of questions, checks, speeches and
     * moments, and a term's `seq` (or `chapter`). Without pathways the unit is the chapter number.
     * On pathway tracks it is the milestone's sequence order, because "chapter 7" is a different
     * chapter on each pathway; fellows still see their own chapter number (the label).
     */

    /** @var array<string, Collection> */
    protected array $routes = [];

    /**
     * The chapters on the fellow's own route (core, their pathway and minors), keyed by unit.
     *
     * @return Collection<int, array{unit: int, label: int, title: string, reached: bool}>
     */
    public function route(User $fellow, Track $track): Collection
    {
        return $this->routes[$fellow->id . ':' . $track->id] ??= $this->buildRoute($fellow, $track);
    }

    protected function buildRoute(User $fellow, Track $track): Collection
    {
        $pathways = app(PathwayService::class);
        $all = TrackMilestone::where('track_id', $track->id)->where('is_active', true)->orderBy('sequence_order')->get();
        $current = max(1, $this->flash->currentChapter($fellow, $track));
        if (!$pathways->hasPathways($track)) {
            return $all->values()->map(fn ($m, $i) => ['unit' => $i + 1, 'label' => $i + 1, 'title' => (string) $m->title, 'reached' => (int) $m->sequence_order <= $current])
                ->keyBy('unit');
        }
        $major = $pathways->major($fellow, $track);

        return $pathways->milestones($fellow, $track)->map(fn ($m) => [
            'unit' => (int) $m->sequence_order,
            'label' => $pathways->chapterNumber($m, $all, $major),
            'title' => (string) $m->title,
            'reached' => $m->pathway_role === 'minor' ? $pathways->isUnlocked($fellow, $m) : (int) $m->sequence_order <= $current,
        ])->keyBy('unit');
    }

    /** Has the fellow reached this chapter on their own route? */
    public function reachable(User $fellow, Track $track, int $unit): bool
    {
        return (bool) ($this->route($fellow, $track)->get($unit)['reached'] ?? false);
    }

    /** @return int[] the units the fellow has reached */
    public function reachedUnits(User $fellow, Track $track): array
    {
        return $this->route($fellow, $track)->where('reached', true)->keys()->map(fn ($u) => (int) $u)->all();
    }

    /** The chapter number the fellow sees for a unit. */
    public function label(User $fellow, Track $track, int $unit): int
    {
        return (int) ($this->route($fellow, $track)->get($unit)['label'] ?? $unit);
    }

    /** The unit of an activity's chapter. */
    public function unitOf(TrackCurriculumActivity $activity): int
    {
        return $activity->milestone && app(PathwayService::class)->hasPathways($activity->track)
            ? (int) $activity->milestone->sequence_order
            : $this->glossary->chapterOf($activity);
    }

    /** Glossary terms keyed by term key, each with its 'unit' and all its 'units' (a word can be taught on two pathways). */
    public function terms(Track $track): Collection
    {
        return collect($this->glossary->terms($track))->map(function ($t) {
            $unit = $t['seq'] ?? $t['chapter'];

            return $t + ['unit' => $unit, 'units' => array_values(array_unique([$unit, ...($t['also'] ?? [])]))];
        })->keyBy('key');
    }

    /** Does the word belong to one of these units? */
    public static function inUnits(array $term, array $units): bool
    {
        return (bool) array_intersect($term['units'] ?? [$term['unit']], $units);
    }

    /** Term keys that have at least one question (only these can be practised and owned). */
    public function practisable(Track $track): Collection
    {
        return collect(Cache::remember("language-keys:{$track->id}", now()->addMinutes(10), fn () => LanguageQuestion::where('track_id', $track->id)->where('is_active', true)->distinct()->pluck('term_key')->all()));
    }

    /** @return Collection<string, LanguageWord> */
    public function words(User $fellow, Track $track): Collection
    {
        return LanguageWord::where('fellow_id', $fellow->id)->where('track_id', $track->id)->get()->keyBy('term_key');
    }

    /** 'owned', 'learning' (practised, not owned yet) or 'new'. */
    public static function state(?LanguageWord $word): string
    {
        return $word?->owned_at ? 'owned' : ($word && ($word->times_right + $word->times_wrong) > 0 ? 'learning' : 'new');
    }

    // ------------------------------------------------------------------ daily practice

    /**
     * Today's words: due words first, then new words from chapters already reached
     * (earliest chapter first). Each comes with a question suited to how well the
     * fellow knows the word.
     *
     * @return Collection<int, array{term: array, question: LanguageQuestion, state: string}>
     */
    public function dailyWords(User $fellow, Track $track): Collection
    {
        $reached = $this->reachedUnits($fellow, $track);
        $terms = $this->terms($track)->filter(fn ($t) => self::inUnits($t, $reached) && $this->practisable($track)->contains($t['key']));
        $words = $this->words($fellow, $track);
        $today = now()->toDateString();
        $doneToday = $words->filter(fn ($w) => $w->last_practised_on?->toDateString() === $today)->count();
        $left = max(0, self::DAILY_WORDS - $doneToday);
        if ($left === 0) {
            return collect();
        }

        $due = $terms->filter(fn ($t) => ($w = $words->get($t['key'])) && $w->due_on && $w->due_on->toDateString() <= $today && $w->last_practised_on?->toDateString() !== $today)
            ->sortBy(fn ($t) => [$words[$t['key']]->due_on->timestamp, $t['unit']]);
        $new = $terms->reject(fn ($t) => $words->has($t['key']))->sortBy(fn ($t) => [$t['unit'], $t['adverts'] > 0 ? 0 : 1]);
        $pick = $due->concat($new)->take($left);

        return $pick->map(function ($t) use ($track, $words) {
            $word = $words->get($t['key']);
            $question = $this->questionFor($track, $t['key'], (int) ($word->box ?? 0));

            return $question ? ['term' => $t, 'question' => $question, 'state' => self::state($word)] : null;
        })->filter()->values();
    }

    /** A question for the word, with the type its box calls for (falling back to any type). */
    public function questionFor(Track $track, string $termKey, int $box): ?LanguageQuestion
    {
        $all = LanguageQuestion::where('track_id', $track->id)->where('term_key', $termKey)->where('is_active', true)->get();
        if ($all->isEmpty()) {
            return null;
        }
        $wanted = self::TYPE_BY_BOX[min(5, max(0, $box))];
        $preferred = $all->whereIn('type', $wanted);

        return ($preferred->isNotEmpty() ? $preferred : $all)->random();
    }

    /** Answer a practice question. @return array{correct: bool, answer_index: int, explanation: ?string, state: string, box: int, became_owned: bool, next_due: ?string} */
    public function answerPractice(User $fellow, LanguageQuestion $question, int $option): array
    {
        $correct = $option === (int) $question->answer_index;
        [$word, $becameOwned] = $this->record($fellow, $question->track_id, $question->term_key, $correct, true);
        app(\App\Services\FellowActivityService::class)->record($fellow, 'words');

        return [
            'correct' => $correct,
            'answer_index' => (int) $question->answer_index,
            'explanation' => $question->explanation,
            'state' => self::state($word),
            'box' => (int) $word->box,
            'became_owned' => $becameOwned,
            'next_due' => $word->due_on?->toDateString(),
        ];
    }

    /**
     * The one thing that takes this fellow's speaking furthest now, and why: the words of the day first (three minutes),
     * then what the chapter they are in still asks for, then the part of speaking that is weakest.
     *
     * @param array $growth from growth()
     * @return array{kind: string, icon: string, small: string, title: string, why: string, url: string, cta: string}
     */
    public function next(array $growth, int $wordsLeft, int $pass = 80): array
    {
        $open = collect($growth['chapters'])->filter(fn ($c) => $c['reached'] && !$c['unlocked']);
        $at = $open->first(fn ($c) => !$c['check_passed'] || ($c['moment'] && !$c['spoken'])) ?? $open->first();
        if ($wordsLeft > 0) {
            return ['kind' => 'words', 'icon' => 'words', 'small' => 'Today, about 3 minutes', 'title' => $wordsLeft === 1 ? 'One word is waiting' : "{$wordsLeft} words are waiting",
                'why' => $growth['owned'] + $growth['learning'] ? 'They come back just before you would forget them, and each time the question goes one step deeper.' : 'Words your chapter uses every day. Each one comes back a few times until it is yours.',
                'url' => route('language.practice'), 'cta' => 'Practise'];
        }
        if ($at && !$at['check_passed'] && $at['words'] > 0) {
            return ['kind' => 'check', 'icon' => 'target', 'small' => 'Chapter ' . $at['label'], 'title' => 'Check the words of your chapter',
                'why' => $at['best_percent'] !== null ? "Your best so far is {$at['best_percent']}%. The questions are different every time, and you need {$pass}%." : 'You need it before the chapter project, and it shows which words are not yours yet.',
                'url' => route('language.check', $at['chapter']), 'cta' => 'Take the check'];
        }
        if ($at && $at['moment'] && !$at['spoken']) {
            return ['kind' => 'moment', 'icon' => 'mic', 'small' => 'Chapter ' . $at['label'] . ', about 5 minutes', 'title' => $at['moment']['title'], 'why' => $at['moment']['task'], 'url' => route('language.moment', $at['chapter']), 'cta' => 'Speak'];
        }
        $weak = collect($growth['speaking'])->filter(fn ($d) => ($d['latest'] ?? $d['first']) !== null)->sortBy(fn ($d) => $d['latest'] ?? $d['first'])->first();
        $spoken = collect($growth['chapters'])->filter(fn ($c) => $c['reached'] && $c['moment'])->last();
        if ($weak && $spoken && ($weak['latest'] ?? $weak['first']) < 4) {
            return ['kind' => 'again', 'icon' => 'mic', 'small' => 'Your next step in speaking', 'title' => $spoken['moment']['title'], 'why' => '"' . $weak['label'] . '" is at ' . ($weak['latest'] ?? $weak['first']) . ' of 4, your lowest part. Say this moment again and watch only that.',
                'url' => route('language.moment', $spoken['chapter']), 'cta' => 'Speak again'];
        }

        return ['kind' => 'bank', 'icon' => 'words', 'small' => 'Nothing is waiting', 'title' => 'Your words are up to date', 'why' => 'New ones come tomorrow. Until then: cover the meanings in your word bank and see how many you know.', 'url' => route('language.words'), 'cta' => 'Open the word bank'];
    }

    /**
     * Record one answer for a word. Spaced practice moves the box only for daily
     * practice; checks count toward "right on separate days" but don't reschedule.
     *
     * @return array{0: LanguageWord, 1: bool} the word and whether it just became owned
     */
    public function record(User $fellow, string $trackId, string $termKey, bool $correct, bool $schedule): array
    {
        return DB::transaction(function () use ($fellow, $trackId, $termKey, $correct, $schedule) {
            $word = LanguageWord::lockForUpdate()->firstOrNew(['fellow_id' => $fellow->id, 'track_id' => $trackId, 'term_key' => $termKey]);
            $today = now()->toDateString();
            $wasOwned = (bool) $word->owned_at;
            if ($correct) {
                $word->times_right = (int) $word->times_right + 1;
                if ($word->last_right_on?->toDateString() !== $today) {
                    $word->right_days = (int) $word->right_days + 1;
                    $word->last_right_on = $today;
                }
                if ($schedule) {
                    $word->box = min(5, (int) $word->box + 1);
                    $word->due_on = now()->addDays(self::INTERVALS[$word->box - 1])->toDateString();
                }
            } else {
                $word->times_wrong = (int) $word->times_wrong + 1;
                if ($schedule) {
                    $word->box = 1;
                    $word->due_on = now()->addDay()->toDateString();
                }
            }
            if (!$word->due_on) {
                $word->due_on = now()->addDay()->toDateString();
                $word->box = max(1, (int) $word->box);
            }
            if ($schedule) {
                $word->last_practised_on = $today;
            }
            $word->last_correct = $correct;
            $this->refreshOwned($word);
            $word->save();

            return [$word, !$wasOwned && (bool) $word->owned_at];
        });
    }

    protected function refreshOwned(LanguageWord $word): void
    {
        $owns = $word->last_correct !== false && ($word->right_days >= 2 || ($word->right_days >= 1 && $word->used_count >= 1));
        $word->owned_at = $owns ? ($word->owned_at ?? now()) : null;
    }

    /** Words the fellow used well in their own speech: counted toward owning them. */
    public function recordUse(User $fellow, Track $track, array $termKeys): void
    {
        foreach (array_unique($termKeys) as $key) {
            DB::transaction(function () use ($fellow, $track, $key) {
                $word = LanguageWord::lockForUpdate()->firstOrNew(['fellow_id' => $fellow->id, 'track_id' => $track->id, 'term_key' => $key]);
                $word->used_count = (int) $word->used_count + 1;
                $this->refreshOwned($word);
                $word->save();
            });
        }
    }

    // ------------------------------------------------------------------ chapter checks

    /** The open (unfinished) check for this chapter, or a new one with questions the fellow has seen least. */
    public function startCheck(User $fellow, Track $track, int $chapter): ?LanguageCheck
    {
        $open = LanguageCheck::where('fellow_id', $fellow->id)->where('track_id', $track->id)->where('chapter', $chapter)->whereNull('finished_at')->latest('id')->first();
        if ($open) {
            return $open;
        }
        $bank = LanguageQuestion::where('track_id', $track->id)->where('chapter', $chapter)->where('is_active', true)->get(['id', 'type', 'term_key']);
        $size = (int) $this->settings($track)['questions'];
        if ($bank->count() < $size) {
            return null;
        }
        $seen = LanguageCheck::where('fellow_id', $fellow->id)->where('track_id', $track->id)->where('chapter', $chapter)->pluck('question_ids')->flatten()->countBy();

        // An even mix of types, unseen (or least seen) questions first, never two questions on one word.
        $byType = $bank->groupBy('type')->map(fn ($qs) => $qs->shuffle()->sortBy(fn ($q) => $seen[$q->id] ?? 0)->values());
        $chosen = collect();
        $terms = [];
        while ($chosen->count() < $size && $byType->flatten()->isNotEmpty()) {
            foreach (LanguageQuestion::TYPES as $type) {
                $queue = $byType->get($type, collect());
                while ($queue->isNotEmpty()) {
                    $q = $queue->shift();
                    if (!in_array($q->term_key, $terms, true)) {
                        $chosen->push($q->id);
                        $terms[] = $q->term_key;
                        break;
                    }
                }
                $byType->put($type, $queue);
                if ($chosen->count() >= $size) {
                    break;
                }
            }
        }
        if ($chosen->count() < $size) {
            // Small banks: allow a second question on a word rather than a short check.
            $chosen = $chosen->concat($bank->pluck('id')->diff($chosen)->shuffle())->take($size);
        }

        return LanguageCheck::create([
            'fellow_id' => $fellow->id, 'track_id' => $track->id, 'chapter' => $chapter,
            'question_ids' => $chosen->shuffle()->values()->all(), 'total' => $size,
        ]);
    }

    /** @return Collection<int, LanguageQuestion> in the check's order */
    public function checkQuestions(LanguageCheck $check): Collection
    {
        $qs = LanguageQuestion::whereIn('id', $check->question_ids)->get()->keyBy('id');

        return collect($check->question_ids)->map(fn ($id) => $qs->get($id))->filter()->values();
    }

    /** Grade a check. @param array<string,int> $answers question id => option */
    public function finishCheck(User $fellow, LanguageCheck $check, array $answers): LanguageCheck
    {
        if ($check->finished_at) {
            return $check;
        }
        $questions = $this->checkQuestions($check);
        $score = 0;
        $clean = [];
        foreach ($questions as $q) {
            $given = isset($answers[$q->id]) && is_numeric($answers[$q->id]) ? (int) $answers[$q->id] : -1;
            $right = $given === (int) $q->answer_index;
            $score += $right ? 1 : 0;
            $clean[$q->id] = $given;
            $this->record($fellow, $check->track_id, $q->term_key, $right, false);
        }
        $percent = $questions->count() ? 100 * $score / $questions->count() : 0;
        $pass = (int) $this->settings(Track::findOrFail($check->track_id))['pass_percent'];
        $check->update(['answers' => $clean, 'score' => $score, 'total' => $questions->count(), 'passed' => $percent >= $pass, 'finished_at' => now()]);
        app(\App\Services\FellowActivityService::class)->record($fellow, 'words');

        return $check;
    }

    public function bestCheck(User $fellow, Track $track, int $chapter): ?LanguageCheck
    {
        return LanguageCheck::where('fellow_id', $fellow->id)->where('track_id', $track->id)->where('chapter', $chapter)
            ->whereNotNull('finished_at')->orderByDesc('passed')->orderByDesc('score')->orderByDesc('id')->first();
    }

    // ------------------------------------------------------------------ the chapter-project gate

    /**
     * What a chapter project needs before it can be submitted: the chapter's
     * key-word check passed and its spoken moment done (any rating). Null when
     * the activity is not a chapter project or the track has no language content.
     *
     * @return array{chapter: int, check_passed: bool, best_percent: ?int, spoken: bool, ok: bool, moment: ?array}|null
     */
    public function gate(User $fellow, TrackCurriculumActivity $activity): ?array
    {
        if (!$activity->requires_video || !$this->enabled($activity->track)) {
            return null;
        }
        $track = $activity->track;
        $chapter = $this->unitOf($activity);
        $moment = $this->moment($track, $chapter);
        $hasCheck = LanguageQuestion::where('track_id', $track->id)->where('chapter', $chapter)->where('is_active', true)->count() >= (int) $this->settings($track)['questions'];
        if (!$moment && !$hasCheck) {
            return null;
        }
        $best = $hasCheck ? $this->bestCheck($fellow, $track, $chapter) : null;
        $checkOk = !$hasCheck || (bool) $best?->passed;
        $spoken = !$moment || LanguageSpeech::moments()->where('fellow_id', $fellow->id)->where('track_id', $track->id)->where('chapter', $chapter)->exists();

        return ['chapter' => $chapter, 'label' => $this->label($fellow, $track, $chapter), 'has_check' => $hasCheck, 'check_passed' => $checkOk, 'best_percent' => $best?->percent(), 'spoken' => $spoken, 'ok' => $checkOk && $spoken, 'moment' => $moment];
    }

    // ------------------------------------------------------------------ growth

    /**
     * Honest growth: words owned (overall, per chapter, per week), share of the
     * words real job adverts use, speaking scores first vs latest, reviewers'
     * communication scores, and the workplace capabilities unlocked.
     */
    public function growth(User $fellow, Track $track): array
    {
        $content = $this->content($track) ?? [];
        $settings = $this->settings($track);
        $terms = $this->terms($track);
        $practisable = $this->practisable($track);
        $words = $this->words($fellow, $track);
        $route = $this->route($fellow, $track);
        // Only the words of the fellow's own chapters count (other pathways' words never do).
        $terms = $terms->filter(fn ($t) => self::inUnits($t, $route->keys()->all()));
        $owned = $words->filter(fn ($w) => $w->owned_at && $terms->has($w->term_key));
        $learning = $words->filter(fn ($w) => !$w->owned_at && $terms->has($w->term_key) && ($w->times_right + $w->times_wrong) > 0);

        $advertTerms = $terms->filter(fn ($t) => $t['adverts'] > 0);
        $advertWeight = max(1, $advertTerms->sum('adverts'));
        $advertOwned = $advertTerms->filter(fn ($t) => $owned->has($t['key']));

        // Words owned by the end of each of the last 8 weeks.
        $weeks = collect(range(7, 0))->map(function ($ago) use ($owned) {
            $end = now()->startOfWeek()->subWeeks($ago)->endOfWeek();

            return ['label' => $end->copy()->startOfWeek()->format('j M'), 'owned' => $owned->filter(fn ($w) => $w->owned_at <= $end)->count()];
        });

        $speeches = LanguageSpeech::where('fellow_id', $fellow->id)->where('track_id', $track->id)->orderBy('id')->get();
        $first = $speeches->first();
        $latest = $speeches->count() > 1 ? $speeches->last() : null;
        $standard = collect($content['standard'] ?? []);

        $chapters = $route->values()->map(function ($r) use ($fellow, $track, $terms, $practisable, $owned, $speeches, $settings, $content) {
            $ch = $r['unit'];
            $chapterTerms = $terms->filter(fn ($t) => in_array($ch, $t['units'], true) && $practisable->contains($t['key']));
            $ownedHere = $chapterTerms->filter(fn ($t) => $owned->has($t['key']))->count();
            $best = $this->bestCheck($fellow, $track, $ch);
            $spoken = $speeches->where('chapter', $ch)->whereNull('curriculum_activity_id');
            $ownPercent = $chapterTerms->count() ? (int) round(100 * $ownedHere / $chapterTerms->count()) : 0;
            $capability = collect($content['capabilities'] ?? [])->firstWhere('chapter', $ch);

            return [
                'chapter' => $ch,
                'label' => $r['label'],
                'title' => $r['title'],
                'reached' => $r['reached'],
                'words' => $chapterTerms->count(),
                'owned' => $ownedHere,
                'own_percent' => $ownPercent,
                'check_passed' => (bool) $best?->passed,
                'best_percent' => $best?->percent(),
                'spoken' => $spoken->isNotEmpty(),
                'best_speech' => $spoken->max('overall'),
                'moment' => $this->moment($track, $ch),
                'capability' => $capability['title'] ?? null,
                'unlocked' => (bool) $best?->passed && $spoken->isNotEmpty() && $ownPercent >= (int) $settings['own_percent'],
            ];
        });

        return [
            'total' => $practisable->intersect($terms->keys())->count(),
            'owned' => $owned->count(),
            'learning' => $learning->count(),
            'owned_this_week' => $owned->filter(fn ($w) => $w->owned_at >= now()->startOfWeek())->count(),
            'advert_words' => $advertTerms->count(),
            'advert_owned' => $advertOwned->count(),
            'advert_percent' => (int) round(100 * $advertOwned->sum('adverts') / $advertWeight),
            'top_advert_words' => $advertTerms->sortByDesc('adverts')->take(12)->map(fn ($t) => ['term' => $t['term'], 'adverts' => $t['adverts'], 'owned' => $owned->has($t['key'])])->values(),
            'weeks' => $weeks,
            'chapters' => $chapters,
            'unlocked' => $chapters->where('unlocked', true)->count(),
            'speeches' => $speeches->count(),
            // A lesson talk can leave a part unrated: compare the first and last time each part was rated.
            'speaking' => $standard->map(function ($d) use ($speeches) {
                $rated = $speeches->map(fn ($s) => $s->scores[$d['key']] ?? null)->filter()->values();

                return ['key' => $d['key'], 'label' => $d['label'], 'first' => $rated->isEmpty() ? null : (int) $rated->first(), 'latest' => $rated->count() > 1 ? (int) $rated->last() : null];
            })->values(),
            'first_speech' => $first,
            'latest_speech' => $latest,
            'reviewed' => $this->reviewedCommunication($fellow, $track),
        ];
    }

    /**
     * Reviewers' "Communication" scores on approved work (the rubric criterion
     * named Communication). Reviewed work only, like the hire-ready meter.
     *
     * @return array{scores: array<int, array{title: string, score: int}>, average: ?int, total: int}
     */
    public function reviewedCommunication(User $fellow, Track $track): array
    {
        $activities = TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->where('requires_video', true)->get(['id', 'title', 'evaluation_rubric', 'sequence_order', 'milestone_id']);
        $index = $activities->mapWithKeys(fn ($a) => [$a->id => collect((array) $a->evaluation_rubric)->search(fn ($c) => strcasecmp(trim((string) ($c['criterion'] ?? '')), 'Communication') === 0)])
            ->filter(fn ($i) => $i !== false);
        $done = FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereIn('curriculum_activity_id', $index->keys())
            ->where('status', CurriculumStatus::COMPLETED->value)->get(['curriculum_activity_id', 'rubric_scores', 'completed_at']);
        $scores = $done->map(function ($p) use ($index, $activities) {
            $score = ((array) $p->rubric_scores)[$index[$p->curriculum_activity_id]] ?? null;

            return is_numeric($score) ? ['title' => (string) $activities->firstWhere('id', $p->curriculum_activity_id)?->title, 'score' => (int) $score] : null;
        })->filter()->values();

        return ['scores' => $scores->all(), 'average' => $scores->isEmpty() ? null : (int) round($scores->avg('score')), 'total' => $index->count()];
    }
}
