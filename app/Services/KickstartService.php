<?php

namespace App\Services;

use App\Enums\BadgeType;
use App\Models\FellowBadge;
use App\Models\FellowTrack;
use App\Models\KickstartAttempt;
use App\Models\KickstartEntry;
use App\Models\KickstartInput;
use App\Models\KickstartRound;
use App\Models\KickstartTestSet;
use App\Models\User;
use App\Services\AiReview\SimilarityChecker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * IKS Kickstart Rounds (Code Jam style): the fellow downloads their own input, runs their code on
 * their machine and uploads the output and their source before the timer ends. The server only
 * compares the output with the expected one; it never runs fellows' code.
 */
class KickstartService
{
    public const SIMILARITY_FLAG = 0.8;
    public const MAX_OUTPUT_BYTES = 2_000_000;
    public const MAX_SOURCE_KB = 300;

    // ── Who can take part ────────────────────────────────────────────────

    public function roundsFor(string $trackId): Collection
    {
        return KickstartRound::published()->where('track_id', $trackId)->orderByDesc('starts_at')->get();
    }

    public function isEligible(User $fellow, KickstartRound $round): bool
    {
        return FellowTrack::where('fellow_id', $fellow->id)->where('track_id', $round->track_id)->where('status', 'approved')->exists();
    }

    public function chapterOf(User $fellow, KickstartRound $round): int
    {
        try {
            return app(FlashReviewService::class)->currentChapter($fellow, $round->track);
        } catch (\Throwable) {
            return 1;
        }
    }

    /** Rookie is open to fellows up to the round's chapter limit; anyone may enter Open. */
    public function allowedDivisions(User $fellow, KickstartRound $round): array
    {
        return $this->chapterOf($fellow, $round) <= $round->rookie_max_chapter ? ['rookie', 'open'] : ['open'];
    }

    public function entryFor(User $fellow, KickstartRound $round): ?KickstartEntry
    {
        return KickstartEntry::where('round_id', $round->id)->where('fellow_id', $fellow->id)->first();
    }

    public function register(User $fellow, KickstartRound $round, string $division): KickstartEntry
    {
        if (!in_array($round->state(), ['upcoming', 'live'], true)) {
            throw new RuntimeException('Registration is closed for this round.');
        }
        if (!$this->isEligible($fellow, $round)) {
            throw new RuntimeException('This round is for fellows of the ' . $round->track->name . ' track.');
        }
        if (!in_array($division, $this->allowedDivisions($fellow, $round), true)) {
            throw new RuntimeException('You are past chapter ' . $round->rookie_max_chapter . ', so you compete in the Open division.');
        }

        return KickstartEntry::firstOrCreate(
            ['round_id' => $round->id, 'fellow_id' => $fellow->id],
            ['division' => $division, 'chapter_at_entry' => $this->chapterOf($fellow, $round), 'pledged_at' => now()],
        );
    }

    /** After the round anyone on the track can practise; they get a practice entry without a division. */
    public function practiceEntry(User $fellow, KickstartRound $round): KickstartEntry
    {
        return $this->entryFor($fellow, $round) ?? KickstartEntry::create([
            'round_id' => $round->id, 'fellow_id' => $fellow->id, 'division' => 'practice',
            'chapter_at_entry' => $this->chapterOf($fellow, $round), 'pledged_at' => now(),
        ]);
    }

    // ── Attempts ─────────────────────────────────────────────────────────

    /** Attempts in the mode that matters now: ranked during the round, practice after it. */
    public function attemptsFor(KickstartEntry $entry, bool $practice): Collection
    {
        $this->expireStale($entry);

        return KickstartAttempt::where('entry_id', $entry->id)->where('is_practice', $practice)->orderBy('downloaded_at')->get();
    }

    public function expireStale(KickstartEntry $entry): void
    {
        KickstartAttempt::where('entry_id', $entry->id)->where('status', 'open')
            ->where('deadline_at', '<', now()->subSeconds(KickstartAttempt::GRACE_SECONDS))
            ->update(['status' => 'expired']);
    }

