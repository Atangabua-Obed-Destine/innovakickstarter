<?php

namespace App\Services\WhatsApp;

use App\Support\Portals;
use App\Models\Notification;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppState;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Getting connected: the steps of Admin → WhatsApp, and how the platform knows that each one is done. */
class Setup
{
    /** The events Meta has to send us; ticked once by hand in the Meta app. */
    public const EVENTS = ['messages', 'message_template_status_update', 'template_category_update', 'account_update'];

    /** Steps in Meta that nobody can look up from outside: the admin ticks them. */
    public const TICKS = ['app', 'number', 'card', 'published'];

    public function __construct(protected Meta $meta, protected Outbox $outbox) {}

    /** @return array<string, bool> step => done, in the order of the guide */
    public function steps(): array
    {
        $ticks = (array) WhatsAppState::read('ticks', []);
        $phone = (array) WhatsAppState::read('phone', []);
        $texts = $this->texts();

        return [
            'app' => !empty($ticks['app']) || filled(config('whatsapp.phone_number_id')),
            'number' => !empty($ticks['number']) || filled(config('whatsapp.phone_number_id')),
            'ids' => filled(config('whatsapp.phone_number_id')) && filled(config('whatsapp.account_id')),
            'token' => !empty($phone['ok']),
            'register' => (bool) WhatsAppState::read('registered', false),
            'card' => !empty($ticks['card']),
            'webhook' => filled(config('whatsapp.app_secret')) && WhatsAppState::read('verified_at') && WhatsAppState::read('subscribed_at'),
            'published' => !empty($ticks['published']) || $this->heardFromTeam(),
            'texts' => collect($texts)->where('ok', true)->isNotEmpty() && collect($texts)->every(fn ($t) => $t['ok'] || !$t['on'] || $t['status'] === 'PAUSED'), // a pause ends by itself, and its messages wait
            'try' => $this->reachedTeam() && $this->heardFromTeam(),
            'on' => Meta::mode() === 'on',
        ];
    }

    /** The word Meta has to repeat when it checks our address. Made once, shown on the page with a copy button. */
    public function verifyWord(bool $new = false): string
    {
        $word = $new ? null : WhatsAppState::read('verify_word');
        if (!$word) {
            $word = Str::random(32);
            WhatsAppState::write('verify_word', $word);
            WhatsAppState::forget('verified_at');
        }

        return $word;
    }

    /** Every text with what Meta said about it last. */
    public function texts(): array
    {
        $said = (array) WhatsAppState::read('texts', []);
        $on = Texts::switches();

        return collect(Texts::ALL)->map(function ($t, $kind) use ($said, $on) {
            $s = $said[$t[1]] ?? [];
            $status = $s['status'] ?? null;
            $dear = ($s['category'] ?? '') === 'MARKETING';

            return ['kind' => $kind, 'group' => $t[0], 'on' => $on[$t[0]], 'name' => $t[1], 'text' => $t[2], 'example' => Texts::render($kind, $t[3]), 'button' => $t[4], 'ok' => Outbox::approved($t[1]), 'status' => $status, 'dear' => $dear,
                'label' => match (true) {
                    $status === null => 'Not at Meta yet', $status === 'APPROVED' && $dear => 'Approved as advertising', $status === 'APPROVED' => 'Approved',
                    in_array($status, ['PENDING', 'IN_APPEAL'], true) => 'Meta is reading it', $status === 'REJECTED' => 'Refused', $status === 'PAUSED' => 'Paused by Meta', default => 'Cannot be used',
                },
                'reason' => $s['reason'] ?? null];
        })->all();
    }

    /** Ask Meta about our number and our texts. Returns what is wrong, or null. */
    public function look(): ?string
    {
        if (!Meta::hasKeys()) {
            return 'Fill in the IDs and the access key first (steps 3 and 4).';
        }
        $phone = $this->meta->phone();
        if (!$phone->ok) {
            // A short trouble on the way to Meta does not make a connection that works look broken.
            $passes = $phone->isLater() || in_array($phone->code, ['silent', '500', '502', '503', '504'], true);
            if (!$passes || empty(((array) WhatsAppState::read('phone', []))['ok'])) {
                WhatsAppState::write('phone', ['ok' => false, 'why' => $phone->why()]);
            }

            return $phone->why();
        }
        $d = $phone->data;
        WhatsAppState::write('phone', ['ok' => true, 'number' => $d['display_phone_number'] ?? null, 'name' => $d['verified_name'] ?? null, 'name_status' => $d['name_status'] ?? null,
            'quality' => $d['quality_rating'] ?? null, 'status' => $d['status'] ?? null, 'at' => now()->toIso8601String()]);
        if (($d['status'] ?? null) === 'CONNECTED' && ($d['platform_type'] ?? 'CLOUD_API') === 'CLOUD_API') {
            WhatsAppState::write('registered', true);
        }
        WhatsAppState::forget('paused');

        return filled(config('whatsapp.account_id')) ? $this->lookAtTexts() : null;
    }

    public function lookAtTexts(): ?string
    {
        $reply = $this->meta->templates();
        if (!$reply->ok) {
            return $reply->why();
        }
        $ours = array_column(Texts::ALL, 1);
        $texts = [];
        foreach ((array) ($reply->data['data'] ?? []) as $t) {
            if (in_array($t['name'] ?? '', $ours, true) && ($t['language'] ?? '') === 'en') {
                $texts[$t['name']] = ['status' => $t['status'] ?? null, 'category' => $t['category'] ?? null, 'reason' => ($t['rejected_reason'] ?? 'NONE') !== 'NONE' ? $t['rejected_reason'] : null];
            }
        }
        WhatsAppState::write('texts', $texts);

        return null;
    }

