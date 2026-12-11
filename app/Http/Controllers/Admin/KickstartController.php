<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KickstartAttempt;
use App\Models\KickstartEntry;
use App\Models\KickstartInput;
use App\Models\KickstartRound;
use App\Services\AnnouncementService;
use App\Services\AuditService;
use App\Services\KickstartService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Admin side of Kickstart Rounds: review problems, schedule, publish, announce, results, copy checks, verification. */
class KickstartController extends Controller
{
    public function __construct(protected KickstartService $rounds) {}

    public function index()
    {
        $rounds = KickstartRound::with('track:id,name')->withCount(['entries' => fn ($q) => $q->whereIn('division', ['rookie', 'open'])])
            ->orderByDesc('starts_at')->get();

        return view('admin.rounds.index', ['rounds' => $rounds]);
    }

    public function show(KickstartRound $round)
    {
        $round->load('track', 'problems.testSets');
        $variants = KickstartInput::whereIn('test_set_id', $round->problems->flatMap->testSets->pluck('id'))
            ->selectRaw('test_set_id, count(*) as n')->groupBy('test_set_id')->pluck('n', 'test_set_id');
        $flags = KickstartAttempt::whereIn('entry_id', $round->entries()->select('id'))->where('is_practice', false)
            ->where('similarity', '>=', KickstartService::SIMILARITY_FLAG * 100)->with('similarTo.entry.fellow:id,name', 'entry.fellow:id,name', 'testSet.problem')->get();
        $ranked = KickstartAttempt::whereIn('entry_id', $round->entries()->select('id'))->where('is_practice', false)->exists();

        return view('admin.rounds.show', [
            'round' => $round,
            'variants' => $variants,
            'standings' => $this->rounds->standings($round, true),
            'disqualified' => $round->entries()->whereNotNull('disqualified_at')->with('fellow:id,name')->get(),
            'flags' => $flags,
            'locked' => $ranked,
            'attemptsByEntry' => KickstartAttempt::whereIn('entry_id', $round->entries()->select('id'))->where('is_practice', false)
                ->whereNotNull('source_path')->with('testSet.problem')->get()->groupBy('entry_id'),
        ]);
    }

    public function update(Request $request, KickstartRound $round)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:30', 'max:600'],
            'rookie_max_chapter' => ['required', 'integer', 'min:1', 'max:20'],
            'intro' => ['nullable', 'string', 'max:5000'],
        ]);
        $startsAt = Carbon::parse($data['starts_at'], KickstartRound::TIMEZONE)->utc();
        if ($round->state() !== 'draft' && $round->state() !== 'upcoming' && !$startsAt->eq($round->starts_at)) {
            return back()->with('error', 'The round has started: its time can no longer change.');
        }

        $round->update([...$data, 'starts_at' => $startsAt]);
        app(AuditService::class)->log('kickstart.updated', $request->user(), $round, 'Round settings saved', ['starts_at' => $startsAt->toIso8601String()]);

        return back()->with('success', 'Round saved.');
    }

    public function publish(KickstartRound $round)
    {
        $round->loadMissing('problems.testSets');
        $missing = $round->problems->flatMap->testSets->filter(fn ($s) => !KickstartInput::where('test_set_id', $s->id)->exists());
        if ($round->problems->isEmpty() || $missing->isNotEmpty()) {
            return back()->with('error', 'Every test set needs inputs before the round can be published.');
        }
        if ($round->starts_at->isPast()) {
            return back()->with('error', 'Set a start time in the future first.');
        }
        $round->update(['published_at' => now()]);
        app(AuditService::class)->log('kickstart.published', auth()->user(), $round, 'Round published');

        return back()->with('success', 'Published: fellows of the track can see the round and register. Use "Announce" to tell them.');
    }

    public function unpublish(KickstartRound $round)
    {
        if ($round->entries()->exists() || $round->state() !== 'upcoming') {
            return back()->with('error', 'Fellows have registered or the round has started: it can no longer be unpublished. Move its start time instead.');
        }
        $round->update(['published_at' => null]);

        return back()->with('success', 'Back to draft.');
    }

    public function announce(Request $request, KickstartRound $round)
    {
        abort_unless($round->state() === 'upcoming', 422, 'Only an upcoming round can be announced.');
        $start = $round->localStart()->format('l j F, H:i');
        $a = app(AnnouncementService::class)->send($request->user(), 'track', $round->track_id, $round->title . ': ' . $start . ' WAT',
            "A new Kickstart Round is coming: 3 hours, 4 problems (A to D), ranked in two divisions (Rookie up to chapter {$round->rookie_max_chapter}, and Open). "
            . "You solve on your own computer and upload your output and code before each timer ends. Top 3 of each division win a badge. Register now and read how it works.",
            \App\Models\Announcement::KIND_MESSAGE, route('rounds.show', $round), 'Register');

        return back()->with('success', 'Announced to ' . $a->recipients()->count() . ' fellows (pop-up and bell).');
    }

    public function finalize(KickstartRound $round)
    {
        if (!$this->rounds->finalize($round, true)) {
            return back()->with('error', 'The round must have ended (plus one minute) first.');
        }

        return back()->with('success', 'Results recalculated: ranks, copy check and badges are up to date.');
    }

    public function verify(Request $request, KickstartEntry $entry)
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:2000']]);
        $entry->update(['verified_at' => now(), 'verified_by' => $request->user()->id, 'verification_note' => $data['note']]);
        app(AuditService::class)->log('kickstart.verified', $request->user(), $entry, 'Verified after explaining their solutions', ['fellow_id' => $entry->fellow_id]);

        return back()->with('success', $entry->fellow->name . ' is verified for this round.');
    }

    public function unverify(KickstartEntry $entry)
    {
        $entry->update(['verified_at' => null, 'verified_by' => null]);

        return back()->with('success', 'Verification removed.');
    }

    public function disqualify(Request $request, KickstartEntry $entry)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:15', 'max:2000']]);
        $entry->update(['disqualified_at' => now(), 'disqualified_reason' => $data['reason'], 'verified_at' => null]);
        app(AuditService::class)->log('kickstart.disqualified', $request->user(), $entry, $data['reason'], ['fellow_id' => $entry->fellow_id]);
        $this->rounds->finalize($entry->round, true);

        return back()->with('success', $entry->fellow->name . ' was disqualified; ranks and badges are recalculated.');
    }

    public function reinstate(KickstartEntry $entry)
    {
        $entry->update(['disqualified_at' => null, 'disqualified_reason' => null]);
        $this->rounds->finalize($entry->round, true);

        return back()->with('success', $entry->fellow->name . ' is back in the ranking.');
    }

    public function source(KickstartAttempt $attempt)
    {
        abort_unless($attempt->source_path, 404);

        return response((string) Storage::disk('local')->get($attempt->source_path), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