    /**
     * The state of each test set for this entry.
     *
     * @return array<string, array{solved: bool, wrong: int, open: ?KickstartAttempt, submitted: ?KickstartAttempt, attempts: int}>
     */
    public function setStates(Collection $attempts): array
    {
        $out = [];
        foreach ($attempts->groupBy('test_set_id') as $setId => $rows) {
            $solved = $rows->first(fn ($a) => $a->status === 'correct');
            $out[$setId] = [
                'solved' => (bool) $solved,
                'solved_attempt' => $solved,
                // A solved small input can't be downloaded again, so every miss came before the solve.
                'wrong' => $rows->filter(fn ($a) => in_array($a->status, ['wrong', 'expired'], true))->count(),
                'open' => $rows->first(fn ($a) => $a->status === 'open' || ($a->testSet?->isLarge() && now()->lte($a->deadline_at))),
                'last' => $rows->last(),
                'attempts' => $rows->count(),
            ];
        }

        return $out;
    }

    /** Download an input: starts the timer. Returns the open attempt if there already is one. */
    public function start(KickstartEntry $entry, KickstartTestSet $set): KickstartAttempt
    {
        $round = $entry->round;
        $practice = $round->hasEnded();
        if (!$practice && !$round->isLive()) {
            throw new RuntimeException('The round has not started yet.');
        }
        if (!$practice && $entry->division === 'practice') {
            throw new RuntimeException('Register for the round first.');
        }
        if ($entry->disqualified_at && !$practice) {
            throw new RuntimeException('Your entry was disqualified.');
        }
        if ($set->problem->round_id !== $round->id) {
            throw new RuntimeException('That problem is not in this round.');
        }

        return DB::transaction(function () use ($entry, $set, $practice, $round) {
            KickstartEntry::whereKey($entry->id)->lockForUpdate()->first();
            $attempts = $this->attemptsFor($entry, $practice)->load('testSet');
            $mine = $attempts->where('test_set_id', $set->id);

            // A large input stays the fellow's until its timer ends, even after an upload (they may upload again).
            $open = $mine->first(fn ($a) => $a->status === 'open'
                || ($set->isLarge() && now()->lte($a->deadline_at->copy()->addSeconds(KickstartAttempt::GRACE_SECONDS))));
            if ($open) {
                return $open;
            }
            if ($mine->contains(fn ($a) => $a->status === 'correct') && !$set->isLarge()) {
                throw new RuntimeException('You already solved this one.');
            }
            if ($set->isLarge()) {
                $small = $set->problem->testSets->firstWhere('kind', 'small');
                $smallSolved = $small && KickstartAttempt::where('entry_id', $entry->id)->where('test_set_id', $small->id)->where('status', 'correct')
                    ->when(!$practice, fn ($q) => $q->where('is_practice', false))->exists();
                if ($small && !$smallSolved) {
                    throw new RuntimeException('Solve the small input first: it unlocks the large one.');
                }
                if (!$practice && $mine->isNotEmpty()) {
                    throw new RuntimeException('The large input can only be downloaded once.');
                }
            }

            $input = $this->pickInput($set, $mine->pluck('input_id')->all());
            $deadline = now()->addMinutes($set->minutes);
            if (!$practice && $deadline->gt($round->endsAt())) {
                $deadline = $round->endsAt();
            }

            app(FellowActivityService::class)->record($entry->fellow, 'round');

            return KickstartAttempt::create([
                'entry_id' => $entry->id, 'test_set_id' => $set->id, 'input_id' => $input->id, 'is_practice' => $practice,
                'downloaded_at' => now(), 'deadline_at' => $deadline, 'status' => 'open',
            ]);
        });
    }

