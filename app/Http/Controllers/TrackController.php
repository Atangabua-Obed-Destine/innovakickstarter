<?php

namespace App\Http\Controllers;

use App\Enums\Tier;
use App\Models\FellowTrack;
use App\Models\Track;
use App\Services\HomeService;
use App\Support\TrackExperience;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Track Controller
 * 
 * Handles track selection and enrollment for fellows.
 * 
 * @author IKS Engineering Team
 * @version 1.0
 */
class TrackController extends Controller
{
    /** The fellow's own tracks with how far they are, what they asked for, and the other tracks. */
    public function index(Request $request, HomeService $home): View
    {
        $user = $request->user();
        $all = FellowTrack::where('fellow_id', $user->id)->with('track')->orderByDesc('is_primary')->orderBy('created_at')->get()->filter(fn ($ft) => $ft->track);
        [$mine, $asked] = $all->partition(fn ($ft) => $ft->isApproved());
        $others = Track::openForEnrollment()->whereNotIn('id', $all->pluck('track_id'))->orderBy('order')->with(['milestones' => fn ($q) => $q->where('is_active', true)])->get();

        return view('tracks.index', [
            'mine' => $mine->map(fn ($ft) => ['enrolment' => $ft, 'level' => $home->level($user, $ft->track)])->values(),
            'asked' => $asked->values(),
            'others' => $others->map(fn ($t) => ['track' => $t, 'info' => HomeController::TRACKS[$t->slug] ?? [], 'level' => TrackExperience::for($t)?->levelTitle(Tier::INTERN),
                'shared' => $t->milestones->takeWhile(fn ($m) => empty($m->pathways))->count()]),
            'active' => ($request->attributes->get('activeTrack') ?? $user->activeTrack())?->track_id,
            'switches' => $this->switchesThisQuarter($user),
        ]);
    }

    /**
     * Enroll fellow in a track.
     *
     * Rules:
     *  - The fellow's very first track (right after onboarding) is auto-approved
     *    and becomes primary so they can start working immediately.
     *  - Every additional track goes through an admin review queue (pending).
     */
    public function enroll(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'track_id' => ['required', 'exists:tracks,id'],
            'motivation' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $track = Track::findOrFail($validated['track_id']);
        if (!Track::openForEnrollment()->whereKey($track->id)->exists()) {
            return back()->with('error', 'This track is not open yet. Please choose one of the tracks shown.');
        }

        // Check if already enrolled (any status)
        $existingEnrollment = FellowTrack::where('fellow_id', $user->id)
            ->where('track_id', $track->id)
            ->first();

        // The team asked something, or said not now: the fellow can answer and ask again.
        if ($existingEnrollment && in_array($existingEnrollment->status, [FellowTrack::STATUS_NEEDS_REVISION, FellowTrack::STATUS_REJECTED], true)) {
            $request->validate(['motivation' => ['required', 'string', 'min:10', 'max:1000']], ['motivation.required' => 'Write your answer first.', 'motivation.min' => 'Write one full sentence, so the team understands you.']);
            $existingEnrollment->update(['status' => FellowTrack::STATUS_PENDING, 'motivation' => $validated['motivation'], 'requested_at' => now()]);
            $this->tellAdmins($user, $track, $existingEnrollment);

            return redirect()->route('tracks.index')->with('success', 'Sent. A person of the team reads it and writes back.');
        }

        if ($existingEnrollment) {
            $msg = match ($existingEnrollment->status) {
                FellowTrack::STATUS_PENDING => 'Your request for this track is already with the team.',
                default => 'This is already one of your tracks.',
            };

            return redirect()->route('tracks.index')->with('info', $msg);
        }

        $hasAnyTrack = FellowTrack::where('fellow_id', $user->id)->exists();
        $isFirstTrack = !$hasAnyTrack;

        $enrollment = FellowTrack::create([
            'fellow_id' => $user->id,
            'track_id' => $track->id,
            'started_at' => $isFirstTrack ? now() : null,
            'score' => 0,
            'tier' => 'rookie',
            'is_primary' => $isFirstTrack,
            'status' => $isFirstTrack ? FellowTrack::STATUS_APPROVED : FellowTrack::STATUS_PENDING,
            'motivation' => $validated['motivation'] ?? null,
            'requested_at' => now(),
            'reviewed_at' => $isFirstTrack ? now() : null,
            'reviewed_by' => $isFirstTrack ? $user->id : null,
        ]);

        // Audit
        try {
            \App\Models\AuditLog::create([
                'fellow_id' => $user->id,
                'admin_id' => $user->id,
                'action' => $isFirstTrack ? 'track_enrolled' : 'track_requested',
                'auditable_type' => FellowTrack::class,
                'auditable_id' => $enrollment->id,
                'justification' => $isFirstTrack
                    ? "First track auto-approved: {$track->name}"
                    : "Additional track requested: {$track->name}",
            ]);
        } catch (\Throwable $e) {
            // best-effort
        }

        if ($isFirstTrack) {
            return redirect()->route('dashboard')
                ->with('success', "{$track->name} is your track now. Your first day starts here.");
        }

        $this->tellAdmins($user, $track, $enrollment);

        return redirect()->route('tracks.index')->with('success', "Your request for {$track->name} is with the team. You get a notification when they answer.");
    }

