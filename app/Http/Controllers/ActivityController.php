<?php

namespace App\Http\Controllers;

use App\Enums\ActivityStatus;
use App\Models\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Work a fellow logged before the curriculum existed. It still counts in Career Capital, so they can look
 * back at it; nothing new is logged here: work goes in a lesson, a talk goes in Presentations.
 */
class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $status = ActivityStatus::tryFrom((string) $request->query('status'));
        $all = $request->user()->activities()->with('track')->orderByDesc('created_at')->get();

        return view('activities.index', ['activities' => $status ? $all->where('status', $status) : $all, 'counts' => $all->countBy(fn ($a) => $a->status->value), 'total' => $all->count(), 'status' => $status]);
    }

    /** Links in older notifications: the piece of work opens in the list. */
    public function show(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($activity->fellow_id === $request->user()->id, 403);

        return redirect()->to(route('activities.index') . '#work-' . $activity->id);
    }
}
