<?php

namespace App\Services\WhatsApp;

use App\Models\Notification;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppState;
use App\Services\Bubble\Bubble;
use App\Support\WhatsApp;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** What Meta tells us: messages people write, delivery reports, and news about our texts and our account. */
class Inbox
{
    protected const STOP = ['STOP', 'STOPP', 'ARRET', 'ARRÊT', 'ARRETER', 'ARRÊTER', 'ARRETEZ', 'ARRÊTEZ', 'ARRETE', 'ARRÊTE', 'UNSUBSCRIBE'];

    /** "Do not send me messages": a stop when it is about messages. */
    protected const NO = ['DONT', 'NOMORE', 'NEVER'];

    protected const MESSAGES = ['MESSAGE', 'MESSAGES', 'SEND', 'SENDING', 'WRITE', 'WRITING', 'TEXT', 'TEXTS', 'TEXTING', 'MESSAGING', 'NOTICE', 'NOTICES', 'NOTIFICATION', 'NOTIFICATIONS', 'REMINDER', 'REMINDERS', 'SMS', 'DISTURB'];

    /** Words that change nothing about "stop". With any other word in it, a person of the team reads the sentence. */
    protected const AROUND = ['PLEASE', 'PLS', 'PLZ', 'SVP', 'S', 'IL', 'VOUS', 'TE', 'PLAIT', 'PLAÎT', 'MERCI', 'THANKS', 'THANK', 'YOU', 'REPLY', 'JUST', 'I', 'WANT', 'WOULD', 'LIKE', 'TO', 'CAN', 'COULD', 'NOW', 'HERE',
        'ME', 'THIS', 'THESE', 'THAT', 'THEM', 'IT', 'ALL', 'THE', 'YOUR', 'ANY', 'MORE', 'ANYMORE', 'ON', 'WHATSAPP', 'DE', 'M', 'ENVOYER', 'ECRIRE', 'ÉCRIRE', 'DES', 'LES', 'CES', 'MOI', 'JE', 'VEUX', 'HELLO', 'HI', 'BONJOUR', 'SIR', 'MADAM',
        'RECEIVE', 'RECEIVING', 'GET', 'GETTING'];

    protected const START = ['START', 'DEMARRER', 'DÉMARRER'];

    public function __construct(protected Outbox $outbox, protected Notices $notices) {}

    /** Meta signs every packet with the app secret; anything else is refused. */
    public static function signed(string $raw, ?string $header): bool
    {
        $secret = (string) config('whatsapp.app_secret');

        return $secret !== '' && is_string($header) && str_starts_with($header, 'sha256=')
            && hash_equals(hash_hmac('sha256', $raw, $secret), substr($header, 7));
    }