    /** The least-used variant of the set, never one this fellow already had (unless all were used). */
    protected function pickInput(KickstartTestSet $set, array $alreadyHad): KickstartInput
    {
        $uses = KickstartAttempt::where('test_set_id', $set->id)->select('input_id', DB::raw('count(*) as n'))->groupBy('input_id')->pluck('n', 'input_id');
        $inputs = KickstartInput::where('test_set_id', $set->id)->get(['id', 'test_set_id', 'variant']);
        if ($inputs->isEmpty()) {
            throw new RuntimeException('This input is not ready yet. Tell the team.');
        }
        $fresh = $inputs->reject(fn ($i) => in_array($i->id, $alreadyHad, true));
        $pool = $fresh->isNotEmpty() ? $fresh : $inputs;
        $least = $pool->min(fn ($i) => (int) ($uses[$i->id] ?? 0));

        return $pool->filter(fn ($i) => (int) ($uses[$i->id] ?? 0) === $least)->random();
    }

    public function inputContents(KickstartAttempt $attempt): string
    {
        $path = KickstartInput::whereKey($attempt->input_id)->value('path');
        $data = $path ? Storage::disk('local')->get($path) : null;
        if ($data === null) {
            throw new RuntimeException('Input file missing. Tell the team.');
        }

        return $data;
    }

    /**
     * Upload the output and the source code for an attempt.
     *
     * @return array{status: string, hidden: bool, message: string}
     */
    public function submit(KickstartAttempt $attempt, string $output, UploadedFile $source): array
    {
        $set = $attempt->testSet;
        $round = $attempt->entry->round;
        if (now()->gt($attempt->deadline_at->copy()->addSeconds(KickstartAttempt::GRACE_SECONDS))) {
            if ($attempt->status === 'open') {
                $attempt->update(['status' => 'expired']);
            }
            throw new RuntimeException('Time is up for this input. Download a new one to try again.');
        }
        if ($attempt->status !== 'open' && !$set->isLarge()) {
            throw new RuntimeException('This input was already judged. Download a new one to try again.');
        }
        if (strlen($output) > self::MAX_OUTPUT_BYTES) {
            throw new RuntimeException('The output is too large.');
        }

        $sourcePath = 'kickstart-sources/' . $round->slug . '/' . $attempt->entry_id . '/' . $attempt->id . '.txt';
        Storage::disk('local')->put($sourcePath, (string) file_get_contents($source->getRealPath()));

        $expected = KickstartInput::whereKey($attempt->input_id)->first()?->expected ?? '';
        $correct = $this->matches($expected, $output, $set->tolerance);

        $attempt->update([
            'submitted_at' => now(),
            'status' => $correct ? 'correct' : 'wrong',
            'output' => $output,
            'source_path' => $sourcePath,
            'source_name' => mb_substr($source->getClientOriginalName(), 0, 180),
        ]);
        app(FellowActivityService::class)->record($attempt->entry->fellow, 'round');

        $hidden = $set->isLarge() && !$attempt->is_practice && !$round->hasEnded();
        if ($hidden) {
            return ['status' => 'submitted', 'hidden' => true,
                'message' => 'Submitted. Large inputs are judged when the round ends. You can upload again until your timer runs out: the last upload counts.'];
        }

        return $correct
            ? ['status' => 'correct', 'hidden' => false, 'message' => 'Correct! +' . $set->points . ' points' . ($attempt->is_practice ? ' (practice)' : '') . '.']
            : ['status' => 'wrong', 'hidden' => false, 'message' => 'Not correct. Check your output against the sample, fix your code and download a new input.'];
    }

    // ── Checking ─────────────────────────────────────────────────────────

