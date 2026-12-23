<?php

namespace App\Http\Controllers;

use App\Models\InterviewSession;
use App\Models\Notification;
use App\Models\TrackFeedEvent;
use App\Services\CoachService;
use App\Services\GrowthService;
use App\Services\HomeService;
use App\Services\PracticeService;
use App\Services\TodayService;
use App\Support\TrackExperience;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard Controller
 * 
 * Handles the fellow dashboard with Career Capital overview,
 * recent activities, upcoming interviews, and progress tracking.
 * 
 * @author IKS Engineering Team
 * @version 1.0
 */
class DashboardController extends Controller
{
    /** The "Next" button: straight to the fellow's next open task for today, or to the list when nothing is open. */
    public function nextTask(Request $request, TodayService $today): RedirectResponse
    {
        $track = ($request->attributes->get('activeTrack') ?? $request->user()->activeTrack())?->track;
        $next = $today->plan($request->user(), $track)['next'] ?? null;
        // Nothing of the track was opened yet: open the first chapter, then go straight to its first lesson.
        if ($track && ($next['url'] ?? null) === route('today.next')) {
            app(\App\Services\CurriculumService::class)->initializeFellowCurriculum($request->user(), $track);

            return redirect()->to(app(\App\Services\CurriculumPageService::class)->stepFor($request->user(), $track)['url'] ?? route('curriculum.index'));
        }

        return $next ? redirect()->to($next['url']) : redirect()->to(route('dashboard') . '#today')->with('info', 'Nothing is left on your list today. Well done!');
    }

    /** The home page: today first, then where the fellow stands. Everything about growth is on My growth. */
    public function index(Request $request, TodayService $today, HomeService $home, CoachService $coach): View
    {
        $user = $request->user();
        $fellowTrack = $request->attributes->get('activeTrack') ?? $user->activeTrack();
        $track = $fellowTrack?->track;
        $unpaid = \App\Models\Fee::where('fellow_id', $user->id)->whereNotIn('status', [\App\Models\Fee::STATUS_PAID, \App\Models\Fee::STATUS_WAIVED])
            ->whereColumn('amount_paid', '<', 'amount_total')->orderBy('final_due_date')->get();
        $session = \App\Models\AttendanceSession::where('status', 'active')->first();
        $plan = $today->plan($user, $track);
        $insights = $track ? $coach->insights($user, $track) : [];
        $streak = $track ? app(PracticeService::class)->stats($user, $track)['streak'] : 0;

        return view('dashboard.index', [
            'user' => $user, 'fellowTrack' => $fellowTrack, 'track' => $track, 'experience' => TrackExperience::for($track),
            'today' => $plan, 'yesterday' => $plan ? $today->yesterday($user, $track) : null, 'insights' => $insights, 'streak' => $streak,
            'kickLines' => $home->kick($user, $plan, $insights, $streak),
            'moment' => $track ? $coach->moment($user, $track) : null,
            'chapter' => $track ? $home->chapter($user, $track) : null, 'days' => $home->days($user), 'week' => $home->week($user), 'level' => $track ? $home->level($user, $track) : null,
            'managerLine' => $track ? app(GrowthService::class)->line($user, $track) : null,
            'feed' => $track ? TrackFeedEvent::with('fellow:id,name,avatar_url')->withCount('kudos')->withExists(['kudos as given_kudos' => fn ($q) => $q->where('fellow_id', $user->id)])
                ->where('track_id', $track->id)->whereHas('fellow', fn ($q) => $q->where('show_in_track_feed', true))->latest()->limit(5)->get() : collect(),
            'interview' => InterviewSession::where('fellow_id', $user->id)->upcoming()->with('track')->first(),
            'unpaid' => $unpaid, 'internship' => $user->internshipProfile, 'pod' => $user->activeMentorshipPod()?->loadMissing('lead'),
            'attendanceSession' => $session,
            'attendanceRecord' => $session ? \App\Models\AttendanceRecord::where('session_id', $session->id)->where('fellow_id', $user->id)->first() : null,
            'requested' => $user->fellowTracks()->with('track')->awaitingReview()->orderByDesc('requested_at')->get(),
        ]);
    }

    /**
     * Get dashboard stats via AJAX for real-time updates.
     */
    public function stats(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $activeTrack = $request->attributes->get('activeTrack') ?? $user->activeTrack();

        return response()->json([
            'score' => $activeTrack?->score ?? 0,
            'tier' => $activeTrack?->tier ?? 'rookie',
            'total_points' => $activeTrack?->total_points_earned ?? 0,
            'pending_activities' => $user->activities()->where('status', 'pending')->count(),
            'upcoming_interviews' => InterviewSession::where('fellow_id', $user->id)->upcoming()->count(),
            'unread_notifications' => Notification::where('user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }
}
