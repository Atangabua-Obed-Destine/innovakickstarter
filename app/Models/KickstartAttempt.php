<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One downloaded input and what the fellow uploaded for it. */
class KickstartAttempt extends Model
{
    use HasUuids;

    public const GRACE_SECONDS = 15; // network slack after the timer

    protected $fillable = ['entry_id', 'test_set_id', 'input_id', 'is_practice', 'downloaded_at', 'deadline_at', 'submitted_at', 'status',
        'output', 'source_path', 'source_name', 'similarity', 'similar_to_attempt_id'];

    protected $hidden = ['output'];

    protected function casts(): array
    {
        return [
            'is_practice' => 'boolean',
            'downloaded_at' => 'datetime',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'similarity' => 'float',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(KickstartEntry::class, 'entry_id');
    }

    public function testSet(): BelongsTo
    {
        return $this->belongsTo(KickstartTestSet::class, 'test_set_id');
    }

    public function input(): BelongsTo
    {
        return $this->belongsTo(KickstartInput::class, 'input_id');
    }

    public function similarTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'similar_to_attempt_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && now()->lte($this->deadline_at->copy()->addSeconds(self::GRACE_SECONDS));
    }

    /** Every download has its own name, so a second try is not run on the first file by mistake. */
    public function fileName(): string
    {
        $p = $this->testSet->problem;

        return "{$p->letter}-{$this->testSet->kind}-" . substr($this->id, -4) . ".{$p->input_extension}";
    }

    public function secondsLeft(): int
    {
        return max(0, (int) now()->diffInSeconds($this->deadline_at, false));
    }
}
