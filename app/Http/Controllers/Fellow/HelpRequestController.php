<?php

namespace App\Http\Controllers\Fellow;

use App\Enums\CurriculumStatus;
use App\Http\Controllers\Controller;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\HelpRequest;
use App\Models\Notification;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Services\Bubble\Bubble;
use App\Services\Bubble\FellowBubble;
use App\Services\FellowActivityService;
use App\Services\MentorService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** "Ask a human": questions from fellows to the I-NNOVA team. */
class HelpRequestController extends Controller
{
    public function index(Request $request)
    {
        $fellow = $request->user();
        $track = ($request->attributes->get('activeTrack') ?? $fellow->primaryTrack)?->track;
        $lesson = $track ? FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereIn('status', [CurriculumStatus::IN_PROGRESS->value, CurriculumStatus::REJECTED->value])
            ->whereHas('curriculumActivity', fn ($q) => $q->where('track_id', $track->id))->with('curriculumActivity:id,title')->latest('updated_at')->first()?->curriculumActivity : null;

        $requests = HelpRequest::where('fellow_id', $fellow->id)->with('activity:id,title', 'answerer:id,name')->latest()->get();
        if (!$request->session()->has('impersonate_original_id')) {
            // The answers stand on this page: the bubble does not have to bring them again.
            Bubble::putAway($fellow, $requests->where('status', 'answered')->map(fn ($h) => FellowBubble::answerKey($h))->all());
        }

        return view('fellow.help.index', [
            'requests' => $requests,
            'about' => $lesson ? $lesson->only(['id', 'title']) : null,
            'mentor' => $track ? app(MentorService::class)->persona($track) : null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:15', 'max:2000'],
            'activity_id' => ['nullable', 'string', 'max:64'],
            'step_key' => ['nullable', 'string', 'max:120'],
        ], ['question.min' => 'Tell the team a bit more (at least 15 characters): what you tried and where you are stuck.']);
        $fellow = $request->user();
        if (HelpRequest::where('fellow_id', $fellow->id)->where('created_at', '>=', now()->startOfDay())->count() >= 5) {
            return response()->json(['ok' => false, 'error' => 'You have sent 5 questions today. The team will answer them soon.'], 429);
        }
        $activity = !empty($data['activity_id']) ? TrackCurriculumActivity::find($data['activity_id']) : null;
        $help = HelpRequest::create([
            'fellow_id' => $fellow->id,
            'track_id' => $activity?->track_id ?? FellowTrack::where('fellow_id', $fellow->id)->where('is_primary', true)->value('track_id'),
            'curriculum_activity_id' => $activity?->id, 'step_key' => $data['step_key'] ?? null, 'question' => trim($data['question']),
        ]);
        app(FellowActivityService::class)->record($fellow, 'help');
        foreach (User::role('admin')->get() as $admin) {
            $note = Notification::send($admin, Notification::TYPE_NEW_MESSAGE, "🙋 {$fellow->name} asked for help",
                Str::limit(($activity ? "[{$activity->title}] " : '') . $help->question, 180), ['action_url' => route('admin.support.index', ['tab' => 'help']), 'action_label' => 'Answer']);
            app(\App\Services\WhatsApp\Notices::class)->follow($note, 'admin_help', [\App\Services\Bubble\Bubble::first($fellow->name)], ['subject' => "help:{$help->id}"]);
        }

        return response()->json(['ok' => true, 'message' => 'Sent! The team will answer here and in your notifications.', 'url' => route('help.index')]);
    }
}
