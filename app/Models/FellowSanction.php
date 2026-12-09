<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A step on the sanctions ladder, always with a reason and who decided it:
 * warning (recorded, the fellow must acknowledge it), hold (can learn but not start
 * or submit work), suspension (cannot sign in until it ends) and removal (account off).
 */
class FellowSanction extends Model
{
    public const WARNING = 'warning';
    public const HOLD = 'hold';
    public const SUSPENSION = 'suspension';
    public const REMOVAL = 'removal';

    public const LEVELS = [
        self::WARNING => ['label' => 'Formal warning', 'icon' => '⚠️', 'color' => 'amber',
            'effect' => 'Recorded on their file. A pop-up shows the reason and they must acknowledge it. Nothing is blocked.'],
        self::HOLD => ['label' => 'Progress hold', 'icon' => '⏸️', 'color' => 'orange',
            'effect' => 'They can still read lessons, review and ask for help, but cannot start or submit activities, interviews or competitions.'],
        self::SUSPENSION => ['label' => 'Suspension', 'icon' => '⛔', 'color' => 'red',
            'effect' => 'Signed out at once and cannot sign in until the end date (or until lifted). They see the reason at sign-in.'],
        self::REMOVAL => ['label' => 'Removal', 'icon' => '🚫', 'color' => 'red',
            'effect' => 'Account switched off and signed out at once. Lifting it switches the account back on.'],
    ];

    protected $fillable = ['fellow_id', 'issued_by', 'level', 'reason', 'ends_at', 'announcement_id', 'lifted_at', 'lifted_by', 'lift_reason'];

    protected function casts(): array
    {
        return ['ends_at' => 'datetime', 'lifted_at' => 'datetime'];
    }

    public function fellow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fellow_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    /** Still in force: not lifted and not past its end date. Warnings stay "in force" as a record. */
    public function scopeInForce(Builder $q): Builder
    {
        return $q->whereNull('lifted_at')->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function isInForce(): bool
    {
        return !$this->lifted_at && (!$this->ends_at || $this->ends_at->isFuture());
    }

    public function meta(): array
    {
        return self::LEVELS[$this->level] ?? ['label' => ucfirst($this->level), 'icon' => '•', 'color' => 'dark', 'effect' => ''];
    }
}
