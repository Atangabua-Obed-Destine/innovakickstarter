<?php

namespace App\Services;

use App\Models\FellowPrompt;
use App\Models\Track;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Services\WhatsApp\Notices;
use App\Support\PageGuides;

/**
 * Decides which window, if any, opens on this page: never more than one per page.
 * A message from the team comes first, then the welcome (home, until it was read or closed), then the page's guide (first visit only),
 * then, once, the question about notices on WhatsApp (home, until it is answered),
 * then the daily "today" window (once a day, only while nothing is done yet).
 */
class FellowPromptService
{
    public function __construct(protected AnnouncementService $announcements, protected TodayService $today) {}

    /** @return array{type: 'welcome'|'guide'|'whatsapp'|'today', fresh?: bool, plan?: array}|null Opening a guide or the day's plan also records it as seen; the welcome and the WhatsApp question are recorded when they are answered. */
    public function open(User $fellow, ?string $route, ?Track $track): ?array
    {
        $guide = PageGuides::for($route);
        if (!$guide || $this->announcements->pendingCount($fellow) > 0) {
            return null;
        }

        if ($route === 'dashboard' && $track && !$this->seen($fellow, 'welcome')) {
            return ['type' => 'welcome', 'fresh' => app(OrientationService::class)->isRequired($fellow, $track)];
        }

        if ($guide['auto'] && !$this->seen($fellow, "guide:{$route}")) {
            $this->mark($fellow, "guide:{$route}");
            if ($route === 'dashboard') {
                $this->mark($fellow, 'today'); // the guide already points at the list behind it
            }

            return ['type' => 'guide'];
        }

        if ($route === 'dashboard' && Notices::offered() && !$this->seen($fellow, 'whatsapp')
            && WhatsAppContact::where('user_id', $fellow->id)->where(fn ($q) => $q->whereNotNull('agreed_at')->orWhereNotNull('stopped_at'))->doesntExist()) {
            return ['type' => 'whatsapp'];
        }

        if (!PageGuides::allowsDailyWindow($route) || $this->seen($fellow, 'today')?->isToday()) {
            return null;
        }
        $plan = $this->today->plan($fellow, $track);
        if (!$plan || $plan['done'] > 0 || $plan['left'] === 0) {
            return null;
        }
        $this->mark($fellow, 'today');

        return ['type' => 'today', 'plan' => $plan, 'yesterday' => $this->today->yesterday($fellow, $track)];
    }

    protected function seen(User $fellow, string $key): ?\Carbon\CarbonInterface
    {
        return FellowPrompt::where('fellow_id', $fellow->id)->where('key', $key)->first()?->seen_at;
    }

    /** The welcome shows the places and the day, so the guide of home and today's window are not needed on top of it. */
    public function welcomed(User $fellow): void
    {
        foreach (['welcome', 'guide:dashboard', 'today'] as $key) {
            $this->mark($fellow, $key);
        }
    }

    /** A window that waits for an answer has got one. */
    public function answered(User $fellow, string $key): void
    {
        $this->mark($fellow, $key);
    }

    protected function mark(User $fellow, string $key): void
    {
        FellowPrompt::upsert([['fellow_id' => $fellow->id, 'key' => $key, 'seen_at' => now()]], ['fellow_id', 'key'], ['seen_at']);
    }
}