    /** Line by line, token by token. Numbers may differ by the set's tolerance; other text must match (case-insensitive "Case #"). */
    public function matches(string $expected, string $output, ?float $tolerance): bool
    {
        $a = $this->lines($expected);
        $b = $this->lines($output);
        if (count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $i => $line) {
            $x = preg_split('/\s+/', $line);
            $y = preg_split('/\s+/', $b[$i]);
            if (count($x) !== count($y)) {
                return false;
            }
            foreach ($x as $j => $tok) {
                if (!$this->tokenMatches($tok, $y[$j], $tolerance)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Where an output first differs from the expected answer (null if it matches): for admins checking
     * an output or a fellow's appeal. Line numbers count non-empty lines, from 1.
     *
     * @return array{line: int, expected: ?string, got: ?string, reason: string}|null
     */
    public function firstDifference(string $expected, string $output, ?float $tolerance): ?array
    {
        $a = $this->lines($expected);
        $b = $this->lines($output);
        for ($i = 0; $i < max(count($a), count($b)); $i++) {
            $want = $a[$i] ?? null;
            $got = $b[$i] ?? null;
            if ($want === null || $got === null) {
                return ['line' => $i + 1, 'expected' => $want, 'got' => $got,
                    'reason' => $want === null ? 'The output has more lines than the answer (' . count($b) . ' vs ' . count($a) . ').' : 'The output stops early: ' . count($b) . ' lines instead of ' . count($a) . '.'];
            }
            if (!$this->matches($want, $got, $tolerance)) {
                return ['line' => $i + 1, 'expected' => $want, 'got' => $got,
                    'reason' => $tolerance ? "Different (numbers may differ by up to {$tolerance})." : 'Different.'];
            }
        }

        return null;
    }

    protected function lines(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $lines = array_map(fn ($l) => trim(preg_replace('/\s+/', ' ', $l) ?? $l), preg_split('/\r\n|\r|\n/', $text));

        return array_values(array_filter($lines, fn ($l) => $l !== ''));
    }

    protected function tokenMatches(string $want, string $got, ?float $tolerance): bool
    {
        if ($want === $got || (strcasecmp($want, 'case') === 0 && strcasecmp($got, 'case') === 0)) {
            return true;
        }
        if (!is_numeric($want) || !is_numeric($got)) {
            return false;
        }
        if (($tolerance ?? 0) > 0) {
            return abs((float) $want - (float) $got) <= $tolerance + 1e-9;
        }
        // Without a tolerance, whole numbers must be equal ("007" = "7", "-0" = "0"); anything else must match exactly.
        $int = '/^[+-]?\d+$/';

        return preg_match($int, $want) && preg_match($int, $got) && ltrim(ltrim($want, '+-'), '0') === ltrim(ltrim($got, '+-'), '0')
            && (str_starts_with($want, '-') === str_starts_with($got, '-') || ltrim(ltrim($want, '+-'), '0') === '');
    }

    // ── Scoreboard ───────────────────────────────────────────────────────

    /**
     * Ranked rows. Large inputs count only once the round has ended (or when $revealLarge).
     *
     * @return Collection<int, array>
     */
    public function standings(KickstartRound $round, ?bool $revealLarge = null): Collection
    {
        $revealLarge ??= $round->hasEnded();
        $round->loadMissing('problems.testSets');
        $sets = $round->problems->flatMap->testSets->keyBy('id');
        $entries = KickstartEntry::where('round_id', $round->id)->whereIn('division', ['rookie', 'open'])->with('fellow:id,name')->get();
        $attempts = KickstartAttempt::whereIn('entry_id', $entries->pluck('id'))->where('is_practice', false)
            ->orderBy('downloaded_at')->get(['id', 'entry_id', 'test_set_id', 'status', 'downloaded_at', 'submitted_at', 'deadline_at'])->groupBy('entry_id');

        $rows = $entries->map(function (KickstartEntry $e) use ($attempts, $sets, $round, $revealLarge) {
            $score = 0;
            $lastTime = 0;
            $wrong = 0;
            $cells = [];
            foreach (($attempts[$e->id] ?? collect())->groupBy('test_set_id') as $setId => $rows) {
                $set = $sets[$setId] ?? null;
                if (!$set) {
                    continue;
                }
                if ($set->isLarge()) {
                    $last = $rows->last();
                    $judged = $revealLarge && $last->submitted_at && $last->status === 'correct';
                    $cells[$setId] = ['state' => !$last->submitted_at ? 'none' : ($revealLarge ? ($judged ? 'correct' : 'wrong') : 'pending')];
                    if ($judged) {
                        $score += $set->points;
                        $lastTime = max($lastTime, (int) $round->starts_at->diffInSeconds($last->submitted_at));
                    }
                    continue;
                }
                $solved = $rows->first(fn ($a) => $a->status === 'correct');
                $misses = $rows->filter(fn ($a) => in_array($a->status, ['wrong', 'expired'], true))->count();
                $cells[$setId] = ['state' => $solved ? 'correct' : ($misses ? 'wrong' : 'none'), 'misses' => $misses];
                if ($solved) {
                    $score += $set->points;
                    $wrong += $misses;
                    $lastTime = max($lastTime, (int) $round->starts_at->diffInSeconds($solved->submitted_at));
                }
            }

            return [
                'entry' => $e,
                'name' => $e->fellow?->name ?? 'Fellow',
                'division' => $e->division,
                'score' => $score,
                'penalty' => $score > 0 ? (int) $lastTime + $wrong * KickstartTestSet::WRONG_PENALTY_SECONDS : 0,
                'cells' => $cells,
                'disqualified' => (bool) $e->disqualified_at,
            ];
        });

        $sorted = $rows->sortBy([['disqualified', 'asc'], ['score', 'desc'], ['penalty', 'asc'], ['name', 'asc']])->values();
        $place = 0;
        $byDivision = [];

        return $sorted->map(function ($r) use (&$place, &$byDivision) {
            if (!$r['disqualified']) {
                $r['rank'] = ++$place;
                $byDivision[$r['division']] = ($byDivision[$r['division']] ?? 0) + 1;
                $r['division_rank'] = $byDivision[$r['division']];
            } else {
                $r['rank'] = $r['division_rank'] = null;
            }

            return $r;
        });
    }

    public static function clock(int $seconds): string
    {
        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    // ── After the round ──────────────────────────────────────────────────

    /** Judge, rank, check for copying, award badges and tell the fellows. Safe to run more than once. */
    public function finalize(KickstartRound $round, bool $force = false): bool
    {
        // Wait a minute after the end: uploads within the grace period still count. A warm-up is never ranked.
        if ($round->is_warmup || !$round->hasEnded() || now()->lt($round->endsAt()->addMinute()) || ($round->finalized_at && !$force)) {
            return false;
        }

        $first = !$round->finalized_at;
        KickstartAttempt::whereIn('entry_id', $round->entries()->select('id'))->where('status', 'open')
            ->where('deadline_at', '<', now()->subSeconds(KickstartAttempt::GRACE_SECONDS))->update(['status' => 'expired']);

        $standings = $this->standings($round, true);
        DB::transaction(function () use ($round, $standings) {
            foreach ($standings as $r) {
                $r['entry']->update(['score' => $r['score'], 'penalty_seconds' => $r['penalty'], 'rank' => $r['division_rank']]);
            }
            $round->update(['finalized_at' => now()]);
        });

        $this->checkSimilarity($round);
        $this->awardBadges($round, $standings);

        if ($first) {
            $notify = app(NotificationService::class);
            foreach ($standings as $r) {
                if ($r['entry']->fellow) {
                    $place = $r['division_rank'] ? ' You placed #' . $r['division_rank'] . ' in the ' . $r['entry']->divisionLabel() . ' division with ' . $r['score'] . ' points.' : '';
                    $notify->send($r['entry']->fellow, 'kickstart_results', $round->title . ': results are out', 'Large inputs are judged and the solutions are published.' . $place,
                        ['round_id' => $round->id], route('rounds.show', $round), 'See results');
                }
            }
        }

        return true;
    }

    /** Compare the source code of correct uploads for the same test set between fellows. */
    public function checkSimilarity(KickstartRound $round): int
    {
        $checker = app(SimilarityChecker::class);
        $flagged = 0;
        $attempts = KickstartAttempt::whereIn('entry_id', $round->entries()->whereIn('division', ['rookie', 'open'])->select('id'))
            ->where('is_practice', false)->where('status', 'correct')->whereNotNull('source_path')->get();

        foreach ($attempts->groupBy('test_set_id') as $rows) {
            $prints = $rows->mapWithKeys(fn ($a) => [$a->id => $checker->shingles((string) Storage::disk('local')->get($a->source_path))]);
            foreach ($rows as $a) {
                $best = 0.0;
                $bestId = null;
                foreach ($rows as $b) {
                    if ($a->entry_id === $b->entry_id || count($prints[$a->id]) < SimilarityChecker::MIN_SHINGLES || count($prints[$b->id]) < SimilarityChecker::MIN_SHINGLES) {
                        continue;
                    }
                    $c = $checker->containment($prints[$a->id], $prints[$b->id]);
                    if ($c > $best) {
                        [$best, $bestId] = [$c, $b->id];
                    }
                }
                $a->update(['similarity' => round($best * 100, 2), 'similar_to_attempt_id' => $bestId]);
                if ($best >= self::SIMILARITY_FLAG) {
                    $flagged++;
                }
            }
        }

        return $flagged;
    }

    /** Top 3 of each division with points get a badge (removed again if the entry is disqualified). */
    public function awardBadges(KickstartRound $round, Collection $standings): void
    {
        $medals = [1 => ['🥇', '1st'], 2 => ['🥈', '2nd'], 3 => ['🥉', '3rd']];
        foreach ($standings as $r) {
            $e = $r['entry'];
            $existing = FellowBadge::where('fellow_id', $e->fellow_id)->where('metadata->kickstart_round_id', $round->id);
            if ($r['disqualified'] || !$r['division_rank'] || $r['division_rank'] > 3 || $r['score'] <= 0) {
                $existing->delete();
                continue;
            }
            if ($existing->exists()) {
                continue;
            }
            [$icon, $place] = $medals[$r['division_rank']];
            FellowBadge::create([
                'fellow_id' => $e->fellow_id,
                'badge_type' => BadgeType::ACHIEVEMENT,
                'badge_name' => "{$round->title}: {$place} ({$e->divisionLabel()})",
                'badge_icon' => $icon,
                'badge_color' => 'yellow',
                'badge_description' => "Placed {$place} in the {$e->divisionLabel()} division of {$round->title} with {$r['score']} points.",
                'earned_at' => now(),
                'track_id' => $round->track_id,
                'metadata' => ['kickstart_round_id' => $round->id, 'division' => $e->division, 'rank' => $r['division_rank']],
            ]);
        }
    }

    /**
     * What employers see: verified top-3 placings, and how many ranked rounds the fellow scored in.
     *
     * @return array{placings: Collection<int, KickstartEntry>, rounds: int}
     */
    public function publicResults(User $fellow): array
    {
        $entries = KickstartEntry::where('fellow_id', $fellow->id)->whereIn('division', ['rookie', 'open'])->whereNull('disqualified_at')
            ->where('score', '>', 0)->whereHas('round', fn ($q) => $q->where('is_warmup', false)->whereNotNull('finalized_at'))
            ->with('round.track')->get();

        return [
            'placings' => $entries->filter(fn ($e) => $e->verified_at && $e->rank && $e->rank <= 3)->sortByDesc(fn ($e) => $e->round->starts_at)->values(),
            'rounds' => $entries->count(),
        ];
    }

    /** A fellow in a live ranked round may not use the AI mentor. */
    public function inLiveRound(User $fellow): ?KickstartRound
    {
        $entryRounds = KickstartEntry::where('fellow_id', $fellow->id)->whereIn('division', ['rookie', 'open'])->whereNull('disqualified_at')->pluck('round_id');
        if ($entryRounds->isEmpty()) {
            return null;
        }

        return KickstartRound::whereIn('id', $entryRounds)->published()->where('starts_at', '<=', now())->get()->first(fn ($r) => $r->isLive());
    }
}
