<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppState;

/**
 * Every WhatsApp message the platform can start, word for word. Meta has to approve these texts before they can be sent.
 *
 * Rules of Meta that these texts follow (checked December 2026):
 * - a text never starts or ends with a {{n}}, and there are clearly more words than values;
 * - the words say what the message is about; nothing is praised or sold, or Meta counts it as advertising (it costs more);
 * - the footer has no values, the button leads to our own address with one value at its end.
 *
 * An approved text cannot simply be changed here: raise the number at the end of its name ("_1" becomes "_2"),
 * then press "Send the texts to Meta" again on Admin → WhatsApp.
 */
class Texts
{
    /** What the team can switch on and off, in the order of the page. 'default' is the state before anybody chose. */
    public const GROUPS = [
        'work' => ['title' => 'Work', 'about' => 'Approved, sent back for changes, or just checked', 'default' => true],
        'team' => ['title' => 'Messages from the team', 'about' => 'An answer to a question, or a message you wrote. A warning or a penalty only says that there is a message.', 'default' => true],
        'interview' => ['title' => 'Interviews', 'about' => 'Booked, moved, cancelled, and a reminder the day before', 'default' => true],
        'application' => ['title' => 'Applications', 'about' => 'Accepted, or needs a change. A refusal only says that there is an answer.', 'default' => true],
        'fees' => ['title' => 'Fees', 'about' => 'Payment received or not confirmed, and a fee that is due in 3 days', 'default' => true],
        'evening' => ['title' => 'Evening reminder', 'about' => 'Only for fellows who ask for it, at most once a day at 19:00', 'default' => true],
        'admin' => ['title' => 'For the team', 'about' => 'A fellow asks for help or writes on WhatsApp, and nobody has answered after 10 minutes', 'default' => true],
    ];

    public const FOOTER = 'Reply STOP to end these messages';

    /** kind => group, name at Meta, text, one example for each value, words on the button */
    public const ALL = [
        'work_approved' => ['work', 'iks_work_approved_1',
            'Hello {{1}}, your work "{{2}}" was checked and approved. The review with all comments is in your InnovaKickstarter account.',
            ['Ada', 'My first web page'], 'Read the review'],
        'work_back' => ['work', 'iks_work_back_1',
            'Hello {{1}}, your work "{{2}}" was checked and needs some changes before it can be approved. The comments of the reviewer are in your InnovaKickstarter account.',
            ['Ada', 'My first web page'], 'Read the comments'],
        'work_checked' => ['work', 'iks_work_checked_1',
            'Hello {{1}}, your work "{{2}}" was checked. The answer of the reviewer is in your InnovaKickstarter account.',
            ['Ada', 'My first web page'], 'Read the answer'],
        'work_several' => ['work', 'iks_work_several_1',
            'Hello {{1}}, {{2}} pieces of your work were checked. The results and the comments of the reviewer are in your InnovaKickstarter account.',
            ['Ada', '3'], 'See the results'],

        'answer' => ['team', 'iks_answer_1',
            'Hello {{1}}, the I-NNOVA team has answered the question you asked on {{2}}. You can read the answer in your InnovaKickstarter account.',
            ['Ada', '14 January'], 'Read the answer'],
        'team_message' => ['team', 'iks_team_message_1',
            'Hello {{1}}, you have a message from the I-NNOVA team about your internship. Please open your InnovaKickstarter account to read it.',
            ['Ada'], 'Read the message'],

        'interview_booked' => ['interview', 'iks_interview_booked_1',
            'Hello {{1}}, your interview "{{2}}" is booked for {{3}} at {{4}}. The details are in your InnovaKickstarter account.',
            ['Ada', 'Junior developer interview', 'Friday 15 January', '10:00'], 'See the details'],
        'interview_moved' => ['interview', 'iks_interview_moved_1',
            'Hello {{1}}, your interview "{{2}}" was moved to {{3}} at {{4}}. If this time does not suit you, please reply to this message.',
            ['Ada', 'Junior developer interview', 'Friday 15 January', '10:00'], 'See the details'],
        'interview_cancelled' => ['interview', 'iks_interview_cancelled_1',
            'Hello {{1}}, your interview "{{2}}" on {{3}} will not take place. The reason is in your InnovaKickstarter account.',
            ['Ada', 'Junior developer interview', 'Friday 15 January'], 'See the details'],
        'interview_tomorrow' => ['interview', 'iks_interview_tomorrow_1',
            'Hello {{1}}, this is a reminder: your interview "{{2}}" is tomorrow, {{3}}, at {{4}}. If you cannot come, please reply to this message today.',
            ['Ada', 'Junior developer interview', 'Friday 15 January', '10:00'], 'See the details'],

        'application_accepted' => ['application', 'iks_application_accepted_1',
            'Hello {{1}}, your application for an internship at I-NNOVA was accepted. Your dates and your next steps are in your InnovaKickstarter account.',
            ['Ada'], 'Open my account'],
        'application_change' => ['application', 'iks_application_change_1',
            'Hello {{1}}, the I-NNOVA team has read your internship application and needs a change before it can decide. What to change is written in your InnovaKickstarter account.',
            ['Ada'], 'See what to change'],
        'application_answer' => ['application', 'iks_application_answer_1',
            'Hello {{1}}, the I-NNOVA team has answered your internship application. You can read the answer in your InnovaKickstarter account.',
            ['Ada'], 'Read the answer'],

        'payment_received' => ['fees', 'iks_payment_received_1',
            'Hello {{1}}, we received your payment of {{2}} FCFA for "{{3}}". The receipt is in your InnovaKickstarter account.',
            ['Ada', '10 000', 'Internship fee'], 'See the receipt'],
        'payment_refused' => ['fees', 'iks_payment_refused_1',
            'Hello {{1}}, we could not confirm the payment receipt you sent for "{{2}}". The reason, and how to send it again, is in your InnovaKickstarter account.',
            ['Ada', 'Internship fee'], 'See the reason'],
        'fee_due' => ['fees', 'iks_fee_due_1',
            'Hello {{1}}, {{2}} FCFA for "{{3}}" are due on {{4}}. The details are in your InnovaKickstarter account. If you have paid already, please send your receipt there.',
            ['Ada', '10 000', 'Internship fee', 'Friday 15 January'], 'See the fee'],

        'evening' => ['evening', 'iks_evening_1',
            'Hello {{1}}, here is the evening reminder you asked for: {{2}} left on your list for today, about {{3}} minutes. Your list is in your InnovaKickstarter account.',
            ['Ada', '2 things', '25'], 'Open my list'],

        'admin_help' => ['admin', 'iks_admin_help_1',
            'Hello {{1}}, {{2}} has asked the I-NNOVA team for help and is waiting for an answer. The question is on the Support page of InnovaKickstarter.',
            ['Ada', 'Paul'], 'Read the question'],
    ];

