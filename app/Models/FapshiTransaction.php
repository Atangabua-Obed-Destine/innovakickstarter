<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One online Mobile Money payment attempt (Fapshi) against a fee.
 * See App\Services\Payment\FeeGatewayPayment for the rules.
 */
class FapshiTransaction extends Model
{
    /** Still waiting for the fellow or the operator. */
    public const OPEN_STATUSES = ['created', 'pending'];

    /** Settled one way or another; never re-queried. */
    public const TERMINAL_STATUSES = ['successful', 'failed', 'expired', 'mismatched', 'refundable'];

    /** Money arrived but did not settle a fee: a person must refund or chase it. */
    public const NEEDS_ATTENTION_STATUSES = ['mismatched', 'refundable'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fee_amount' => 'decimal:2',
            'charged_amount' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'revenue' => 'decimal:2',
            'raw_request' => 'array',
            'raw_response' => 'array',
            'initiated_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function fee(): BelongsTo
    {
        return $this->belongsTo(Fee::class);
    }

    public function fellow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fellow_id');
    }

    public function feePayment(): BelongsTo
    {
        return $this->belongsTo(FeePayment::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function needsAttention(): bool
    {
        return in_array($this->status, self::NEEDS_ATTENTION_STATUSES, true);
    }

    /** Measured from initiated_at: the row is written before the link exists. */
    public function linkHasExpired(): bool
    {
        $started = $this->initiated_at ?? $this->created_at;

        return $started !== null
            && $started->copy()->addHours((int) config('fapshi.link_lifetime_hours', 24))->isPast();
    }

    /** What Fapshi kept, when known. */
    public function commissionTaken(): ?float
    {
        if ($this->amount_received === null || $this->revenue === null) {
            return null;
        }

        return round((float) $this->amount_received - (float) $this->revenue, 2);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'created' => 'Link opened',
            'pending' => 'Waiting for confirmation',
            'successful' => 'Paid',
            'failed' => 'Failed',
            'expired' => 'Expired',
            'mismatched' => 'Needs checking',
            'refundable' => 'Refund due',
            default => ucfirst($this->status),
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'successful' => 'green',
            'failed', 'mismatched' => 'red',
            'refundable' => 'amber',
            'expired' => 'dark',
            default => 'blue',
        };
    }
}
