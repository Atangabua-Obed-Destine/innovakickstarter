<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppMessage;
use App\Models\WhatsAppState;
use App\Services\WhatsApp\Inbox;
use App\Services\WhatsApp\Notices;
use App\Support\Portals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/** The two public doors of WhatsApp: Meta's reports come in, and the button of a message leads into the portal. */
class WhatsAppController extends Controller
{
    /** Meta asks whether this address is ours: it says our word, we repeat its number. */
    public function verify(Request $request): Response
    {
        $word = (string) WhatsAppState::read('verify_word', '');
        // PHP turns "hub.mode" into "hub_mode".
        if ($request->query('hub_mode') !== 'subscribe' || $word === '' || !is_string($said = $request->query('hub_verify_token')) || !hash_equals($word, $said)) {
            return response('Forbidden', 403);
        }
        WhatsAppState::write('verified_at', now()->toIso8601String());
        $number = $request->query('hub_challenge');

        return response(is_string($number) ? $number : '', 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, Inbox $inbox): Response
    {
        $raw = $request->getContent();
        if (!Inbox::signed($raw, $request->header('X-Hub-Signature-256'))) {
            Log::warning('WhatsApp: a packet without a good signature was refused', ['ip' => $request->ip()]);

            return response('Forbidden', 403);
        }
        $payload = json_decode($raw, true);
        try {
            $inbox->handle(is_array($payload) ? $payload : []);
        } catch (\Throwable $e) {
            report($e); // with any other answer Meta would send the same packet again for days
        }

        return response('OK', 200);
    }

    /** /w/{code}: the button in a message. It opens the page the message is about; signing in stays necessary. */
    public function open(Request $request, string $code): RedirectResponse
    {
        $m = WhatsAppMessage::with('notification')->where('code', $code)->first();
        if ($m?->user && Portals::on() && Portals::seat($m->user) === Portals::ADMIN && !Portals::isAdmin()) {
            return redirect()->away(Portals::link(Portals::ADMIN, '/w/' . $code)); // the team is signed in there
        }
        // Only the person themselves counts as "has read it", not a team member who looks at their account.
        if ($m && $request->user()?->id === $m->user_id && !$request->session()->has('impersonate_original_id')) {
            $m->update(['opened_at' => $m->opened_at ?? now()]);
            $m->notification?->markAsRead();
        }

        return redirect()->to(Portals::forReader(url($m?->url ? Notices::path($m->url) : '/dashboard')));
    }
}
