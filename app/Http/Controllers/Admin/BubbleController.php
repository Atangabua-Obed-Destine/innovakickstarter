<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FellowNote;
use App\Models\HelpRequest;
use App\Models\Notification;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Services\Bubble\AdminBubble;
use App\Services\Bubble\Bubble;
use App\Services\Bubble\ReachOut;
use App\Services\HelpService;
use App\Services\SupportService;
use App\Services\WhatsApp\Outbox;
use Illuminate\Http\Request;

/** The activity bubble of the team: see what waits, answer, write, follow up. Marking work stays on its own page. */
class BubbleController extends Controller
{
    public function index(Request $request, AdminBubble $bubble)
    {
        return response()->json($bubble->build($request->user()))->header('Cache-Control', 'no-store');
    }

    public function away(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:80', 'regex:/^[a-z]+(:[\w-]+){0,3}$/'], 'tomorrow' => ['nullable', 'boolean']]);
        Bubble::putAway($request->user(), $data['key'], $request->boolean('tomorrow') ? Bubble::tomorrow() : null);
        if (preg_match('/^note:(.+)$/', $data['key'], $m)) {
            Notification::where('user_id', $request->user()->id)->whereKey($m[1])->first()?->markAsRead();
        }

        return response()->json(['ok' => true]);
    }

    public function reply(Request $request, HelpRequest $help, HelpService $service)
    {
        $data = $request->validate(['text' => ['required', 'string', 'min:5', 'max:3000']], ['text.*' => 'Write your answer first (at least 5 letters).']);
        // Two admins may have the same question open: the second one hears it, and nothing is written over.
        if ($help->status !== 'open') {
            return response()->json(['ok' => false, 'error' => ($help->answerer?->name ?? 'Somebody') . ' has answered this question already.'], 409);
        }
        $service->answer($help, $request->user(), trim($data['text']));

        return response()->json(['ok' => true, 'said' => 'Sent to ' . Bubble::first($help->fellow?->name, 'the fellow') . '.']);
    }

    /** An answer to somebody who wrote on WhatsApp. */
    public function chat(Request $request, WhatsAppContact $contact, Outbox $outbox)
    {
        $data = $request->validate(['text' => ['required', 'string', 'min:2', 'max:3000']], ['text.*' => 'Write your answer first.']);
        $upTo = $request->integer('upto') ?: null;
        $waits = $contact->messages()->where('direction', 'in')->where('status', 'received');
        if ((clone $waits)->when($upTo, fn ($q) => $q->where('id', '<=', $upTo))->doesntExist()) {
            return response()->json(['ok' => false, 'error' => 'Somebody has answered this already.'], 409);
        }
        $reply = $outbox->answer($contact, $request->user(), trim($data['text']), $upTo);
        if (!$reply->ok) {
            return response()->json(['ok' => false, 'error' => 'Not sent. ' . $reply->whyNow()], 422);
        }

        return response()->json(['ok' => true, 'said' => $waits->exists() ? 'Sent on WhatsApp. They wrote again in the meantime.' : 'Sent on WhatsApp.']);
    }

    /** Find a fellow by a part of the name or the email address. */
    public function find(Request $request)
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['people' => []]);
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $people = User::role('fellow')->with('primaryTrack.track:id,name')->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->orderByRaw('name like ? desc', [addcslashes($q, '%_\\') . '%'])->orderBy('name')->limit(8)->get();

        return response()->json(['people' => $people->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'sign' => AdminBubble::initials($u->name), 'track' => $u->primaryTrack?->track?->name ?? 'No track yet'])]);
    }

    public function person(Request $request, User $user, AdminBubble $bubble, SupportService $support)
    {
        abort_unless($user->hasRole('fellow'), 404);

        return response()->json($bubble->person($user, $request->user(), $support->signals($user), $request->boolean('back')));
    }

    public function write(Request $request, User $user, ReachOut $reach)
    {
        abort_unless($user->hasRole('fellow'), 404);
        $data = $request->validate(['text' => ['required', 'string', 'min:10', 'max:3000'], 'how' => ['required', 'in:portal,whatsapp'], 'remind' => ['nullable', 'boolean']], ['text.*' => 'Write a few words first (at least 10 letters).']);
        if (!$reach->write($request->user(), $user, trim($data['text']), $data['how'], $request->boolean('remind'))) {
            return response()->json(['ok' => false, 'error' => 'This account is switched off, so the message was not sent.'], 422);
        }
        $first = Bubble::first($user->name, 'The fellow');

        return response()->json(['ok' => true, 'said' => ($data['how'] === 'portal' ? "Sent to {$first}." : "WhatsApp is open for {$first}. Press send there.") . ($request->boolean('remind') ? ' I remind you in 3 days.' : '')]);
    }

    public function follow(Request $request, FellowNote $note)
    {
        $data = $request->validate(['what' => ['required', 'in:done,later'], 'text' => ['nullable', 'string', 'max:1000']]);
        if ($data['what'] === 'later') {
            $note->update(['follow_up_on' => now('Africa/Douala')->addDays(3)->toDateString()]);

            return response()->json(['ok' => true, 'said' => 'I bring it back in 3 days.']);
        }
        $note->finish($request->user(), $data['text'] ?? null);

        return response()->json(['ok' => true, 'said' => 'Done. It is on the page of ' . Bubble::first($note->fellow?->name, 'the fellow') . '.']);
    }
}