    /** Send every text that Meta does not have yet. @return array{sent: int, why: ?string} */
    public function sendTexts(string $site): array
    {
        // The button of every message leads to this address: it is fixed when Meta approves the text.
        WhatsAppState::write('site', rtrim($site, '/'));
        if ($why = $this->lookAtTexts()) {
            return ['sent' => 0, 'why' => $why];
        }
        $texts = (array) WhatsAppState::read('texts', []);
        $sent = 0;
        $why = null;
        foreach (Texts::ALL as $kind => $t) {
            if (isset($texts[$t[1]])) {
                continue;
            }
            $reply = $this->meta->createTemplate(Texts::definition($kind, $site));
            if ($reply->ok) {
                // Meta's own report about this text can be here before we are: it is newer than our note.
                WhatsAppState::change('texts', fn ($now) => (array) $now + [$t[1] => ['status' => $reply->data['status'] ?? 'PENDING', 'category' => $reply->data['category'] ?? 'UTILITY', 'reason' => null]]);
                $sent++;

                continue;
            }
            // The IDs are right (Meta just listed our texts), so "100" is about this text: Meta's own words help more.
            $why ??= '"' . Str::limit(Texts::render($kind, $t[3]), 90) . '" ' . ($reply->code === '100' && $reply->said !== '' ? "Meta says: {$reply->said}" : $reply->why());
            Log::warning('WhatsApp: text not taken', ['text' => $t[1], 'code' => $reply->code, 'said' => $reply->said]);
            if ($reply->isAccount() || $reply->isLater() || $reply->code === 'silent') {
                break; // the next ones would fail the same way
            }
        }

        return ['sent' => $sent, 'why' => $why];
    }

    public function register(string $pin): ?string
    {
        $reply = $this->meta->register($pin);
        if ($reply->ok) {
            WhatsAppState::write('registered', true);
        }

        // Meta says 131031 for a wrong PIN too.
        return $reply->ok ? null : ($reply->code === '131031' ? 'The PIN is wrong, or Meta has blocked the account. Try the PIN this number already has. If that does not help, look at WhatsApp Manager.' : $reply->why());
    }

    public function subscribe(): ?string
    {
        $reply = $this->meta->subscribe();
        if ($reply->ok) {
            WhatsAppState::write('subscribed_at', now()->toIso8601String());
        }

        return $reply->ok ? null : $reply->why();
    }

    /** New keys: what we knew about the old ones no longer counts. */
    public function changed(array $keys): void
    {
        if (array_intersect($keys, ['whatsapp_phone_number_id', 'whatsapp_account_id'])) {
            WhatsAppState::forget('phone', 'registered', 'subscribed_at', 'texts', 'paused');
        } elseif (in_array('whatsapp_token', $keys, true)) {
            WhatsAppState::forget('phone', 'paused');
        }
    }

    /** One example message to a member of the team, at once and at any hour. */
    public function example(User $admin, string $kind): Reply
    {
        $contact = WhatsAppContact::of($admin);
        $t = Texts::ALL[$kind];
        $words = Texts::clean([Str::before(trim($admin->name) . ' ', ' '), ...array_slice($t[3], 1)]);
        $m = WhatsAppMessage::create(['contact_id' => $contact->id, 'user_id' => $admin->id, 'direction' => 'out', 'kind' => $kind, 'key' => 'try:' . Str::uuid(), 'code' => WhatsAppMessage::newCode(),
            'url' => Portals::on() ? '/admin/support' : '/', 'values' => ['words' => $words], 'status' => 'sending', 'tries' => 9, 'sent_by' => $admin->id]);

        return $this->outbox->now($m, $contact);
    }

    /** A message has arrived on a phone of the team. */
    public function reachedTeam(): bool
    {
        return WhatsAppMessage::where('direction', 'out')->whereNotNull('sent_by')->where('kind', '!=', 'reply')->where(fn ($q) => $q->whereNotNull('delivered_at')->orWhereNotNull('read_at'))->exists();
    }

    /** Somebody of the team has written to our number, and it arrived here. */
    public function heardFromTeam(): bool
    {
        return WhatsAppMessage::where('direction', 'in')->whereIn('user_id', User::role('admin')->select('id'))->exists();
    }

    public static function phoneOf(User $user): ?string
    {
        return WhatsApp::digits($user->phone);
    }

    /** Old messages are deleted, as the privacy page promises. */
    public static function forgetOld(): int
    {
        $since = now()->subMonths((int) config('whatsapp.keep_months'));
        $gone = WhatsAppMessage::where('created_at', '<', $since)->delete();
        // The bell of the team shows the first words of what people wrote: those go too.
        Notification::where('type', Notification::TYPE_NEW_MESSAGE)->where('action_url', 'like', '%tab=whatsapp%')->where('created_at', '<', $since)->delete();
        // Somebody who is not in the portal is forgotten together with the last message; so is a number nobody uses any more.
        WhatsAppContact::where('updated_at', '<', $since)->whereNull('user_id')->doesntHave('messages')->delete();

        return $gone;
    }
}
