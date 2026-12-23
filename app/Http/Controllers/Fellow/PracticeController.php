<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Models\PracticeChallenge;
use App\Services\PracticeService;
use App\Support\LessonMarkdown;
use App\Support\TrackExperience;
use Illuminate\Http\Request;

/** Practice Lab: short self-checking SQL, Python and quiz challenges for the fellow's track. */
class PracticeController extends Controller
{
    public function __construct(protected PracticeService $practice) {}

    public function index(Request $request)
    {
        $track = $this->track($request);
        abort_unless($track, 404);

        $fellow = $request->user();
        $flash = app(\App\Services\FlashReviewService::class);
        $cases = app(\App\Services\DetectiveService::class);
        $experience = TrackExperience::for($track);
        $solved = $this->practice->solvedIds($fellow, $track)->flip();
        $tries = $this->practice->tries($fellow, $track);
        $met = $this->practice->met($fellow, $track);
        $labels = collect($experience?->skills() ?? [])->pluck('label', 'key');
        $daily = $this->practice->dailyChallenge($track);

        // The skills of their lessons come first (the newest lesson on top), the others in the order of the track.
        $rank = array_flip(array_values(array_unique([...array_keys($met), ...$labels->keys()->all()])));
        $skills = $this->practice->challenges($track)->groupBy(fn ($c) => $c->skill ?: 'general')->map(fn ($items, $key) => [
            'key' => $key, 'label' => $labels[$key] ?? \Illuminate\Support\Str::headline($key), 'lesson' => $met[$key] ?? null,
            'items' => $items->sortBy(fn ($c) => [$c->difficulty, $c->sort])->map(fn ($c) => ['c' => $c, 'is' => \App\Support\Portal::challenge($c),
                'state' => $solved->has($c->id) ? 'won' : (isset($tries[$c->id]) ? 'tried' : 'new'), 'tries' => $tries[$c->id] ?? 0]),
            'won' => $items->filter(fn ($c) => $solved->has($c->id))->count(),
        ])->sortBy(fn ($s) => $rank[$s['key']] ?? 999)->values();

        $weekly = $cases->caseOfTheWeek($track);
        $days = $this->practice->streakDays($fellow, $track)->flip();
        $monday = now()->startOfWeek();

        return view('fellow.practice.index', [
            'track' => $track, 'experience' => $experience, 'skills' => $skills, 'daily' => $daily,
            'picks' => $this->practice->picks($fellow, $track, $flash->currentChapter($fellow, $track)),
            'stats' => $this->practice->stats($fellow, $track),
            'leaderboard' => $this->practice->leaderboard($track),
            'weekly' => $weekly ? ['case' => $weekly, 'found' => $cases->correctKeys($fellow, $weekly)->intersect(collect($weekly->questions)->pluck('key'))->count(), 'total' => count($weekly->questions)] : null,
            'flashLeft' => $flash->todaysCards($fellow, $track)->count(),
            'week' => collect(range(0, 6))->map(fn ($n) => $monday->copy()->addDays($n))->map(fn ($d) => ['day' => $d->format('l'), 'on' => $days->has($d->toDateString()), 'today' => $d->isToday(), 'later' => $d->isFuture()]),
            'round' => $this->round($track),
        ]);
    }

    /** Kickstart Rounds, in one line: live now, the next one, or past ones to practise. */
    protected function round(\App\Models\Track $track): ?string
    {
        $all = \App\Models\KickstartRound::published()->where('track_id', $track->id)->get();
        if ($all->isEmpty()) {
            return null;
        }
        $ranked = $all->where('is_warmup', false);
        $next = $ranked->reject(fn ($r) => $r->hasEnded())->sortBy('starts_at')->first();
        $past = $ranked->filter(fn ($r) => $r->hasEnded())->count();

        return $next ? ($next->isLive() ? 'A round is live now' : 'Next round: ' . $next->localStart()->format('l j F, H:i') . ', Cameroon time')
            : ($past ? $past . ' past ' . \Illuminate\Support\Str::plural('round', $past) . ' to practise, with solutions' : 'Try the warm-up and read the guide');
    }

    public function show(Request $request, PracticeChallenge $challenge)
    {
        $this->authorizeChallenge($request, $challenge);
        $experience = TrackExperience::for($challenge->track);
        $fellow = $request->user();
        $solved = $this->practice->hasSolved($fellow, $challenge);
        $track = $challenge->track;

        return view('fellow.practice.show', [
            'challenge' => $challenge,
            'experience' => $experience,
            'solved' => $solved,
            'explanation' => $solved ? $challenge->explanation : null,
            'isDaily' => $this->practice->dailyChallenge($track)?->id === $challenge->id,
            'desk' => \App\Support\PracticeDesk::challenge($challenge, $fellow),
            'tries' => $solved ? 0 : \App\Models\PracticeAttempt::where('challenge_id', $challenge->id)->where('fellow_id', $fellow->id)->count(),
            'lesson' => $this->practice->met($fellow, $track)[$challenge->skill] ?? null,
            'next' => $this->practice->after($fellow, $challenge, app(\App\Services\FlashReviewService::class)->currentChapter($fellow, $track)),
        ]);
    }

    public function check(Request $request, PracticeChallenge $challenge)
    {
        $this->authorizeChallenge($request, $challenge);
        $data = $request->validate([
            'canonical' => ['nullable', 'string', 'max:200000'],
            'option' => ['nullable', 'integer', 'min:0', 'max:20'],
            'answer' => ['nullable', 'string', 'max:' . \App\Services\LabCheckService::MAX_ANSWER],
        ]);

        $result = $this->practice->check($request->user(), $challenge, $data);
        $result['explanation_html'] = $result['explanation'] ? (string) LessonMarkdown::render($result['explanation']) : null;
        unset($result['explanation']);

        return response()->json($result);
    }

    public function reveal(Request $request, PracticeChallenge $challenge)
    {
        $this->authorizeChallenge($request, $challenge);
        $explanation = $this->practice->reveal($request->user(), $challenge);
        abort_unless($explanation !== null, 403, 'Try a few more times first.');

        return response()->json(['explanation_html' => (string) LessonMarkdown::render($explanation)]);
    }

    protected function track(Request $request)
    {
        return $request->attributes->get('activeTrack')?->track ?? $request->user()->primaryTrack?->track;
    }

    protected function authorizeChallenge(Request $request, PracticeChallenge $challenge): void
    {
        abort_unless($challenge->is_active && $request->user()->isEnrolledIn($challenge->track_id), 403);
    }
}
