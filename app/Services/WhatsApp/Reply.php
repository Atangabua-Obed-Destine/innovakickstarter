<?php

namespace App\Services\WhatsApp;

/** What Meta answered to one call. */
class Reply
{
    public function __construct(
        public readonly bool $ok,
        public readonly array $data = [],
        public readonly string $code = '',
        public readonly string $said = '',   // Meta's own words
        public readonly bool $unsure = false, // no answer came back: the message may have gone out all the same
    ) {}

    /** Something is wrong with the account, not with this one message: everything waits until it is repaired. */
    public const ACCOUNT = ['0', '3', '10', '190', '368', '131005', '131031', '131042', '131048', '131064', '133010', '133006', '133008', '133009', '100-33'];

    /** Worth another try a little later. */
    public const LATER = ['1', '2', '4', '80007', '130429', '131000', '131016', '131056', '131057', '133004', 'offline'];

    /** This person cannot be reached: no more tries until they write to us or change their number. */
    public const PERSON = ['131026', '130403', '131030', '131021'];

    /** The approved text itself is missing, paused or different. */
    public const TEXT = ['132000', '132001', '132005', '132007', '132012', '132015', '132016'];

    public function isAccount(): bool
    {
        return in_array($this->code, self::ACCOUNT, true) || ((int) $this->code >= 200 && (int) $this->code <= 299 && strlen($this->code) === 3);
    }

    public function isLater(): bool
    {
        return in_array($this->code, self::LATER, true);
    }

    public function isPerson(): bool
    {
        return in_array($this->code, self::PERSON, true);
    }

    public function isText(): bool
    {
        return in_array($this->code, self::TEXT, true);
    }

    /** In plain words, with what to do. */
    public function why(): string
    {
        return self::explain($this->code, $this->said);
    }

    /** The same for somebody who has just pressed a button: nothing is tried again by itself then. */
    public function whyNow(): string
    {
        return $this->why() . ($this->isLater() ? ' Please try it again in a few minutes.' : '');
    }

    public static function explain(?string $code, string $said = ''): string
    {
        return match (true) {
            $code === 'offline' => 'The server could not reach Meta. This usually passes by itself.',
            $code === 'silent' => 'Meta did not answer in time. The message may have arrived all the same.',
            $code === '190', $code === '0' => 'The access key has expired or is not right. Make a new one (step 4) and save it.',
            in_array($code, ['3', '10', '131005'], true), $code !== null && preg_match('/^2\d\d$/', $code) === 1 => 'The access key is not allowed to do this. Make it again with both permissions and everything assigned (step 4).',
            $code === '100', $code === '100-33' => 'Meta did not accept one of the values, most often a wrong ID. Compare the two IDs again (step 3).',
            $code === '131008', $code === '131009' => 'Meta did not accept a value inside this message.',
            $code === '131026' => 'WhatsApp cannot reach this number: it is not on WhatsApp, or the app is very old.',
            $code === '130403' => 'Our own number has blocked this person. You can change that in WhatsApp Manager.',
            $code === '131021' => 'This is the number the messages are sent from. Use another phone.',
            $code === '131030' => 'This is still Meta\'s test number, and it only writes to phones you added there (step 3).',
            $code === '131047' => 'More than 24 hours have passed since their last message, so only approved texts can be sent.',
            $code === '131042' => 'Meta could not charge the card. Add or update it (step 6).',
            $code === '131048' => 'Meta limits our number because people blocked or reported messages. Look at WhatsApp Manager.',
            $code === '131049' => 'Meta held this message back so that the person does not get too many.',
            $code === '131064' => 'Meta limits our account because texts were in the wrong category. Look at WhatsApp Manager.',
            $code === '131056', $code === '130429', $code === '80007', $code === '4' => 'Too many messages in a short time.',
            $code === '132001' => 'This text is not approved by Meta yet, or was deleted there (step 9).',
            in_array($code, ['132000', '132005', '132012'], true) => 'The text at Meta is not the same as ours. Open it in WhatsApp Manager and write it exactly as it stands in step 9, with every {{1}} and {{2}}. Then press "Ask Meta again" there.',
            $code === '132007' => 'Meta says this text breaks a rule. Look at it in WhatsApp Manager.',
            $code === '132015', $code === '132016' => 'Meta has paused this text, most often because people reported it.',
            $code === '133005', $code === '136025' => 'Wrong PIN: this number already has one. Use it, or change it in WhatsApp Manager → Phone numbers → Two-step verification.',
            $code === '133016' => 'Too many tries with this number. Wait three days, then try again.',
            $code === '133010', $code === '133006' => 'The number is not registered for sending yet (step 5).',
            $code === '368', $code === '131031' => 'Meta has blocked the account. Look at WhatsApp Manager to see why.',
            in_array($code, ['1', '2', '131000', '131016', '133004', '500', '502', '503', '504'], true) => 'Meta had a problem of its own.',
            default => $said !== '' ? "Meta says: {$said}" : 'Meta refused it without a reason.',
        };
    }
}