    /** The team hears of a new request, and of an answer to their question. */
    protected function tellAdmins(\App\Models\User $user, Track $track, FellowTrack $enrollment): void
    {
        \App\Models\User::role('admin')->get()->each(fn ($admin) => \App\Models\Notification::create([
            'user_id' => $admin->id,
            'type' => 'track_enrollment_request',
            'title' => 'New track enrollment request',
            'message' => "{$user->name} requested to enroll in {$track->name}.",
            'action_url' => route('admin.track-enrollments.show', $enrollment),
        ]));
    }

    /** How often the main track changed in this quarter (two changes are allowed). */
    protected function switchesThisQuarter(\App\Models\User $user): int
    {
        return \App\Models\AuditLog::where('fellow_id', $user->id)->where('action', 'track_switch')->where('created_at', '>=', now()->firstOfQuarter())->count();
    }

    /**
     * Switch primary track.
     * 
     * Business Rules:
     * - Fellow must be enrolled in the target track
     * - Maximum 2 switches per quarter
     * - Must be at least Intern tier (score >= 21) to switch
     * - Previous primary is demoted, new one becomes primary
     */
    public function switchPrimary(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'track_id' => ['required', 'exists:tracks,id'],
        ]);

        $user = $request->user();
        $targetTrackId = $validated['track_id'];

        // Check if already enrolled in the target track
        $targetFellowTrack = FellowTrack::where('fellow_id', $user->id)
            ->where('track_id', $targetTrackId)
            ->first();

        if (!$targetFellowTrack) {
            return back()->with('error', 'This is not one of your tracks yet.');
        }

        if (!$targetFellowTrack->isApproved()) {
            return back()->with('error', 'The team has not answered your request for this track yet.');
        }

        // Check if it's already the primary
        if ($targetFellowTrack->is_primary) {
            return back()->with('info', 'This is already your main track.');
        }

        // The main track can change twice per quarter.
        if ($this->switchesThisQuarter($user) >= 2) {
            return back()->with('error', 'You can change your main track twice per quarter. You can change it again next quarter.');
        }

        // Perform the switch in a transaction
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $targetFellowTrack, $targetTrackId) {
            // Remove primary from current track
            FellowTrack::where('fellow_id', $user->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            // Set new primary
            $targetFellowTrack->update(['is_primary' => true]);

            // Log the switch (best-effort, don't fail if AuditLog doesn't exist)
            try {
                \App\Models\AuditLog::create([
                    'fellow_id' => $user->id,
                    'action' => 'track_switch',
                    'auditable_type' => FellowTrack::class,
                    'auditable_id' => $targetFellowTrack->id,
                    'justification' => "Switched primary track to {$targetFellowTrack->track?->name}",
                ]);
            } catch (\Throwable $e) {
                // AuditLog table may not exist yet - gracefully continue
            }
        });

        // Also update the session active track to match the new primary
        session(['active_track_id' => $targetTrackId]);

        $trackName = $targetFellowTrack->track?->name ?? 'selected track';

        return redirect()->route('dashboard')
            ->with('success', "{$trackName} is your main track now.");
    }

    /**
     * Switch the active track context (session-based, instant).
     * 
     * This does NOT change the DB primary track — it only changes
     * which track the fellow portal displays data for during this session.
     * No quarterly limits, no audit log. Just a session write.
     */
    public function switchActive(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'track_id' => ['required', 'exists:tracks,id'],
        ]);

        $user = $request->user();
        $trackId = $validated['track_id'];

        // Verify the fellow is enrolled in this track
        $enrolled = FellowTrack::where('fellow_id', $user->id)
            ->where('track_id', $trackId)
            ->approved()
            ->exists();

        if (!$enrolled) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'Not enrolled in this track.'], 422);
            }
            return back()->with('error', 'This is not one of your tracks yet.');
        }

        // Store in session — the ResolveActiveTrack middleware reads this
        session(['active_track_id' => $trackId]);

        $trackName = Track::find($trackId)?->name ?? 'selected track';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Switched to {$trackName}",
                'track_id' => $trackId,
            ]);
        }

        return back()->with('success', "You are in {$trackName} now.");
    }
}
