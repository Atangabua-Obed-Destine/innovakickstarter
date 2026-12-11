<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Models\KickstartAttempt;
use App\Models\KickstartEntry;
use App\Models\KickstartProblem;
use App\Models\KickstartRound;
use App\Models\KickstartTestSet;
use App\Services\KickstartService;
use Illuminate\Http\Request;
use RuntimeException;

/** IKS Kickstart Rounds for fellows: register, download inputs, upload outputs and code, scoreboard, practice afterwards. */
class KickstartController extends Controller
{
    public function __construct(protected KickstartService $rounds) {}

    public function index(Request $request)
    {
        $track = $request->attributes->get('activeTrack')?->track ?? $request->user()->primaryTrack?->track;
        abort_unless($track, 404);

        $rounds = $this->rounds->roundsFor($track->id);
        $entries = KickstartEntry::where('fellow_id', $request->user()->id)->whereIn('round_id', $rounds->pluck('id'))->get()->keyBy('round_id');
        foreach ($rounds->filter(fn ($r) => $r->hasEnded() && !$r->finalized_at) as $r) {
            $this->rounds->finalize($r);
        }

        return view('fellow.rounds.index', [
            'track' => $track,
            'rounds' => $rounds,
            'entries' => $entries,
            'live' => $rounds->first(fn ($r) => $r->isLive()),
            'upcoming' => $rounds->filter(fn ($r) => $r->state() === 'upcoming')->sortBy('starts_at')->values(),
            'past' => $rounds->filter(fn ($r) => $r->hasEnded() && !$r->is_warmup)->values(),
            'warmup' => $rounds->firstWhere('is_warmup', true),
        ]);
    }

    /** How rounds work, why they matter, and how to prepare: written for the fellow's track. */
    public function guide(Request $request)
    {
        $track = $request->attributes->get('activeTrack')?->track ?? $request->user()->primaryTrack?->track;
        abort_unless($track, 404);
        $rounds = $this->rounds->roundsFor($track->id);

        return view('fellow.rounds.guide', [
            'track' => $track,
            'isData' => $track->slug === 'data-science',
            'warmup' => $rounds->firstWhere('is_warmup', true),
            'next' => $rounds->reject(fn ($r) => $r->is_warmup || $r->hasEnded())->sortBy('starts_at')->first(),
        ]);
    }

    public function show(Request $request, KickstartRound $round)
    {
        $user = $request->user();
        $this->authorizeRound($request, $round);
        if ($round->hasEnded() && !$round->finalized_at) {
            $this->rounds->finalize($round);
            $round->refresh();
        }

        $entry = $this->rounds->entryFor($user, $round);
        $ranked = $entry && in_array($entry->division, ['rookie', 'open'], true);
        $practiceMode = $round->hasEnded();
        $visible = $round->problemsVisible();
        if ($visible) {
            $round->load('problems.testSets');
        }

        $attempts = $entry ? $this->rounds->attemptsFor($entry, $practiceMode)->load('testSet') : collect();
        $standings = $visible ? $this->rounds->standings($round) : collect();

        return view('fellow.rounds.show', [
            'round' => $round,
            'state' => $round->state(),
            'entry' => $entry,
            'ranked' => $ranked,
            'practiceMode' => $practiceMode,
            'divisions' => $this->rounds->allowedDivisions($user, $round),
            'chapter' => $this->rounds->chapterOf($user, $round),
            'problems' => $visible ? $round->problems : collect(),
            'states' => $states = $this->rounds->setStates($attempts),
            // The fellow's own round result per set (after the round, while they practise).
            'rankedStates' => $practiceMode && $ranked ? $this->rounds->setStates($this->rounds->attemptsFor($entry, false)->load('testSet')) : ($ranked ? $states : []),
            'standings' => $standings,
            'myRow' => $entry ? $standings->first(fn ($r) => $r['entry']->id === $entry->id) : null,
        ]);
    }

