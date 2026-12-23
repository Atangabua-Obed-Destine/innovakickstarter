<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Notification;

class MentorshipPodController extends Controller
{
    /**
     * Show the fellow's mentorship pod.
     */
    public function show()
    {
        $user = auth()->user();
        $pod = $user->activeMentorshipPod();

        if (!$pod) {
            return redirect()->route('dashboard')->with('error', 'You are not in a pod right now.');
        }

        $pod->load(['track', 'lead', 'activeMembers.fellow']);
        $home = app(\App\Services\HomeService::class);
        $people = $pod->activeMembers->pluck('fellow')->filter();
        $done = \App\Models\FellowCurriculumProgress::whereIn('fellow_id', $people->pluck('id'))->where('status', \App\Enums\CurriculumStatus::COMPLETED->value)
            ->where('completed_at', '>=', now()->startOfWeek())->selectRaw('fellow_id, count(*) as n')->groupBy('fellow_id')->pluck('n', 'fellow_id');
        $last = \App\Models\TrackFeedEvent::where('track_id', $pod->track_id)->whereIn('fellow_id', $people->where('show_in_track_feed', true)->pluck('id'))
            ->withCount('kudos')->withExists(['kudos as given_kudos' => fn ($q) => $q->where('fellow_id', $user->id)])->latest()->get()->groupBy('fellow_id')->map->first();

        // The lead first, then by name: a pod is a team, not a race.
        $members = $people->sortBy(fn ($f) => [$pod->isLead($f) ? 0 : 1, $f->name])->map(fn ($f) => [
            'user' => $f, 'me' => $f->id === $user->id, 'lead' => $pod->isLead($f), 'level' => $home->level($f, $pod->track)['name'],
            'week' => $home->week($f), 'lessons' => (int) ($done[$f->id] ?? 0), 'last' => $last->get($f->id),
        ])->values();

        return view('fellow.mentorship-pod.show', ['pod' => $pod, 'isLead' => $pod->isLead($user), 'members' => $members, 'track' => $pod->track]);
    }

    /**
     * Update the pod's branding (Lead only).
     */
    public function updateBranding(Request $request)
    {
        $user = auth()->user();
        $pod = $user->activeMentorshipPod();

        if (!$pod || !$pod->isLead($user)) {
            return response()->json(['message' => 'Unauthorized. Only the Pod Lead can update branding.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'nickname' => ['nullable', 'string', 'max:50'],
            'emoji' => ['nullable', 'string', 'max:20'],
            'color' => ['nullable', 'string', 'regex:/^#[a-fA-F0-9]{6}$/'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $isFirstTimeNaming = empty($pod->name);

        $pod->update($validated);

        // Notify other members if it's the first time naming
        if ($isFirstTimeNaming) {
            $otherMemberIds = $pod->activeMembers()
                ->where('fellow_id', '!=', $user->id)
                ->pluck('fellow_id');
                
            foreach ($otherMemberIds as $memberId) {
                Notification::create([
                    'user_id' => $memberId,
                    'type' => 'pod_named',
                    'title' => 'Your pod has a name',
                    'message' => "Your pod is called {$pod->display_name} now. Have a look.",
                    'icon' => 'users',
                    'color' => 'primary',
                    'action_url' => route('mentorship-pod.show'),
                    'action_text' => 'See your pod',
                ]);
            }
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Pod branding updated successfully.', 'pod' => $pod]);
        }

        return back()->with('success', 'Your team page is saved.');
    }
}
