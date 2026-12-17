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
}
