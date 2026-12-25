<?php

namespace App\Http\Controllers;

use App\Models\AnnouncementRecipient;
use App\Http\Middleware\NoticesSeen;
use App\Models\Notification;
use Illuminate\Http\Request;

/**
 * All of a user's notifications (the bell only shows the latest five), plus the
 * messages from the team. Opening the page marks the notifications as read.
 */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $notifications = $user->notifications()->latest()->paginate(30);
        $messages = AnnouncementRecipient::with('announcement.sender:id,name,avatar_url')->where('user_id', $user->id)->latest('id')->limit(30)->get();

        if (!$request->session()->has('impersonate_original_id')) {
            $user->notifications()->where('is_read', false)->update(['is_read' => true, 'read_at' => now()]);
        }

        return view(\App\Support\Portal::frames($user, $request) ? 'notifications.index' : 'notifications.staff', compact('notifications', 'messages'));
    }

    /** One notice from the bell: it is read now, and leads where it is about. When its words stand nowhere else, it stays new until they were read in the list. */
    public function open(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        if (!$request->session()->has('impersonate_original_id') && !in_array($notification->type, NoticesSeen::WORDS, true)) {
            $notification->markAsRead();
        }

        return redirect()->to($notification->action_url ?: route('notifications.index'));
    }

    public function readAll(Request $request)
    {
        if (!$request->session()->has('impersonate_original_id')) {
            $request->user()->notifications()->where('is_read', false)->update(['is_read' => true, 'read_at' => now()]);
        }

        return back();
    }
}