    /** Hours after which a message is no use any more (24 when not listed). */
    public const LIFE = ['evening' => 1.5, 'application_accepted' => 72, 'application_change' => 72, 'application_answer' => 72];

    /** Seconds Meta may keep a message for a phone that is off (12 hours when not listed). */
    protected const KEEP = ['evening' => 7200, 'interview_tomorrow' => 21600];

    /** The messages about work that was checked: several of them in a row become one. */
    public const WORK = ['work_approved', 'work_back', 'work_checked'];

    public static function group(string $kind): ?string
    {
        return self::ALL[$kind][0] ?? null;
    }

    public static function template(string $kind): ?string
    {
        return self::ALL[$kind][1] ?? null;
    }

    public static function button(string $kind): string
    {
        return self::ALL[$kind][4] ?? 'Open';
    }

    /** The text with its values, as the person reads it. */
    public static function render(string $kind, array $values): string
    {
        $text = self::ALL[$kind][2];
        foreach (array_values($values) as $i => $v) {
            $text = str_replace('{{' . ($i + 1) . '}}', $v, $text);
        }

        return $text;
    }

    /** Meta refuses empty values, line breaks and long runs of spaces; long titles are cut. */
    public static function clean(array $values): array
    {
        return array_map(function ($v) {
            // Quotes and braces inside a title would break the sentence around it.
            $v = trim(preg_replace('/\s+/u', ' ', strtr(strip_tags((string) $v), ['"' => "'", '{' => '(', '}' => ')'])));

            return $v === '' ? '-' : \Illuminate\Support\Str::limit($v, 80, '…');
        }, array_values($values));
    }

    /** @return array<string, bool> group => switched on */
    public static function switches(): array
    {
        $saved = (array) WhatsAppState::read('notices', []);

        return collect(self::GROUPS)->map(fn ($g, $k) => (bool) ($saved[$k] ?? $g['default']))->all();
    }

    public static function isOn(string $kind): bool
    {
        return self::switches()[self::group($kind)] ?? false;
    }

    /** What Meta gets to approve. */
    public static function definition(string $kind, string $site): array
    {
        [, $name, $text, $examples, $button] = self::ALL[$kind];

        return [
            'name' => $name, 'language' => 'en', 'category' => 'UTILITY', 'parameter_format' => 'POSITIONAL',
            // How long Meta keeps the message for a phone that is off: what says "tomorrow" or "tonight" must not come later.
            'message_send_ttl_seconds' => self::KEEP[$kind] ?? 43200,
            'components' => [
                ['type' => 'BODY', 'text' => $text, 'example' => ['body_text' => [$examples]]],
                ['type' => 'FOOTER', 'text' => self::FOOTER],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => $button, 'url' => rtrim($site, '/') . '/w/{{1}}', 'example' => [rtrim($site, '/') . '/w/example']]]],
            ],
        ];
    }
}
