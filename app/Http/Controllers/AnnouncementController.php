<?php

namespace App\Http\Controllers;

use App\Models\AnnouncementRecipient;
use App\Services\AnnouncementService;
use Illuminate\Http\Request;

/** The fellow presses "I've read this" on a pop-up message from the team. */
class AnnouncementController extends Controller
{
    public function acknowledge(Request $request, AnnouncementRecipient $recipient, AnnouncementService $announcements)
    {
        abort_unless($recipient->user_id === $request->user()->id, 403);
        // An admin looking at the account through "sign in as" must not tick it on the fellow's behalf.
        if (!$request->session()->has('impersonate_original_id')) {
            $announcements->acknowledge($recipient);
        }
        $url = $request->boolean('open') ? ($recipient->announcement?->action_url ?: null) : null;

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'url' => $url])
            : ($url ? redirect()->to($url) : back());
    }
}
