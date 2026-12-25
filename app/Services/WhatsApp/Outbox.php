<?php

namespace App\Services\WhatsApp;

use App\Enums\InterviewStatus;
use App\Models\Fee;
use App\Models\HelpRequest;
use App\Models\InterviewSession;
use App\Models\Notification;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppState;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends what waits, once a minute (whatsapp:send). Just before sending it asks again: did the person read it in the
 * portal by now, did they stop, is it night, is the text approved? One message a minute for each person at most.
 */
class Outbox
{
    /** Answers to somebody who is writing right now: also at night, and without their yes to notices. */
    public const TALK = ['reply', 'thanks', 'stopped', 'started'];

    public function __construct(protected Meta $meta) {}

    /** @return array{sent: int, skipped: int, failed: int} */
    public function run(int $seconds = 45): array
    {
        $count = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        // A run that was cut off in the middle: nobody knows whether Meta got it, so it is not sent twice.
        WhatsAppMessage::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'failed_at' => now(), 'error_code' => 'silent', 'error' => Reply::explain('silent'), 'updated_at' => now()]);

        if (Meta::mode() === 'off') {
            $count['skipped'] = WhatsAppMessage::where('status', 'waiting')->update(['status' => 'skipped', 'reason' => 'off', 'updated_at' => now()]);

            return $count;
        }
        if ($this->paused()) {
            return $count;
        }

        $end = microtime(true) + $seconds;
        $done = [];
        $waiting = WhatsAppMessage::with('contact.user', 'notification')->where('status', 'waiting')->where('send_after', '<=', now())
            ->orderBy('send_after')->orderBy('id')->limit(200)->get();
        foreach ($waiting as $m) {
            if (microtime(true) >= $end || $this->paused()) {
                break;
            }
            if (isset($done[$m->contact_id])) {
                continue; // one at a time for each person; the next one goes in a minute
            }
            $result = $this->one($m);
            if ($result === 'sent') {
                $done[$m->contact_id] = true;
            }
            if (isset($count[$result])) {
                $count[$result]++;
            }
        }

        return $count;
    }

    /** @return 'sent'|'skipped'|'failed'|'later' */
    public function one(WhatsAppMessage $m): string
    {
        if (WhatsAppMessage::whereKey($m->id)->where('status', 'waiting')->update(['status' => 'sending', 'updated_at' => now()]) === 0) {
            return 'later'; // somebody else took it, or it was put together with another one
        }
        $m->refresh();
        $contact = $m->contact;
        if ($contact?->user) {
            $contact = WhatsAppContact::of($contact->user); // the number they have today
            $m->setRelation('contact', $contact);
        }
        if ($reason = $this->pointless($m, $contact)) {
            $m->skip($reason);

            return 'skipped';
        }
        if (!in_array($m->kind, self::TALK, true) && ($morning = $this->night())) {
            return $this->later($m, $morning);
        }
        if (in_array($m->kind, Texts::WORK, true) && ($contact->noticesOpen() || self::approved(Texts::template('work_several')))) {
            $this->joinWork($m);
        }

        return $this->deliver($m, $contact);
    }

    /** A reason to send nothing, or null. */
    protected function pointless(WhatsAppMessage $m, ?WhatsAppContact $contact): ?string
    {
        if ($m->expires_at?->isPast()) {
            return 'too_late';
        }
        if (!$contact?->address()) {
            return 'no_number';
        }
        $user = $contact->user;
        if (Meta::mode() === 'test' && !$user?->isAdmin()) {
            return 'team_only';
        }
        if (in_array($m->kind, self::TALK, true)) {
            return null;
        }
        // A message that was put back after a failure may be older than what was said since.
        if ($m->subject && WhatsAppMessage::where('user_id', $m->user_id)->where('subject', $m->subject)->where('id', '>', $m->id)->exists()) {
            return 'replaced';
        }
        if ($m->kind !== 'interview_cancelled' && preg_match('/^interview:(.+)$/', (string) $m->subject, $x)
            && InterviewSession::whereKey($x[1])->where('status', InterviewStatus::SCHEDULED)->doesntExist()) {
            return 'replaced'; // cancelled, over or deleted since
        }
        if ($m->kind === 'fee_due' && preg_match('/^fee:(.+)$/', (string) $m->subject, $x)
            && Fee::whereKey($x[1])->whereNotIn('status', [Fee::STATUS_PAID, Fee::STATUS_WAIVED])->where('updated_at', '<=', $m->created_at)->doesntExist()) {
            return 'replaced'; // paid, waived, deleted or given a new date since
        }
        if (!$user || !$user->is_active || ($user->suspended_at && !$user->suspended_until?->isPast())) {
            return 'closed';
        }
        if (!$contact->agrees()) {
            return 'stopped';
        }
        if (!Texts::isOn($m->kind)) {
            return 'off';
        }
        if ($contact->problem || !$contact->number) {
            return $contact->problem ? 'unreachable' : 'no_number';
        }

        return $this->seen($m) ? 'seen' : null;
    }

    protected function seen(WhatsAppMessage $m): bool
    {
        if ($notes = $m->values['notes'] ?? null) { // several in one: read only when all of them are
            return Notification::whereIn('id', $notes)->where('is_read', false)->doesntExist();
        }
        if ($m->notification_id && ($m->notification === null || $m->notification->is_read)) {
            return true;
        }
        if (preg_match('/^help:(\d+)$/', (string) $m->subject, $x)) {
            return HelpRequest::whereKey($x[1])->where('status', 'open')->doesntExist();
        }
        if (preg_match('/^chat:(\d+)$/', (string) $m->subject, $x)) {
            return WhatsAppMessage::where('contact_id', $x[1])->where('direction', 'in')->where('status', 'received')->doesntExist();
        }

        return false;
    }

    /** Several pieces of work checked in a row become one message. */
    protected function joinWork(WhatsAppMessage $m): void
    {
        $others = WhatsAppMessage::with('notification')->where('contact_id', $m->contact_id)->where('status', 'waiting')->whereIn('kind', Texts::WORK)->get()
            ->reject(fn ($o) => $this->seen($o));
        if ($others->isEmpty()) {
            return;
        }
        WhatsAppMessage::whereIn('id', $others->pluck('id'))->update(['status' => 'skipped', 'reason' => 'joined', 'updated_at' => now()]);
        // It is about all of them now: it no longer ends with the first one.
        $m->update(['kind' => 'work_several', 'subject' => null, 'expires_at' => $others->pluck('expires_at')->push($m->expires_at)->filter()->max(), 'url' => Notices::path(route('notifications.index')),
            'values' => ['words' => [$m->values['words'][0], (string) ($others->count() + 1)], 'notes' => $others->pluck('notification_id')->push($m->notification_id)->filter()->values()->all()]]);
    }

    protected function deliver(WhatsAppMessage $m, WhatsAppContact $contact): string
    {
        $known = isset(Texts::ALL[$m->kind]);
        $to = $known ? $contact->number : $contact->address(); // a notice goes to the number in the portal, an answer to the phone that asked
        if (!$known || $contact->noticesOpen()) {
            // Free words: the whole answer can be in the chat itself.
            $body = $known
                ? ($m->values['rich'] ?? Texts::render($m->kind, $m->values['words'])) . "\n\n" . Texts::button($m->kind) . ': ' . Notices::site() . '/w/' . $m->code
                : (string) $m->body;
            $reply = $this->meta->text($to, $body);
            if (!$reply->ok && $reply->code === '131047' && $known) {
                $contact->update(['last_in_at' => null]); // the 24 hours are over after all: use the approved text

                return $this->deliver($m, $contact);
            }
            $m->template = null;
        } else {
            $name = Texts::template($m->kind);
            if (!self::approved($name)) {
                return $this->later($m, now()->addMinutes(30));
            }
            $body = Texts::render($m->kind, $m->values['words']);
            $reply = $this->meta->template($to, $name, $m->values['words'], $m->code);
            $m->template = $name;
        }
        $m->body = $body;
        $m->sent_to = $to;
        $m->tries++;

        return $this->settle($m, $contact, $reply);
    }

    /** Write down what Meta answered, and decide what happens next. */
    protected function settle(WhatsAppMessage $m, WhatsAppContact $contact, Reply $reply): string
    {
        if ($reply->ok) {
            $wamid = $reply->data['messages'][0]['id'] ?? null;
            $m->fill(['status' => 'sent', 'sent_at' => now(), 'wamid' => $wamid, 'error_code' => null, 'error' => null])->save();
            if (WhatsAppState::read('paused') && !$this->paused()) {
                WhatsAppState::forget('paused'); // the time is over and it works again
            }
            if ($wamid && ($early = Cache::pull("wa-early:{$wamid}"))) {
                $this->status($early); // the delivery report was faster than our own note
            }

            return 'sent';
        }
        if ($this->again($m, $reply)) {
            return 'later';
        }
        $this->failed($m, $contact, $reply);

        return 'failed';
    }

    /** A trouble that passes: the message goes back on the list, until its own time is over. Only what the platform sends by itself. */
    protected function again(WhatsAppMessage $m, Reply $reply): bool
    {
        if (!$m->expires_at || str_starts_with((string) $m->key, 'try:') || !($reply->isAccount() || $reply->isLater())) {
            return false;
        }
        if ($reply->isAccount()) {
            $this->pause($reply);
            $m->tries = max(0, $m->tries - 1);
            $minutes = 30;
        } else {
            $minutes = [1 => 2, 2 => 10, 3 => 45][$m->tries] ?? 60;
        }
        $m->fill(['wamid' => null, 'sent_at' => null, 'tries' => min(200, $m->tries)]);
        $this->later($m, now()->addMinutes($minutes), $reply);

        return true;
    }

    /** Did it go to the number this person has now? Otherwise a report says nothing about them. */
    protected function samePhone(WhatsAppMessage $m, ?WhatsAppContact $contact): bool
    {
        return $contact !== null && $m->sent_to !== null && $m->sent_to === ($contact->number ?: $contact->wa_user_id);
    }

    protected function failed(WhatsAppMessage $m, ?WhatsAppContact $contact, Reply $reply): void
    {
        $m->fill(['status' => 'failed', 'failed_at' => now(), 'error_code' => mb_substr($reply->code, 0, 20), 'error' => mb_substr($reply->why(), 0, 500)])->save();
        if ($reply->isPerson() && $this->samePhone($m, $contact)) {
            $contact->update(['problem' => $reply->code === '130403' ? 'blocked' : 'unreachable']);
        }
        if ($reply->isText() && $m->template) {
            // Not used again until the texts are looked up at Meta (the check button, or whatsapp:check in the morning).
            WhatsAppState::change('texts', fn ($texts) => array_diff_key((array) $texts, [$m->template => 1]));
            // The example names, so no fellow stands in the bell and every text is reported once a day.
            $this->tellTeam('A WhatsApp text cannot be sent', 'It is this one: "' . Str::limit(Texts::render($m->kind, Texts::ALL[$m->kind][3]), 140) . '" ' . $reply->why(), 'texts');
        }
        Log::warning('WhatsApp: not sent', ['message' => $m->id, 'kind' => $m->kind, 'code' => $reply->code]);
    }

    protected function later(WhatsAppMessage $m, Carbon $when, ?Reply $why = null): string
    {
        $m->fill(['status' => 'waiting', 'send_after' => $when, 'error_code' => $why?->code, 'error' => $why ? mb_substr($why->why() . ' It is tried again.', 0, 500) : null])->save();

        return 'later';
    }

    /** A delivery report from Meta. */
    public function status(array $s): void
    {
        $wamid = (string) ($s['id'] ?? '');
        $new = (string) ($s['status'] ?? '');
        if ($wamid === '' || !in_array($new, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }
        $m = WhatsAppMessage::with('contact')->where('wamid', $wamid)->where('direction', 'out')->first();
        if (!$m) {
            Cache::put("wa-early:{$wamid}", $s, now()->addMinutes(10));

            return;
        }
        // A report about a number they no longer have must not tie its new owner to them.
        $same = $this->samePhone($m, $m->contact);
        if ($same && !empty($s['recipient_user_id']) && $m->contact->wa_user_id !== $s['recipient_user_id']) {
            $m->contact->update(['wa_user_id' => mb_substr($s['recipient_user_id'], 0, 150)]);
        }
        $at = !empty($s['timestamp']) ? Carbon::createFromTimestamp((int) $s['timestamp'])->setTimezone(config('app.timezone')) : now();
        if ($new === 'failed') {
            if (in_array($m->status, ['delivered', 'read', 'failed'], true)) {
                return;
            }
            $e = (array) ($s['errors'][0] ?? []);
            $reply = new Reply(false, code: (string) ($e['code'] ?? ''), said: trim(($e['title'] ?? '') . ' ' . ($e['error_data']['details'] ?? '')));
            if ($this->again($m, $reply)) {
                return; // Meta took it, could not deliver it, and said so: sending it again cannot double it
            }
            $this->failed($m, $m->contact, $reply);
            if ($reply->isAccount() && !str_starts_with((string) $m->key, 'try:')) { // an example does not wait: the guide says why it did not arrive
                $this->pause($reply);
            }
            if ($m->kind === 'reply') {
                $this->reopen($m, $reply);
            }

            return;
        }
        $column = $new . '_at';
        $m->{$column} = $m->{$column} ?? $at;
        if (WhatsAppMessage::RANK[$new] > (WhatsAppMessage::RANK[$m->status] ?? 0)) {
            $m->status = $new;
        }
        $m->save();
        if ($new !== 'sent' && $same && $m->contact->problem) {
            $m->contact->update(['problem' => null]); // it arrived: the number works, whatever happened before
        }
    }

    /** Our answer did not arrive after all: the question waits again, and the person who wrote the answer hears it. */
    protected function reopen(WhatsAppMessage $m, Reply $reply): void
    {
        $m->contact?->messages()->where('direction', 'in')->where('status', 'handled')->where('handled_by', $m->sent_by)->where('handled_at', '>=', $m->created_at)
            ->update(['status' => 'received', 'handled_at' => null, 'handled_by' => null, 'updated_at' => now()]);
        if ($m->sender) {
            Notification::send($m->sender, Notification::TYPE_SYSTEM_ANNOUNCEMENT, 'Your answer on WhatsApp did not arrive', "It was for {$m->contact?->label()}. {$reply->why()}",
                ['action_url' => route('admin.support.index', ['tab' => 'whatsapp']), 'action_label' => 'Open the chat', 'priority' => Notification::PRIORITY_HIGH]);
        }
    }

    /** An example for a phone of the team: at once, at any hour, and with the reason when it does not work. */
    public function now(WhatsAppMessage $m, WhatsAppContact $contact): Reply
    {
        $to = $contact->number;
        $name = Texts::template($m->kind);
        $body = Texts::render($m->kind, $m->values['words']);
        $reply = match (true) {
            !Meta::hasKeys() => new Reply(false, code: '190'),
            !$to => new Reply(false, code: '131009'),
            self::approved($name) => $this->meta->template($to, $name, $m->values['words'], $m->code),
            $contact->noticesOpen() => $this->meta->text($to, $body . "\n\n" . Texts::button($m->kind) . ': ' . Notices::site() . '/w/' . $m->code),
            default => new Reply(false, code: '132001'),
        };
        $m->fill(['body' => $body, 'sent_to' => $to, 'template' => self::approved($name) ? $name : null]);
        if ($reply->ok) {
            $this->settle($m, $contact, $reply);
        } else {
            $m->template = null; // a failed example says nothing about the text itself
            $this->failed($m, $contact, $reply);
        }

        return $reply;
    }

    /**
     * An answer typed by the team on the Support page or in the bubble. Goes out at once.
     *
     * @param int|null $upTo the last message that was on the screen: what came after it still waits for an answer
     */
    public function answer(WhatsAppContact $contact, User $admin, string $text, ?int $upTo = null): Reply
    {
        if (!Meta::hasKeys()) {
            return new Reply(false, code: '190');
        }
        if (!$contact->canWrite()) {
            return new Reply(false, code: '131047');
        }
        $asked = $contact->messages()->where('direction', 'in')->latest('id')->first();
        $m = WhatsAppMessage::create(['contact_id' => $contact->id, 'user_id' => $contact->user_id, 'direction' => 'out', 'kind' => 'reply', 'body' => $text,
            'status' => 'sending', 'sent_by' => $admin->id, 'sent_to' => $contact->address(), 'tries' => 1]);
        $reply = $this->meta->text($contact->address(), $text);
        if (!$reply->ok) {
            $this->failed($m, $contact, $reply);

            return $reply;
        }
        $this->handled($contact, $admin, $upTo);
        // "Somebody will answer you here" has no use after the answer.
        $contact->messages()->where('kind', 'thanks')->where('status', 'waiting')->update(['status' => 'skipped', 'reason' => 'replaced', 'updated_at' => now()]);
        $this->settle($m, $contact, $reply);
        if ($m->fresh()->status === 'failed') { // the report was faster than we are
            return new Reply(false, code: (string) $m->fresh()->error_code);
        }
        if ($asked?->wamid) {
            $this->meta->seen($asked->wamid);
        }

        return $reply;
    }

    public function handled(WhatsAppContact $contact, User $admin, ?int $upTo = null): void
    {
        $contact->messages()->where('direction', 'in')->where('status', 'received')->when($upTo, fn ($q) => $q->where('id', '<=', $upTo))
            ->update(['status' => 'handled', 'handled_at' => now(), 'handled_by' => $admin->id, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ is it allowed right now?

    /** At night: the next morning. In the day: null. */
    public function night(): ?Carbon
    {
        $now = now(config('whatsapp.timezone'));
        $morning = $now->copy()->setTime((int) config('whatsapp.quiet_to'), 0);
        if ($now->hour >= (int) config('whatsapp.quiet_from')) {
            $morning->addDay();
        } elseif ($now->hour >= (int) config('whatsapp.quiet_to')) {
            return null;
        }

        return $morning->setTimezone(config('app.timezone'));
    }

    /** Approved by Meta, and at the price we expect. */
    public static function approved(?string $name): bool
    {
        $t = ((array) WhatsAppState::read('texts', []))[$name] ?? null;

        return ($t['status'] ?? null) === 'APPROVED' && (($t['category'] ?? '') !== 'MARKETING' || WhatsAppState::read('pay_more', false));
    }

    public function paused(): bool
    {
        $until = WhatsAppState::read('paused')['until'] ?? null;

        return $until && Carbon::parse($until)->isFuture();
    }

    protected function pause(Reply $reply): void
    {
        $since = WhatsAppState::read('paused')['since'] ?? now()->toIso8601String();
        WhatsAppState::write('paused', ['until' => now()->addMinutes(30)->toIso8601String(), 'since' => $since, 'code' => $reply->code, 'why' => $reply->why()]);
        $this->tellTeam('WhatsApp messages are waiting', $reply->why() . ' What waits goes out by itself when this is repaired within a day.');
    }

    /** The team hears about the same problem once a day at most. */
    public function tellTeam(string $title, string $text, ?string $tab = null): void
    {
        if (!Cache::add('wa-told:' . md5($title . $text), 1, now()->addDay())) {
            return;
        }
        foreach (User::role('admin')->where('is_active', true)->get() as $admin) {
            Notification::send($admin, Notification::TYPE_SYSTEM_ANNOUNCEMENT, $title, $text,
                ['action_url' => route('admin.whatsapp.index', array_filter(['tab' => $tab])), 'action_label' => 'Open WhatsApp', 'priority' => Notification::PRIORITY_HIGH]);
        }
    }
}
