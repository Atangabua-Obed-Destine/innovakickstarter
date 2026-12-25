<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\Cohort;
use App\Models\CohortFellow;
use App\Models\FellowTrack;
use App\Models\Notification;
use App\Models\Track;
use App\Models\User;
use App\Support\Portals;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pop-up messages from the team. A message goes to one fellow, a track, a cohort or
 * every fellow; each recipient gets it in a window on their next page (and in the
 * bell) and must press "I've read this". The team sees who has read it.
 */
class AnnouncementService
{
    public const AUDIENCES = ['fellow', 'track', 'cohort', 'all'];

    /** Active fellows in an audience. */
    public function recipients(string $audience, ?string $id = null): Collection
    {
        $fellows = User::role('fellow')->where('is_active', true);

        return match ($audience) {
            'fellow' => $fellows->whereKey($id)->get(),
            'track' => $fellows->whereIn('id', FellowTrack::where('track_id', $id)->where('status', 'approved')->select('fellow_id'))->get(),
            'cohort' => $fellows->whereIn('id', CohortFellow::where('cohort_id', $id)->where('status', 'active')->select('fellow_id'))->get(),
            'all' => $fellows->get(),
            default => throw new InvalidArgumentException("Unknown audience {$audience}"),
        };
    }

    public function audienceLabel(string $audience, ?string $id = null): string
    {
        return match ($audience) {
            'fellow' => User::find($id)?->name ?? 'A fellow',
            'track' => (Track::find($id)?->name ?? 'A track') . ' fellows',
            'cohort' => (Cohort::find($id)?->name ?? 'A cohort') . ' (active fellows)',
            default => 'All active fellows',
        };
    }

    public function send(?User $sender, string $audience, ?string $audienceId, string $title, string $body, string $kind = Announcement::KIND_MESSAGE,
        ?string $actionUrl = null, ?string $actionLabel = null): Announcement
    {
        $users = $this->recipients($audience, $audienceId);

        $announcement = DB::transaction(function () use ($sender, $audience, $audienceId, $title, $body, $kind, $actionUrl, $actionLabel, $users) {
            $a = Announcement::create([
                'sender_id' => $sender?->id, 'kind' => $kind, 'audience' => $audience, 'audience_id' => $audienceId,
                'audience_label' => $this->audienceLabel($audience, $audienceId), 'title' => $title, 'body' => $body,
                'action_url' => $actionUrl, 'action_label' => $actionUrl ? ($actionLabel ?: 'Open') : null, 'recipients_count' => $users->count(),
            ]);
            $now = now();
            foreach ($users->chunk(200) as $chunk) {
                AnnouncementRecipient::insert($chunk->map(fn (User $u) => ['announcement_id' => $a->id, 'user_id' => $u->id, 'created_at' => $now, 'updated_at' => $now])->values()->all());
            }
            // Also in the bell, so it stays findable after the pop-up is closed.
            foreach ($users as $u) {
                $note = Notification::send($u, Notification::TYPE_SYSTEM_ANNOUNCEMENT, ($kind === Announcement::KIND_MESSAGE ? '💬 ' : '⚠️ ') . $title,
                    \Illuminate\Support\Str::limit($body, 300), ['action_url' => $actionUrl ?: Portals::at(Portals::APP, fn () => route('notifications.index')), 'action_label' => $actionLabel ?: 'Read',
                        'priority' => $kind === Announcement::KIND_MESSAGE ? Notification::PRIORITY_NORMAL : Notification::PRIORITY_HIGH, 'data' => ['announcement' => $a->id]]);
                // A warning or a sanction never shows its words outside the portal.
                app(\App\Services\WhatsApp\Notices::class)->follow($note, 'team_message', [], ['url' => route('dashboard')] + ($kind === Announcement::KIND_MESSAGE ? ['rich' => "{$title}\n\n" . \Illuminate\Support\Str::limit($body, 3000)] : []));
            }

            return $a;
        });

        // On their phones too. A warning or sanction never shows its words on a lock screen.
        app(PushService::class)->send($users, 'Message from the I-NNOVA team',
            $kind === Announcement::KIND_MESSAGE ? $title : 'You have a message from the team. Open the app to read it.', route('dashboard'), 'team-' . $announcement->id);

        return $announcement;
    }

    /** The oldest message this person still has to acknowledge (shown as the pop-up). */
    public function pendingFor(User $user): ?AnnouncementRecipient
    {
        return AnnouncementRecipient::with('announcement.sender:id,name,avatar_url')->where('user_id', $user->id)->whereNull('acknowledged_at')
            ->whereHas('announcement')->orderBy('id')->first();
    }

    public function pendingCount(User $user): int
    {
        return AnnouncementRecipient::where('user_id', $user->id)->whereNull('acknowledged_at')->count();
    }

    public function markSeen(AnnouncementRecipient $r): void
    {
        if (!$r->seen_at) {
            $r->update(['seen_at' => now()]);
        }
    }

    public function acknowledge(AnnouncementRecipient $r): void
    {
        $r->update(['seen_at' => $r->seen_at ?? now(), 'acknowledged_at' => $r->acknowledged_at ?? now()]);
        // The same message in the bell is read as well, and WhatsApp stays quiet about it.
        Notification::where('user_id', $r->user_id)->where('is_read', false)->where('data->announcement', $r->announcement_id)->update(['is_read' => true, 'read_at' => now()]);
    }

    /** Read receipts for one message: counts plus who has not read it yet. */
    public function receipts(Announcement $a): array
    {
        $rows = $a->recipients()->with('user:id,name,email')->get();

        return [
            'total' => $rows->count(),
            'acknowledged' => $rows->whereNotNull('acknowledged_at')->count(),
            'seen' => $rows->whereNotNull('seen_at')->count(),
            'rows' => $rows->sortBy(fn ($r) => [$r->acknowledged_at ? 1 : 0, $r->user?->name])->values(),
        ];
    }
}
