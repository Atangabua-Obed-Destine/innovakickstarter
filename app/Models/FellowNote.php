<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A private admin note about a fellow, optionally with a follow-up date ("call her again on Friday"). */
class FellowNote extends Model
{
    protected $fillable = ['fellow_id', 'author_id', 'body', 'follow_up_on', 'follow_up_done_at', 'done_by'];

    protected function casts(): array
    {
        return ['follow_up_on' => 'date', 'follow_up_done_at' => 'datetime'];
    }

    public function fellow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fellow_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    /** Follow-ups not yet done. */
    public function scopeOpenFollowUps(Builder $q): Builder
    {
        return $q->whereNotNull('follow_up_on')->whereNull('follow_up_done_at');
    }

    /** The follow-up is done; what came out of it becomes a note of its own. */
    public function finish(User $admin, ?string $outcome = null): void
    {
        $this->update(['follow_up_done_at' => now(), 'done_by' => $admin->id]);
        if (filled($outcome)) {
            self::create(['fellow_id' => $this->fellow_id, 'author_id' => $admin->id, 'body' => 'Follow-up done: ' . $outcome]);
        }
    }

    public function isOverdue(): bool
    {
        return $this->follow_up_on && !$this->follow_up_done_at && $this->follow_up_on->lt(today());
    }
}
