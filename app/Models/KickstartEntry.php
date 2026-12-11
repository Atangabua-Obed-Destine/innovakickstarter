<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A fellow's registration in a round, with their division, pledge and (after the round) rank and verification. */
class KickstartEntry extends Model
{
    use HasUuids;

    public const DIVISIONS = ['rookie' => 'Rookie', 'open' => 'Open'];

    protected $fillable = ['round_id', 'fellow_id', 'division', 'chapter_at_entry', 'pledged_at', 'score', 'penalty_seconds', 'rank',
        'verified_at', 'verified_by', 'verification_note', 'disqualified_at', 'disqualified_reason'];

    protected function casts(): array
    {
        return [
            'pledged_at' => 'datetime',
            'verified_at' => 'datetime',
            'disqualified_at' => 'datetime',
            'score' => 'integer',
            'penalty_seconds' => 'integer',
            'rank' => 'integer',
            'chapter_at_entry' => 'integer',
        ];
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(KickstartRound::class, 'round_id');
    }

    public function fellow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fellow_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(KickstartAttempt::class, 'entry_id');
    }

    public function divisionLabel(): string
    {
        return self::DIVISIONS[$this->division] ?? ucfirst($this->division);
    }

    public function penaltyLabel(): string
    {
        $s = $this->penalty_seconds;

        return sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60);
    }
}
