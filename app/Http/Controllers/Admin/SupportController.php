<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FellowTrack;
use App\Models\HelpRequest;
use App\Models\Notification;
use App\Models\Track;
use App\Models\User;
use App\Models\WeeklyStanding;
use App\Models\WhatsAppContact;
use App\Services\HelpService;
use App\Services\StandingService;
use App\Services\SupportService;
use App\Support\PortalAccess;
use Illuminate\Http\Request;

/** Support: fellows who need help (early warning), the weekly bar, and "Ask a human" questions. */
class SupportController extends Controller
{
    public function index(Request $request, SupportService $support, StandingService $standing)
    {
        $trackId = $request->query('track');
        $lastWeek = $standing->weekStart(now()->subWeek());
        $atRisk = $support->atRisk($trackId);
        $all = User::role('fellow')->with('internshipProfile', 'primaryTrack.track:id,name')->orderBy('name')->get()->map(fn (User $u) => ['fellow' => $u, 'track' => $u->primaryTrack?->track_id, 'why' => PortalAccess::why($u)]);
        // A study partner has to be able to come in as well.
        $byTrack = $all->filter(fn ($r) => $r['track'] && !$r['why'])->groupBy('track')->map->pluck('fellow');
        $shut = $all->filter(fn ($r) => $r['why'] && (!$trackId || $r['track'] === $trackId))->groupBy('why.group');

        return view('admin.support.index', [
            'tab' => $request->query('tab', 'risk'),
            'tracks' => Track::orderBy('name')->get(['id', 'name']),
            'trackId' => $trackId,
            'atRisk' => $atRisk,
            'closed' => collect(PortalAccess::CLOSED)->map(fn ($name, $group) => ['name' => $name, 'rows' => $shut->get($group, collect())])->filter(fn ($g) => $g['rows']->isNotEmpty()),
            'classmates' => fn (User $u) => ($byTrack[$u->primaryTrack?->track_id ?? ''] ?? collect())->where('id', '!=', $u->id),
            'settings' => $standing->settings(),
            'lastWeek' => $lastWeek,
            'standings' => WeeklyStanding::whereDate('week_start', $lastWeek->toDateString())->with('fellow:id,name,email', 'fee')
                ->when($trackId, fn ($q) => $q->where('track_id', $trackId))->orderBy('met')->orderByDesc('consecutive_misses')->get(),
            'recentMisses' => WeeklyStanding::where('met', false)->where('week_start', '>=', now()->subWeeks(6)->toDateString())->with('fellow:id,name', 'fee')->orderByDesc('week_start')->limit(50)->get(),
            'help' => HelpRequest::with('fellow:id,name', 'activity:id,title', 'answerer:id,name')->orderByRaw("status = 'open' DESC")->latest()->limit(60)->get(),
            'chats' => rescue(fn () => $this->chats(), collect()), // trouble here never closes the page
        ]);
    }

    /** Everybody who wrote to us on WhatsApp: who waits for an answer first. Of our notices only what really went out is shown. */
    protected function chats()
    {
        $chats = WhatsAppContact::with(['user:id,name', 'messages' => fn ($q) => $q->with('sender:id,name')->where(fn ($m) => $m->where('direction', 'in')->orWhereNotNull('sent_at')->orWhere('kind', 'reply'))->latest('id')->limit(12)])
            ->withCount(['messages as open' => fn ($q) => $q->where('direction', 'in')->where('status', 'received')])
            ->whereHas('messages', fn ($q) => $q->where('direction', 'in'))
            ->orderByRaw('case when exists (select 1 from whatsapp_messages m where m.contact_id = whatsapp_contacts.id and m.direction = ? and m.status = ?) then 0 else 1 end', ['in', 'received'])
            ->latest('last_in_at')->limit(40)->get();
        // Does somebody on this phone get our notices? Then the team can stop them, when they ask for it.
        $yes = WhatsAppContact::agreed()->whereIn('number', $chats->pluck('number')->merge($chats->pluck('wrote_from'))->filter()->unique())->pluck('number')->flip();

        foreach ($chats as $c) {
            $c->gets = $c->agrees() || $yes->has((string) $c->number) || $yes->has((string) $c->wrote_from);
        }

        return $chats;
    }

    public function excuse(Request $request, WeeklyStanding $standing, StandingService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $service->excuse($standing, $request->user(), $data['reason']);

        return back()->with('success', "Week excused for {$standing->fellow->name}" . ($standing->fee_id ? ' and its penalty waived.' : '.'));
    }

    public function buddy(Request $request, User $fellow, SupportService $support)
    {
        $data = $request->validate(['buddy_id' => ['required', 'exists:users,id'], 'note' => ['nullable', 'string', 'max:500']]);
        abort_if((int) $data['buddy_id'] === $fellow->id, 422);
        $support->assignBuddy($fellow, User::findOrFail($data['buddy_id']), $request->user(), $data['note'] ?? null);

        return back()->with('success', "Support buddy assigned to {$fellow->name}. Both were notified.");
    }

    public function nudge(Request $request, User $fellow)
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:10', 'max:1000']]);
        $note = Notification::send($fellow, Notification::TYPE_SYSTEM_ANNOUNCEMENT, '💬 A message from the I-NNOVA team', $data['message'],
            ['action_url' => route('curriculum.index'), 'action_label' => 'Open my curriculum']);
        app(\App\Services\WhatsApp\Notices::class)->follow($note, 'team_message', [], ['url' => route('notifications.index'), 'rich' => "A message from the I-NNOVA team:\n\n" . $data['message']]);

        return back()->with('success', "Message sent to {$fellow->name}.");
    }

    public function answer(Request $request, HelpRequest $help, HelpService $service)
    {
        $data = $request->validate(['answer' => ['required', 'string', 'min:5', 'max:3000']]);
        $service->answer($help, $request->user(), $data['answer']);

        return back()->with('success', 'Answer sent.');
    }
}