    public function register(Request $request, KickstartRound $round)
    {
        $this->authorizeRound($request, $round);
        $data = $request->validate([
            'division' => ['required', 'in:rookie,open'],
            'pledge' => ['accepted'],
        ], ['pledge.accepted' => 'Tick the pledge to take part.']);

        try {
            $entry = $this->rounds->register($request->user(), $round, $data['division']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('rounds.show', $round)->with('success', "You're in: {$entry->divisionLabel()} division. Good luck!");
    }

    public function sample(Request $request, KickstartRound $round, KickstartProblem $problem)
    {
        $this->authorizeRound($request, $round);
        abort_unless($problem->round_id === $round->id && $round->problemsVisible() && $problem->sample_input !== null, 404);

        return response($problem->sample_input, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $problem->letter . '-sample.' . $problem->input_extension . '"',
        ]);
    }

    /** Download an input: starts the timer. Answers JSON for the page's timer. */
    public function start(Request $request, KickstartRound $round, KickstartTestSet $set)
    {
        $this->authorizeRound($request, $round);
        $set->loadMissing('problem.testSets');
        abort_unless($set->problem->round_id === $round->id, 404);

        $entry = $round->hasEnded() ? $this->rounds->practiceEntry($request->user(), $round) : $this->rounds->entryFor($request->user(), $round);
        if (!$entry) {
            return response()->json(['message' => 'Register for the round first.'], 422);
        }

        try {
            $attempt = $this->rounds->start($entry, $set);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'attempt' => $attempt->id,
            'download_url' => route('rounds.download', $attempt),
            'submit_url' => route('rounds.submit', $attempt),
            'deadline' => $attempt->deadline_at->toIso8601String(),
            'seconds_left' => $attempt->secondsLeft(),
        ]);
    }

    public function download(Request $request, KickstartAttempt $attempt)
    {
        $attempt->loadMissing('entry', 'testSet.problem');
        abort_unless($attempt->entry->fellow_id === $request->user()->id, 403);
        abort_if(now()->gt($attempt->deadline_at->copy()->addSeconds(KickstartAttempt::GRACE_SECONDS)), 410, 'Time is up for this input.');

        try {
            $data = $this->rounds->inputContents($attempt);
        } catch (RuntimeException $e) {
            abort(404, $e->getMessage());
        }
        $p = $attempt->testSet->problem;
        $name = $p->letter . '-' . $attempt->testSet->kind . '-' . substr($attempt->id, 0, 6) . '.' . $p->input_extension;

        return response($data, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function submit(Request $request, KickstartAttempt $attempt)
    {
        $attempt->loadMissing('entry.round', 'testSet.problem');
        abort_unless($attempt->entry->fellow_id === $request->user()->id, 403);
        $request->validate([
            'output_file' => ['nullable', 'file', 'max:' . intdiv(KickstartService::MAX_OUTPUT_BYTES, 1000)],
            'output_text' => ['nullable', 'string', 'max:' . KickstartService::MAX_OUTPUT_BYTES],
            'source' => ['required', 'file', 'max:' . KickstartService::MAX_SOURCE_KB],
        ], ['source.required' => 'Upload the code you ran (your source file). It is required.']);

        $output = $request->file('output_file') ? (string) file_get_contents($request->file('output_file')->getRealPath()) : (string) $request->input('output_text');
        $back = redirect()->to(route('rounds.show', $attempt->entry->round) . '#problem-' . $attempt->testSet->problem->letter);
        if (trim($output) === '') {
            return $back->with('error', 'Upload your output file (or paste the output).');
        }
        if (str_contains((string) file_get_contents($request->file('source')->getRealPath()), "\0")) {
            return $back->with('error', 'The source must be a text file (your .js, .py, .php, .sql... file), not a binary.');
        }

        try {
            $result = $this->rounds->submit($attempt, $output, $request->file('source'));
        } catch (RuntimeException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with($result['status'] === 'wrong' ? 'error' : 'success', $attempt->testSet->problem->letter . ' ' . $attempt->testSet->label() . ': ' . $result['message']);
    }

    protected function authorizeRound(Request $request, KickstartRound $round): void
    {
        abort_unless($round->published_at && $request->user()->isEnrolledIn($round->track_id), 404);
    }
}
