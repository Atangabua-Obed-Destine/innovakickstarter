<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Models\Track;
use App\Models\TrackMilestone;
use App\Services\PathwayService;
use App\Services\RoadService;
use Illuminate\Http\Request;

/**
 * Choosing a pathway (major), optional minors and the stack to build in.
 * Guided by a short quiz and real job-advert demand stored in the track's experience.
 */
class PathwayController extends Controller
{
    public function __construct(protected PathwayService $pathways) {}

    private function track(Request $request): ?Track
    {
        return $request->attributes->get('activeTrack')?->track ?? $request->user()->primaryTrack?->track;
    }

    public function show(Request $request)
    {
        $track = $this->track($request);
        abort_unless($track && $this->pathways->hasPathways($track), 404);
        $fellow = $request->user();
        $chapters = TrackMilestone::where('track_id', $track->id)->where('is_active', true)->orderBy('sequence_order')
            ->with(['curriculumActivities' => fn ($q) => $q->where('is_active', true)->orderBy('sequence_order')])->get();

        return view('fellow.curriculum.pathway', [
            'track' => $track,
            'forks' => array_map(fn ($d) => $this->fork($d, $chapters), $this->pathways->definitions($track)),
            'quiz' => (array) ($track->experience['pathway_quiz'] ?? []),
            'chapters' => $chapters,
            'major' => $this->pathways->major($fellow, $track),
            'minors' => $this->pathways->minors($fellow, $track),
            'stacks' => (array) ($this->pathways->enrolment($fellow, $track)?->stacks ?? []),
            'coreComplete' => $this->pathways->coreComplete($fellow, $track),
        ]);
    }

    /** One pathway as the page shows it: what employers say, what you build, with what, and for which jobs. */
    private function fork(array $d, $chapters): array
    {
        $own = $chapters->filter(fn ($c) => in_array($d['key'], (array) $c->pathways, true))->values();
        // "Asked for in 32 of the 64 real adverts": the same number as a bar.
        preg_match('/(\d+) of the (\d+)/', (string) ($d['demand'] ?? ''), $n);

        return $d + ['stack' => '', 'alternatives' => [], 'summary' => '', 'demand' => '', 'why' => '', 'roles' => [], 'requirements' => '', 'certification' => ''] + [
            'share' => $n && (int) $n[2] ? ['n' => (int) $n[1], 'of' => (int) $n[2]] : null,
            'chapters' => $own->map(fn ($c) => ['title' => RoadService::name($c), 'lessons' => $c->curriculumActivities->count()])->all(),
            'builds' => $own->flatMap(fn ($c) => RoadService::projects($c->curriculumActivities))->unique()->take(4)->values()->all(),
        ];
    }

    public function store(Request $request)
    {
        $track = $this->track($request);
        abort_unless($track && $this->pathways->hasPathways($track), 404);
        $keys = array_column($this->pathways->definitions($track), 'key');
        $data = $request->validate([
            'pathway' => ['required', 'in:' . implode(',', $keys)],
            'minors' => ['nullable', 'array', 'max:6'],
            'minors.*' => ['string', 'max:40'],
            'stack' => ['nullable', 'string', 'max:60'],
        ]);
        $result = $this->pathways->choose($request->user(), $track, $data['pathway'], $data['minors'] ?? []);
        if (!$result['ok']) {
            return back()->with('error', $result['error']);
        }
        $def = $this->pathways->definition($track, $data['pathway']);
        $allowedStacks = array_merge([(string) ($def['stack'] ?? '')], array_map('strval', (array) ($def['alternatives'] ?? [])));
        if (!empty($data['stack']) && in_array($data['stack'], $allowedStacks, true)) {
            $enrolment = $this->pathways->enrolment($request->user(), $track);
            $enrolment->forceFill(['stacks' => array_merge((array) ($enrolment->stacks ?? []), [$data['pathway'] => $data['stack']])])->save();
        }
        app(\App\Services\FellowActivityService::class)->record($request->user(), 'orientation');

        return redirect()->route('curriculum.index')->with('success', 'Your pathway is set: ' . ($def['title'] ?? $data['pathway']) . '. You can change it or add minors any time.');
    }
}
