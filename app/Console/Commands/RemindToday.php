<?php

namespace App\Console\Commands;

use App\Models\PushSubscription;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Services\PracticeService;
use App\Services\PushService;
use App\Services\StandingService;
use App\Services\TodayService;
use App\Services\WhatsApp\Notices;
use App\Support\PortalAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The evening reminder on the phone: only for fellows who turned reminders on (as a notification of the app, or on
 * WhatsApp: never both on the same evening), can open the portal and
 * still have something on today's list. It says what is left, and whether the streak or the weekly bar is
 * at stake. At most one a day.
 */
class RemindToday extends Command
{
    protected $signature = 'today:remind {--dry-run : Say who would get what, send nothing}';

    protected $description = "Send the evening phone reminder about today's list";

    public function handle(PushService $push, TodayService $today, StandingService $standing, PracticeService $practice, Notices $notices): int
    {
        $chats = Notices::offered() ? WhatsAppContact::agreed()->where('evening', true)->pluck('user_id')->filter()->flip() : collect();
        if (!$push->enabled() && $chats->isEmpty()) {
            $this->info('Phone notifications are off (no keys).');

            return self::SUCCESS;
        }
        $sent = 0;
        $users = User::role('fellow')->where('is_active', true)
            ->where(fn ($q) => $q->whereIn('id', PushSubscription::select('user_id'))->orWhereIn('id', $chats->keys()))->get();
        foreach ($users as $fellow) {
            if (!PortalAccess::isOpen($fellow) || !($track = $standing->track($fellow))) {
                continue;
            }
            $plan = $today->plan($fellow, $track);
            $message = $this->message($plan, $practice->stats($fellow, $track));
            if (!$message) {
                continue;
            }
            if ($this->option('dry-run')) {
                $this->line("#{$fellow->id}: {$message[0]} | {$message[1]}");

                continue;
            }
            if (!Cache::add("push-reminder:{$fellow->id}:" . now()->toDateString(), 1, now()->addDay())) {
                continue; // already reminded today
            }
            if ($push->send($fellow, $message[0], $message[1], route('dashboard') . '#today', 'today') > 0) {
                $sent++;
            } elseif ($chats->has($fellow->id) && $this->onWhatsApp($notices, $fellow, $plan)) {
                $sent++;
            }
        }
        $this->info("{$sent} fellow(s) reminded.");

        return self::SUCCESS;
    }

    protected function onWhatsApp(Notices $notices, User $fellow, array $plan): bool
    {
        try {
            return (bool) $notices->put($fellow, 'evening', [$plan['left'] . ' ' . Str::plural('thing', $plan['left']), (string) $plan['minutes']],
                ['key' => "evening:{$fellow->id}:" . now()->toDateString(), 'url' => route('dashboard') . '#today', 'wait' => 0]);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** @return array{0: string, 1: string}|null title and text, or null when nothing is left */
    public function message(?array $plan, array $practice): ?array
    {
        if (!$plan || $plan['left'] === 0) {
            return null;
        }
        $title = $plan['left'] . ' ' . Str::plural('thing', $plan['left']) . " left on today's list";
        $body = "About {$plan['minutes']} minutes.";
        if (!$practice['practiced_today'] && $practice['streak'] > 0) {
            $body .= " Your {$practice['streak']}-day practice streak ends tonight.";
        }
        $week = $plan['week'] ?? null;
        if ($week && $week['state'] === 'tight') {
            $body .= " Weekly bar: you still need {$week['text']}.";
        }

        return [$title, $body];
    }
}