    public function handle(array $payload): void
    {
        WhatsAppState::write('heard_at', now()->toIso8601String());
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                try {
                    $this->change((string) ($change['field'] ?? ''), (array) ($change['value'] ?? []));
                } catch (\Throwable $e) {
                    report($e); // one strange event must not lose the others in the same packet
                }
            }
        }
    }

    protected function change(string $field, array $value): void
    {
        if ($field === 'message_template_status_update' || $field === 'template_category_update') {
            $this->text($field, $value);

            return;
        }
        if ($field === 'account_update') {
            $event = (string) ($value['event'] ?? '');
            if (in_array($event, ['DISABLED_UPDATE', 'ACCOUNT_RESTRICTION', 'ACCOUNT_VIOLATION', 'ACCOUNT_DELETED'], true)) {
                $this->outbox->tellTeam('Meta changed something on our WhatsApp account', "Open WhatsApp Manager to see what it is. Meta calls it {$event}.");
            }

            return;
        }
        // The Meta app can hold a second number (the test number): only ours counts.
        $number = $value['metadata']['phone_number_id'] ?? null;
        if ($field !== 'messages' || ($number && (string) $number !== (string) config('whatsapp.phone_number_id'))) {
            return;
        }
        foreach ((array) ($value['statuses'] ?? []) as $s) {
            $this->outbox->status((array) $s);
        }
        $people = array_values((array) ($value['contacts'] ?? []));
        foreach ((array) ($value['messages'] ?? []) as $m) {
            // The person who belongs to this message, found by number or id and never by the place in the list.
            $person = collect($people)->first(fn ($p) => (!empty($m['from_user_id']) && ($p['user_id'] ?? null) === $m['from_user_id']) || (!empty($m['from']) && ($p['wa_id'] ?? null) === $m['from']))
                ?? (count($people) === 1 ? $people[0] : []);
            $this->message((array) $m, (array) $person);
        }
    }

    protected function message(array $m, array $person): void
    {
        $id = (string) ($m['id'] ?? '');
        $type = (string) ($m['type'] ?? 'other');
        if ($id === '' || $type === 'reaction' || WhatsAppMessage::where('wamid', $id)->exists()) {
            return; // a thumb under a message needs no answer, and Meta sends some events twice
        }
        if ($type === 'system') {
            // They changed their number: Meta gives them a new id. The number in the portal stays theirs to change.
            if (!empty($m['system']['previous_user_id']) && !empty($m['system']['user_id'])) {
                WhatsAppContact::where('wa_user_id', $m['system']['previous_user_id'])->update(['wa_user_id' => mb_substr($m['system']['user_id'], 0, 150)]);
            }

            return;
        }

        $number = preg_replace('/\D/', '', (string) ($m['from'] ?? $person['wa_id'] ?? '')) ?: null;
        $metaId = $m['from_user_id'] ?? $person['user_id'] ?? null;
        // One at a time: two first messages in the same second must not make two contacts.
        $contact = Cache::lock('wa-who:' . md5($number ?: (string) $metaId), 10)->block(5, fn () => $this->who($number, $metaId, $person['profile']['name'] ?? null));
        $words = $m['text']['body'] ?? $m['button']['text'] ?? $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? null;
        $caption = is_array($m[$type] ?? null) ? ($m[$type]['caption'] ?? null) : null;
        $at = !empty($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp'])->setTimezone(config('app.timezone')) : now();
        $in = WhatsAppMessage::create([
            'contact_id' => $contact->id, 'user_id' => $contact->user_id, 'direction' => 'in', 'kind' => $words !== null ? 'text' : 'other',
            'body' => mb_substr($words ?? '[' . $this->thing($type) . ']' . ($caption ? ' ' . $caption : ''), 0, 4000),
            'status' => 'received', 'wamid' => $id, 'context_wamid' => $m['context']['id'] ?? null, 'sent_at' => $at,
        ]);
        // They wrote to us: free writing to this phone is open for 24 hours, and the number works.
        foreach ($number ? WhatsAppContact::where('number', $number)->get() : [] as $c) {
            $c->update(['last_in_at' => $c->last_in_at?->gt($at) ? $c->last_in_at : $at, 'problem' => null, 'wrote_from' => null]);
        }
        $contact->refresh();
        if (!$number || $contact->number !== $number) {
            $from = $number ?: mb_substr((string) $metaId, 0, 150); // another phone than the one in the portal: answers go there
            $contact->update(['last_in_at' => $contact->last_in_at?->gt($at) ? $contact->last_in_at : $at, 'wrote_from' => $from !== '' && $from !== ($contact->number ?: $contact->wa_user_id) ? $from : null]);
        }

        if ($words !== null && ($stop = $this->wantsStop($words))) {
            $this->stop($contact, $in, $stop === 'only');
        } elseif ($words !== null && $contact->user && in_array(mb_strtoupper(trim($words, " .!\"'\n")), self::START, true)) {
            $this->notices->startNumber($contact);
            $in->update(['status' => 'handled', 'handled_at' => now()]);
            $this->say($contact, 'started', 'Welcome back. You get your InnovaKickstarter notices here again. Write STOP to end them.');
        } else {
            $this->tell($contact, $in, $words !== null);
        }
    }

    /** The person behind a number: whoever we wrote to last on it, then a user with this phone, then a stranger. */
    protected function who(?string $number, ?string $metaId, ?string $name): WhatsAppContact
    {
        $known = !$number && !$metaId ? null : WhatsAppContact::query()
            ->where(fn ($q) => $q->when($number, fn ($q) => $q->orWhere('number', $number))->when($metaId, fn ($q) => $q->orWhere('wa_user_id', $metaId)))
            ->withMax(['messages as wrote' => fn ($q) => $q->where('direction', 'out')->whereNotNull('sent_at')], 'id')->get()
            ->sortByDesc(fn ($c) => [$number && $c->number === $number ? 1 : 0, $c->user?->is_active ? 1 : 0, $c->user_id ? 1 : 0, (int) $c->wrote])->first();
        if (!$known?->user?->is_active && $number) {
            $user = User::whereNotNull('phone')->where('is_active', true)->get(['id', 'name', 'phone'])
                ->filter(fn ($u) => WhatsApp::digits($u->phone) === $number)->sortByDesc('id')->first();
            if ($user) {
                $known = WhatsAppContact::of($user); // takes over the stranger's history when there is one
            }
        }
        // They changed their number in the portal and still write from the old phone.
        $from = array_filter([$number, $metaId]);
        $known ??= $from ? WhatsAppContact::whereIn('wrote_from', $from)->where('last_in_at', '>', now()->subWeek())->latest('last_in_at')->first() : null;
        $known ??= WhatsAppContact::create(['number' => $number ? mb_substr($number, 0, 20) : null]);
        if ($metaId) {
            $known->wa_user_id = mb_substr($metaId, 0, 150);
        }
        if (!$known->user_id && $name) {
            $known->name = mb_substr($name, 0, 120);
        }
        $known->offsetUnset('wrote');
        $known->save();

        return $known;
    }

    /** @return 'only'|'words'|null only: nothing but the word; words: a sentence that asks for it, so the team reads it as well */
    protected function wantsStop(string $words): ?string
    {
        $text = trim(preg_replace('/[^\p{L}]+/u', ' ', mb_strtoupper(preg_replace('/[\'’`]/u', ' ', $words))));
        $parts = explode(' ', str_replace(['DON T', 'DO NOT', 'NO MORE'], ['DONT', 'DONT', 'NOMORE'], $text));
        if ($text === '' || count($parts) > 14) {
            return null;
        }
        if (!array_diff($parts, self::STOP)) {
            return 'only';
        }
        // "Please don't stop", "You never send me messages": the opposite, or something for the team.
        $said = implode(' ', $parts);
        if (preg_match('/\b(DONT|NEVER)( WANT)?( YOU)?( TO)? STOP|(?<!THANK |CAN |COULD )\b(YOU|I) (DONT|NEVER) (?!WANT|LIKE)|\bI (DONT|NEVER) (WANT|LIKE) TO (SEND|WRITE|TEXT)\b/u', $said)) {
            return null;
        }
        // "Stop disturbing me": short, and it begins with the word. But not "Stop at chapter 3" or "Arrêt maladie".
        if (count($parts) <= 3 && in_array($parts[0], self::STOP, true) && !preg_match('/^(STOP AT (?!ONCE)|ARR[EÊ]T (DE|MALADIE)\b|\S+ PAS\b)/u', $said)) {
            return 'words';
        }
        // "Ne m'envoyez plus de messages", "Je ne veux plus recevoir vos messages"; but not "Vous ne m'envoyez plus de messages".
        if (preg_match('/(?<!VOUS )\bNE (M (ENVOYEZ|[EÉ]CRIVEZ) PLUS|VEUX PLUS( RECEVOIR)?|PLUS (M ENVOYER|RECEVOIR))( (DE|CES|VOS|DES|LES|AUCUN))* (MESSAGES?|NOTIFICATIONS?|RAPPELS?|SMS)\b|^(SVP |S IL VOUS PLA[IÎ]T )?NE M (ENVOYEZ|[EÉ]CRIVEZ) PLUS( RIEN)?$|\bNE PLUS M [EÉ]CRIRE$/u', $said)) {
            return 'words';
        }
        $asks = array_intersect($parts, self::STOP) || (array_intersect($parts, self::NO) && array_intersect($parts, self::MESSAGES));

        return $asks && !array_diff($parts, self::STOP, self::NO, self::MESSAGES, self::AROUND) ? 'words' : null;
    }

    protected function stop(WhatsAppContact $contact, WhatsAppMessage $in, bool $only): void
    {
        $this->notices->stopNumber($contact);
        if ($only) {
            $in->update(['status' => 'handled', 'handled_at' => now()]);
        } else {
            $this->tellAdmins($contact, $in); // "I want to stop" can be about more than messages
        }
        $this->say($contact, 'stopped', 'You get no more notices here. Everything is still in your InnovaKickstarter account.' . ($contact->user_id ? ' If you want them back, write START.' : ''));
    }

    protected function tellAdmins(WhatsAppContact $contact, WhatsAppMessage $in): void
    {
        $told = $contact->messages()->where('direction', 'in')->where('status', 'received')->where('id', '<', $in->id)->where('created_at', '>', now()->subHour())->exists();
        if (!$told) {
            $first = $contact->user ? Bubble::first($contact->user->name) : ($contact->name ?: 'Somebody');
            foreach (User::role('admin')->where('is_active', true)->when($contact->user_id, fn ($q) => $q->where('id', '!=', $contact->user_id))->get() as $admin) {
                $note = Notification::send($admin, Notification::TYPE_NEW_MESSAGE, "💬 {$first} wrote on WhatsApp", Str::limit($in->body, 180),
                    ['action_url' => route('admin.support.index', ['tab' => 'whatsapp']), 'action_label' => 'Answer']);
                $this->notices->follow($note, 'admin_help', [$first], ['subject' => "chat:{$contact->id}"]);
            }
        }
    }

    /** The team hears that somebody wrote, and the person hears that it arrived. */
    protected function tell(WhatsAppContact $contact, WhatsAppMessage $in, bool $readable): void
    {
        $this->tellAdmins($contact, $in);
        if (!$readable) {
            $words = 'We can only read written messages here. Please write it in words, or send files in your InnovaKickstarter account.';
            // Six photos in a row get this answer once.
            if ($contact->messages()->where('kind', 'thanks')->where('body', $words)->where('created_at', '>', now()->subHours(12))->doesntExist()) {
                $this->say($contact, 'thanks', $words);
            }
        } elseif (!$contact->thanked_at || $contact->thanked_at->lt(now()->subHours(12))) {
            $this->say($contact, 'thanks', 'Your message has reached the I-NNOVA team. Somebody from the team will read it and answer you here.');
            $contact->update(['thanked_at' => now()]);
        }
    }

    protected function say(WhatsAppContact $contact, string $kind, string $text): void
    {
        WhatsAppMessage::create(['contact_id' => $contact->id, 'user_id' => $contact->user_id, 'direction' => 'out', 'kind' => $kind, 'body' => $text,
            'status' => 'waiting', 'send_after' => now(), 'expires_at' => now()->addHours(3)]);
    }

    protected function thing(string $type): string
    {
        return ['image' => 'a photo', 'video' => 'a video', 'audio' => 'a voice message', 'document' => 'a file', 'sticker' => 'a sticker',
            'location' => 'a place', 'contacts' => 'a contact'][$type] ?? 'something that cannot be shown here';
    }

    /** Meta approved, refused, paused or re-priced one of our texts. */
    protected function text(string $field, array $v): void
    {
        $name = (string) ($v['message_template_name'] ?? '');
        $kind = collect(Texts::ALL)->search(fn ($t) => $t[1] === $name);
        if ($kind === false) {
            return;
        }
        $t = WhatsAppState::change('texts', function ($texts) use ($name, $field, $v) {
            $t = ((array) $texts)[$name] ?? [];
            if ($field === 'message_template_status_update') {
                $event = (string) ($v['event'] ?? '');
                $t['status'] = ['REINSTATED' => 'APPROVED', 'UNARCHIVED' => 'APPROVED', 'FLAGGED' => $t['status'] ?? 'APPROVED'][$event] ?? $event;
                $t['reason'] = ($v['reason'] ?? 'NONE') !== 'NONE' ? $v['reason'] : null;
                $t['category'] = $v['message_template_category'] ?? $t['category'] ?? null;
            } elseif (!empty($v['new_category']) && empty($v['correct_category'])) {
                $t['category'] = $v['new_category']; // done; with correct_category it is only announced
            }

            return [$name => $t] + (array) $texts;
        })[$name];
        $example = '"' . Str::limit(Texts::render($kind, Texts::ALL[$kind][3]), 140) . '"';
        if (in_array($t['status'] ?? '', ['REJECTED', 'PAUSED', 'DISABLED'], true)) {
            $this->outbox->tellTeam('Meta does not allow one of our WhatsApp texts', "It is this one: {$example}", 'texts');
        } elseif ($field === 'template_category_update' && in_array('MARKETING', [$v['new_category'] ?? null, $v['correct_category'] ?? null], true) && !WhatsAppState::read('pay_more', false)) {
            $this->outbox->tellTeam('Meta counts one of our WhatsApp texts as advertising', "Such a message costs more, so it is not sent until you allow it. It is this one: {$example}", 'texts');
        }
    }
}
