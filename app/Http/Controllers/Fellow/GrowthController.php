<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Services\GrowthService;
use App\Support\TrackExperience;
use Illuminate\Http\Request;

/** "My growth": where the fellow stands in their track, what changed, and how to step up. */
class GrowthController extends Controller
{
    public function index(Request $request, GrowthService $growth)
    {
        $track = $request->attributes->get('activeTrack')?->track ?? $request->user()->primaryTrack?->track;
        if (!$track) {
            return redirect()->route('dashboard')->with('warning', 'Choose a track first, then your growth page opens.');
        }

        return view('fellow.growth', ['track' => $track, 'experience' => TrackExperience::for($track), 'g' => $growth->page($request->user(), $track)]);
    }

    /** The fellow moves their goal month: a goal that no longer fits helps nobody. */
    public function goal(Request $request, GrowthService $growth)
    {
        $track = $request->attributes->get('activeTrack')?->track ?? $request->user()->primaryTrack?->track;
        abort_unless($track, 404);
        $month = $request->validate(['goal_month' => ['required', 'date_format:Y-m', 'after_or_equal:' . now()->format('Y-m'), 'before:' . now()->addYears(3)->format('Y-m')]])['goal_month'];
        $growth->moveGoal($request->user(), $track, $month);

        return redirect()->route('growth.index')->with('success', 'Your goal is now ' . \Carbon\Carbon::createFromFormat('Y-m-d', $month . '-01')->format('F Y') . '.');
    }
}
