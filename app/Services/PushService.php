<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Portals;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Phone notifications (Web Push) for the installed portal and browsers that allow them.
 * Off while the keys are missing (config pwa.push). A device that the push service says is
 * gone is forgotten at once; nothing else is stored about the device.
 */
class PushService
{
    public function enabled(): bool
    {
        return config('pwa.enabled') && filled(config('pwa.push.public_key')) && filled(config('pwa.push.private_key'));
    }

    public function publicKey(): ?string
    {
        return $this->enabled() ? config('pwa.push.public_key') : null;
    }

    /** @param array{endpoint: string, keys: array{p256dh: string, auth: string}} $data */
    public function subscribe(User $user, array $data, ?string $device = null): PushSubscription
    {
        $hash = hash('sha256', $data['endpoint']);
        $address = Portals::here() === Portals::APP ? Portals::name(Portals::APP) : null; // a page still open at the old address stays an old one

        // The same phone agreed before, when the portal was at another address (also after switching off again): one phone, one reminder.
        if (($address || !Portals::on()) && $device) {
            PushSubscription::where('user_id', $user->id)->where('endpoint_hash', '!=', $hash)
                ->when($address, fn ($q) => $q->where(fn ($q) => $q->whereNull('address')->orWhere('address', '!=', $address)), fn ($q) => $q->whereNotNull('address'))->get()
                ->filter(fn ($s) => self::kind($s->device) === self::kind($device))->each->delete();
        }

        // The same device moving to another account (a shared phone): it now belongs to the new one.
        return PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
            'user_id' => $user->id, 'endpoint' => $data['endpoint'], 'p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth'],
            'device' => $device ? mb_substr($device, 0, 120) : null, 'address' => $address,
        ]);
    }

    /** The browser and phone without version numbers, which change with every update. */
    private static function kind(?string $device): string
    {
        return (string) preg_replace('/[\d._]+/', '', mb_substr((string) $device, 0, 120));
    }

    public function unsubscribe(User $user, string $endpoint): void
    {
        PushSubscription::where('user_id', $user->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    public function hasDevice(User $user): bool
    {
        return PushSubscription::where('user_id', $user->id)->exists();
    }

    /**
     * Send one notification to every device of these people. Returns how many devices got it.
     *
     * @param iterable<User>|User $users
     */
    public function send(iterable|User $users, string $title, string $body, string $url, string $tag = 'iks'): int
    {
        if (!$this->enabled()) {
            return 0;
        }
        $ids = collect($users instanceof User ? [$users] : $users)->pluck('id');
        $subs = PushSubscription::whereIn('user_id', $ids)->get();
        if ($subs->isEmpty()) {
            return 0;
        }
        $payload = fn (string $url) => json_encode(['title' => $title, 'body' => $body, 'url' => $url, 'tag' => $tag], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $results = [];
            foreach ($subs->groupBy(fn ($s) => Portals::on() && $s->address === null ? 'old' : 'now') as $when => $some) {
                // A phone that agreed at the website's address only opens links to that address; from there it is sent on.
                $results += $this->deliver($some->values(), $payload($when === 'old' ? Portals::viaSite($url) : $url));
            }
        } catch (\Throwable $e) {
            Log::warning('Push: sending failed', ['error' => $e->getMessage()]);

            return 0;
        }

        $gone = $subs->filter(fn ($s) => ($results[$s->endpoint_hash] ?? null) === 'gone')->pluck('id');
        if ($gone->isNotEmpty()) {
            PushSubscription::whereIn('id', $gone)->delete();
        }
        $sent = $subs->filter(fn ($s) => ($results[$s->endpoint_hash] ?? null) === 'sent')->pluck('id');
        if ($sent->isNotEmpty()) {
            PushSubscription::whereIn('id', $sent)->update(['last_sent_at' => now()]);
        }

        return $sent->count();
    }

    /**
     * Hand the notifications to the push services (Google, Apple, Mozilla).
     *
     * @param Collection<int, PushSubscription> $subs
     * @return array<string, 'sent'|'gone'|'failed'> by endpoint hash
     */
    protected function deliver(Collection $subs, string $payload): array
    {
        $push = new WebPush(['VAPID' => [
            'subject' => config('pwa.push.subject'), 'publicKey' => config('pwa.push.public_key'), 'privateKey' => config('pwa.push.private_key'),
        ]], ['TTL' => 6 * 3600, 'urgency' => 'normal'], 10);

        foreach ($subs as $s) {
            $push->queueNotification(Subscription::create(['endpoint' => $s->endpoint, 'publicKey' => $s->p256dh, 'authToken' => $s->auth, 'contentEncoding' => 'aes128gcm']), $payload);
        }

        $results = [];
        foreach ($push->flush() as $report) {
            $hash = hash('sha256', $report->getEndpoint());
            $results[$hash] = $report->isSuccess() ? 'sent' : ($report->isSubscriptionExpired() ? 'gone' : 'failed');
            if (!$report->isSuccess() && !$report->isSubscriptionExpired()) {
                Log::info('Push: not delivered', ['reason' => mb_substr((string) $report->getReason(), 0, 200)]);
            }
        }

        return $results;
    }
}
