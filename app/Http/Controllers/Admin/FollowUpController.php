<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Cohort;
use App\Models\FellowNote;
use App\Models\FellowSanction;
use App\Models\Track;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\SanctionService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Following fellows up: follow-up reminders from notes, pop-up messages with read
 * receipts, and the sanctions ladder.
 */
class FollowUpController extends Controller
{
    public function __construct(protected AnnouncementService $announcements, protected SanctionService $sanctions) {}

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['follow-ups', 'messages', 'sanctions'], true) ? $request->query('tab') : 'follow-ups';
        $mine = $request->query('mine') === '1';

        return view('admin.follow-up.index', [
            'tab' => $tab,
            'mine' => $mine,
            'followUps' => FellowNote::with('fellow:id,name,email', 'author:id,name')->openFollowUps()
                ->when($mine, fn ($q) => $q->where('author_id', $request->user()->id))
                ->orderBy('follow_up_on')->limit(200)->get(),
            'recentlyDone' => FellowNote::with('fellow:id,name', 'doneBy:id,name')->whereNotNull('follow_up_done_at')
                ->where('follow_up_done_at', '>=', now()->subDays(14))->latest('follow_up_done_at')->limit(20)->get(),
            'messages' => Announcement::with('sender:id,name')->withCount(['recipients as acknowledged_count' => fn ($q) => $q->whereNotNull('acknowledged_at')])
                ->where('kind', '!=', Announcement::KIND_SANCTION)->latest('id')->paginate(25, ['*'], 'page')->withQueryString(),
            'sanctionsInForce' => FellowSanction::with('fellow:id,name,email', 'issuer:id,name')->inForce()->where('level', '!=', FellowSanction::WARNING)->latest('id')->get(),
            'recentSanctions' => FellowSanction::with('fellow:id,name', 'issuer:id,name', 'lifter:id,name')->latest('id')->limit(40)->get(),
            'tracks' => Track::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'cohorts' => Cohort::orderByDesc('created_at')->limit(30)->get(['id', 'name']),
        ]);
    }

    public function sendMessage(Request $request)
    {
        $data = $request->validate([
            'audience' => ['required', Rule::in(AnnouncementService::AUDIENCES)],
            'audience_id' => ['nullable', 'string', 'max:40', Rule::requiredIf(fn () => $request->input('audience') !== 'all')],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'body' => ['required', 'string', 'min:10', 'max:4000'],
            'action_url' => ['nullable', 'url', 'max:500'],
            'action_label' => ['nullable', 'string', 'max:60'],
            'kind' => ['nullable', Rule::in([Announcement::KIND_MESSAGE, Announcement::KIND_WARNING])],
        ]);
        $count = $this->announcements->recipients($data['audience'], $data['audience_id'] ?? null)->count();
        if ($count === 0) {
            return back()->withInput()->with('error', 'Nobody to send to: that audience has no active fellows.');
        }
        $a = $this->announcements->send($request->user(), $data['audience'], $data['audience_id'] ?? null, $data['title'], $data['body'],
            $data['kind'] ?? Announcement::KIND_MESSAGE, $data['action_url'] ?? null, $data['action_label'] ?? null);

        return redirect()->route('admin.follow-up.message', $a)->with('success', "Sent to {$count} " . ($count === 1 ? 'fellow' : 'fellows') . '. It pops up on their next page until they press "I\'ve read this".');
    }

    public function message(Announcement $announcement)
    {
        return view('admin.follow-up.message', ['a' => $announcement->load('sender:id,name'), 'receipts' => $this->announcements->receipts($announcement)]);
    }

    public function storeNote(Request $request, User $user)
    {
        abort_unless($user->hasRole('fellow'), 404);
        $data = $request->validate([
            'body' => ['required', 'string', 'min:3', 'max:3000'],
            'follow_up_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        FellowNote::create(['fellow_id' => $user->id, 'author_id' => $request->user()->id, 'body' => $data['body'], 'follow_up_on' => $data['follow_up_on'] ?? null]);

        return back()->with('success', !empty($data['follow_up_on']) ? 'Note saved. The follow-up is on the Follow-up page for ' . Carbon::parse($data['follow_up_on'])->format('j M') . '.' : 'Note saved.');
    }

    public function doneNote(Request $request, FellowNote $note)
    {
        $data = $request->validate(['outcome' => ['nullable', 'string', 'max:1000']]);
        $note->update(['follow_up_done_at' => now(), 'done_by' => $request->user()->id]);
        if (!empty($data['outcome'])) {
            FellowNote::create(['fellow_id' => $note->fellow_id, 'author_id' => $request->user()->id, 'body' => 'Follow-up done: ' . $data['outcome']]);
        }

        return back()->with('success', 'Follow-up marked done.');
    }

    public function destroyNote(Request $request, FellowNote $note)
    {
        abort_unless($note->author_id === $request->user()->id, 403, 'Only the author can delete a note.');
        $note->delete();

        return back()->with('success', 'Note deleted.');
    }

    public function issueSanction(Request $request, User $user)
    {
        abort_unless($user->hasRole('fellow'), 404);
        $data = $request->validate([
            'level' => ['required', Rule::in(array_keys(FellowSanction::LEVELS))],
            'reason' => ['required', 'string', 'min:15', 'max:2000'],
            'ends_on' => ['nullable', 'date', 'after:today', Rule::requiredIf(fn () => $request->input('level') === FellowSanction::SUSPENSION)],
        ]);
        $ends = !empty($data['ends_on']) ? Carbon::parse($data['ends_on'])->endOfDay() : null;
        $s = $this->sanctions->issue($user, $data['level'], $data['reason'], $ends, $request->user());

        $told = match ($s->level) {
            FellowSanction::WARNING, FellowSanction::HOLD => ' It pops up on their next page and they must acknowledge it.',
            default => ' They were signed out and will see the reason when they try to sign in.',
        };

        return back()->with('success', $s->meta()['label'] . " recorded for {$user->name}." . $told);
    }

    public function liftSanction(Request $request, FellowSanction $sanction)
    {
        $data = $request->validate(['lift_reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->sanctions->lift($sanction, $request->user(), $data['lift_reason']);

        return back()->with('success', $sanction->meta()['label'] . ' lifted for ' . $sanction->fellow->name . '.');
    }
}
