<?php

namespace App\Services\WhatsApp;

use App\Support\Portals;
use App\Models\Notification;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppState;
use App\Services\Bubble\Bubble;
use Carbon\CarbonInterface;

/**
 * Puts notices on the waiting list for WhatsApp, and keeps who agreed to them.
 * Sending happens a little later (Outbox), so a notice that was read in the portal sends nothing.
 * Nothing in here may ever stop the action that the notice is about.
 */
class Notices
{
    /** Is WhatsApp offered to fellows (they are asked, and the switches are shown)? */
    public static function offered(): bool
    {
        return Meta::mode() === 'on';
    }

    /**
     * A bell notice also goes to WhatsApp, if the person agreed and has not read it by then.
     *
     * @param array $values the values of the text after the first name
     * @param array{subject?: string, wait?: int, until?: CarbonInterface, rich?: string} $more
     *        subject: newer news about the same thing replaces what still waits; wait: minutes; until: no use after this;
     *        rich: the full words, for when free writing is allowed
     */
    public function follow(?Notification $note, string $kind, array $values = [], array $more = []): ?WhatsAppMessage
    {
        try {
            if (!$note || Meta::mode() === 'off' || !($user = $note->user)) {
                return null;
            }

            return $this->put($user, $kind, $values, $more + ['key' => "note:{$note->id}", 'note' => $note->id, 'url' => $note->action_url]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @param array{key: string, url?: ?string, note?: string, subject?: string, wait?: int, until?: CarbonInterface, rich?: string} $more */
    public function put(User $user, string $kind, array $values, array $more): ?WhatsAppMessage
    {
        if (Meta::mode() === 'off' || !Texts::isOn($kind)) {
            return null;
        }
        $contact = WhatsAppContact::where('user_id', $user->id)->first();
        if (!$contact?->agrees() || ($kind === 'evening' && !$contact->evening)) {
            return null;
        }
        if (!empty($more['subject'])) {
            $this->drop($more['subject'], $user);
        }

        return WhatsAppMessage::firstOrCreate(['key' => mb_substr($more['key'], 0, 90)], [
            'contact_id' => $contact->id, 'user_id' => $user->id, 'direction' => 'out', 'kind' => $kind,
            'subject' => $more['subject'] ?? null, 'notification_id' => $more['note'] ?? null,
            'code' => WhatsAppMessage::newCode(), 'url' => self::path($more['url'] ?? null),
            'values' => array_filter(['words' => Texts::clean([Bubble::first($user->name, 'there'), ...$values]), 'rich' => $more['rich'] ?? null]),
            'status' => 'waiting', 'send_after' => now()->addMinutes($more['wait'] ?? (int) config('whatsapp.wait')),
            'expires_at' => $more['until'] ?? now()->addMinutes((int) ((Texts::LIFE[$kind] ?? 24) * 60)),
        ]);
    }

    /** What still waits about this is no longer true (a decision was undone, an interview cancelled). */
    public function drop(string $subject, ?User $user = null): void
    {
        try {
            WhatsAppMessage::where('subject', $subject)->where('status', 'waiting')->when($user, fn ($q) => $q->where('user_id', $user->id))
                ->update(['status' => 'skipped', 'reason' => 'replaced', 'updated_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Is this news still waiting, and not read in the portal either? Then the person has not heard of it yet. */
    public function waits(string $subject, string $kind): bool
    {
        try {
            return WhatsAppMessage::where('subject', $subject)->where('kind', $kind)->where('status', 'waiting')->whereHas('notification', fn ($q) => $q->where('is_read', false))->exists();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public function agree(User $user, string $source, ?bool $evening = null): WhatsAppContact
    {
        $contact = WhatsAppContact::of($user);
        if (!$contact->agrees()) {
            $contact->fill(['agreed_at' => now(), 'stopped_at' => null, 'source' => $source]);
            if ($contact->problem === 'unreachable') {
                $contact->problem = null; // a new yes is worth a new try: perhaps WhatsApp is on that phone now
            }
        }
        if ($evening !== null) {
            $contact->evening = $evening;
        }
        $contact->save();

        return $contact;
    }

    /** A phone asked for silence: that counts for everybody who uses it. */
    public function stopNumber(WhatsAppContact $contact): void
    {
        $numbers = array_filter([$contact->number, $contact->wrote_from]);
        $this->stop($contact);
        foreach ($numbers ? WhatsAppContact::whereIn('number', $numbers)->where('id', '!=', $contact->id)->get() : [] as $c) {
            $this->stop($c);
        }
    }

    /** START from a phone: everybody whom the same STOP ended gets the notices again, and nobody who had stopped by themselves. */
    public function startNumber(WhatsAppContact $contact): void
    {
        $since = $contact->stopped_at;
        $this->agree($contact->user, 'whatsapp');
        if (!$since || !($number = $contact->wrote_from ?: $contact->number)) {
            return;
        }
        $others = WhatsAppContact::with('user')->where('number', $number)->where('id', '!=', $contact->id)->whereNotNull('agreed_at')->whereBetween('stopped_at', [$since, $since->copy()->addSeconds(5)])->get();
        foreach ($others as $c) {
            if ($c->user?->is_active) {
                $this->agree($c->user, 'whatsapp');
            }
        }
    }

    public function stop(WhatsAppContact $contact): void
    {
        $contact->update(['stopped_at' => $contact->stopped_at ?? now(), 'evening' => false]);
        WhatsAppMessage::where('contact_id', $contact->id)->where('status', 'waiting')->whereNotIn('kind', Outbox::TALK)
            ->update(['status' => 'skipped', 'reason' => 'stopped', 'updated_at' => now()]);
    }

    /** The part of an address after our domain: the message leads there whatever domain the notice was written with. */
    public static function path(?string $url): string
    {
        $p = parse_url((string) $url) ?: [];
        $base = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');
        $path = '/' . ltrim((string) ($p['path'] ?? '/'), '/');
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base)); // the site runs in a folder (on a local computer)
        }

        return mb_substr($path . (isset($p['query']) ? '?' . $p['query'] : '') . (isset($p['fragment']) ? '#' . $p['fragment'] : ''), 0, 255);
    }

    /** The public address of the portal, also for commands that run without a visitor. */
    public static function site(): string
    {
        return Portals::on() ? Portals::base(Portals::APP) : rtrim((string) (WhatsAppState::read('site') ?: config('app.url')), '/');
    }
}
