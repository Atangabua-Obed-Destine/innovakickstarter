<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** One WhatsApp message, out or in, from "waiting" to "read". */
class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $guarded = ['id'];

    protected $casts = [
        'values' => 'array', 'send_after' => 'datetime', 'expires_at' => 'datetime', 'sent_at' => 'datetime', 'delivered_at' => 'datetime',
        'read_at' => 'datetime', 'failed_at' => 'datetime', 'opened_at' => 'datetime', 'handled_at' => 'datetime',
    ];

    /** A state never goes backwards: "delivered" that arrives after "read" changes nothing, and neither does "sent" after "failed". */
    public const RANK = ['waiting' => 0, 'sending' => 1, 'sent' => 2, 'failed' => 2, 'delivered' => 3, 'read' => 4];

    /** Not sent, although the person should have got it. */
    public const LOST = ['too_late', 'no_number', 'unreachable'];

    /** Why a message was not sent, in words for the team. */
    public const REASONS = [
        'seen' => 'Already read in the portal',
        'replaced' => 'Newer news about the same thing',
        'joined' => 'Put together with another message',
        'stopped' => 'They do not want WhatsApp messages',
        'closed' => 'The account is switched off',
        'no_number' => 'No usable phone number',
        'unreachable' => 'WhatsApp cannot reach this number',
        'too_late' => 'It could not go out in time',
        'off' => 'These messages were switched off',
        'team_only' => 'Test: only the team gets messages',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(WhatsAppContact::class, 'contact_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(Notification::class);
    }

    public static function newCode(): string
    {
        do {
            $code = Str::lower(Str::random(10));
        } while (static::where('code', $code)->exists());

        return $code;
    }

    public function skip(string $reason): void
    {
        $this->update(['status' => 'skipped', 'reason' => $reason]);
    }

    /** Why it did not go, for the team. What was "tried again" and is over now no longer says so. */
    public function why(): ?string
    {
        if ($this->status !== 'skipped') {
            return $this->error ?: (self::REASONS[$this->reason] ?? $this->reason);
        }
        $last = $this->reason === 'too_late' && $this->error ? ' ' . trim(str_replace('It is tried again.', '', $this->error)) : '';

        return (self::REASONS[$this->reason] ?? $this->reason) . ($last ? '.' . $last : '');
    }

    public function stateLabel(): string
    {
        return match ($this->status) {
            'waiting', 'sending' => 'Waiting',
            'sent' => 'Sent',
            'delivered' => 'Arrived',
            'read' => 'Read',
            'failed' => 'Not sent',
            'skipped' => in_array($this->reason, ['seen', 'replaced', 'joined'], true) ? 'Not needed' : 'Not sent',
            'received' => 'Waits for an answer',
            default => 'Answered',
        };
    }
}
