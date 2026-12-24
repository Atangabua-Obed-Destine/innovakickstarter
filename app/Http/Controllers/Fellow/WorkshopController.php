<?php

namespace App\Http\Controllers\Fellow;

use App\Enums\CurriculumStatus;
use App\Http\Controllers\Controller;
use App\Models\FellowCurriculumProgress;
use App\Models\TrackCurriculumActivity;
use App\Services\LessonToolService;
use App\Services\MentorService;
use App\Services\WorkshopService;
use App\Support\Portal;
use Illuminate\Http\Request;

/** The guided workshop of a lesson. */
class WorkshopController extends Controller
{
    public function __construct(protected WorkshopService $workshops) {}

    public function show(Request $request, TrackCurriculumActivity $activity)
    {
        $workshop = WorkshopService::of($activity);
        abort_unless($workshop && $activity->is_active, 404);
        $fellow = $request->user();
        if (!$fellow->isEnrolledIn($activity->track_id)) {
            return redirect()->route('curriculum.index')->with('error', 'You are not enrolled in this track.');
        }
        $lesson = route('curriculum.activity.show', $activity);
        if (!$this->isOpen($request, $activity)) {
            return redirect($lesson)->with('info', 'The workshop opens when you press Start.');
        }
        $run = $this->workshops->run($fellow, $activity);

        return view('fellow.curriculum.workshop', [
            'activity' => $activity, 'workshop' => $workshop, 'track' => $activity->track, 'mentor' => app(MentorService::class)->persona($activity->track),
            'back' => $lesson . (($step = LessonToolService::stepOf($activity, 'workshop')) ? '#step-' . str_replace(':', '-', $step) : ''),
            'config' => WorkshopService::page($workshop, $fellow->first_name) + [
                'save' => route('curriculum.activity.workshop.save', $activity), 'keep' => "iks-wk-{$fellow->id}-{$activity->id}",
                'run' => $run ? ['round' => $run->round, 'at' => $run->at, 'done' => $run->done, 'code' => $run->code, 'tries' => (object) $run->tries, 'game' => $run->game, 'finished' => (bool) $run->finished_at, 't' => $run->updated_at->getTimestampMs()] : null,
            ],
        ]);
    }

    public function save(Request $request, TrackCurriculumActivity $activity)
    {
        $workshop = WorkshopService::of($activity);
        abort_unless($workshop && $this->isOpen($request, $activity), 404);
        $data = $request->validate([
            'round' => ['required', 'integer', 'min:1', 'max:500'], 'at' => ['nullable', 'string', 'max:40'], 'done' => ['present', 'array', 'max:100'], 'done.*' => ['string', 'max:40'],
            'code' => ['nullable', 'string', 'max:20000'], 'tries' => ['nullable', 'array', 'max:100'], 'tries.*.wrong' => ['nullable', 'integer', 'min:0', 'max:999'], 'tries.*.shown' => ['nullable', 'boolean'],
            'game' => ['nullable', 'array'], 'game.found' => ['required_with:game', 'integer', 'min:0', 'max:50'], 'game.of' => ['required_with:game', 'integer', 'min:1', 'max:50'],
            'game.seconds' => ['required_with:game', 'integer', 'min:0', 'max:36000'], 'game.missed' => ['nullable', 'array', 'max:50'], 'game.missed.*' => ['string', 'max:40'],
        ]);
        $data['game'] = isset($data['game']) ? ['missed' => array_values(array_intersect($data['game']['missed'] ?? [], array_keys($workshop['ideas'])))] + $data['game'] : null;

        return response()->json(['ok' => true] + $this->workshops->save($request->user(), $activity, $workshop, ['tries' => $data['tries'] ?? []] + $data + ['at' => null, 'code' => null]));
    }

    /** The team tries a workshop out: the same page, and nothing is saved on the server. */
    public function tryOut(string $key)
    {
        abort_unless($workshop = WorkshopService::get($key), 404);

        return view('fellow.curriculum.workshop', ['activity' => null, 'workshop' => $workshop, 'track' => null, 'mentor' => null, 'back' => route('admin.dashboard'),
            'config' => WorkshopService::page($workshop, request()->user()?->first_name) + ['save' => null, 'keep' => "iks-wk-try-{$key}", 'run' => null]]);
    }

    protected function isOpen(Request $request, TrackCurriculumActivity $activity): bool
    {
        $status = FellowCurriculumProgress::where('fellow_id', $request->user()->id)->where('curriculum_activity_id', $activity->id)->first()?->status;

        return $status && !in_array($status, [CurriculumStatus::LOCKED, CurriculumStatus::AVAILABLE], true);
    }
}
