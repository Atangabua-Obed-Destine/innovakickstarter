<?php

namespace App\Services;

use App\Models\FellowPrompt;
use App\Models\Track;
use App\Models\User;
use App\Support\PageGuides;

/**
 * Decides which window, if any, opens on this page: never more than one per page.
 * A message from the team comes first, then the page's guide (first visit only),
 * then the daily "today" window (once a day, only while nothing is done yet).
 */
class FellowPromptService
{
    public function __construct(protected AnnouncementService $announcements, protected TodayService $today) {}

    /** @return array{type: 'guide'|'today', plan?: array}|null Opening it also records it as seen. */
    public function open(User $fellow, ?string $route, ?Track $track): ?array
    {
        $guide = PageGuides::for($route);
        if (!$guide || $this->announcements->pendingCount($fellow) > 0) {
            return null;
        }

        if ($guide['auto'] && !$this->seen($fellow, "guide:{$route}")) {
            $this->mark($fellow, "guide:{$route}");
            if ($route === 'dashboard') {
                $this->mark($fellow, 'today'); // the guide already points at the list behind it
            }

            return ['type' => 'guide'];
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

    protected function mark(User $fellow, string $key): void
    {
        FellowPrompt::upsert([['fellow_id' => $fellow->id, 'key' => $key, 'seen_at' => now()]], ['fellow_id', 'key'], ['seen_at']);
    }
}
