<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Kickstart Round: a timed, ranked round for one track. Its state comes from the clock:
 * draft (not published) → upcoming → live → ended. After it ends the problems stay open for practice.
 */
class KickstartRound extends Model
{
    use HasUuids;

    public const TIMEZONE = 'Africa/Douala'; // WAT, shown to fellows

    protected $fillable = ['track_id', 'slug', 'number', 'is_warmup', 'title', 'intro', 'starts_at', 'duration_minutes', 'rookie_max_chapter', 'published_at', 'finalized_at'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'published_at' => 'datetime',
            'finalized_at' => 'datetime',
            'number' => 'integer',
            'is_warmup' => 'boolean',
            'duration_minutes' => 'integer',
            'rookie_max_chapter' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    public function problems(): HasMany
    {
        return $this->hasMany(KickstartProblem::class, 'round_id')->orderBy('sort')->orderBy('letter');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(KickstartEntry::class, 'round_id');
    }

    public function scopeRanked($query)
    {
        return $query->where('is_warmup', false);
    }

    public function scopePublished($query)
    {
        return $query->whereNotNull('published_at');
    }

    public function endsAt(): CarbonInterface
    {
        return $this->starts_at->copy()->addMinutes($this->duration_minutes);
    }

    public function state(?CarbonInterface $now = null): string
    {
        $now ??= now();
        if (!$this->published_at) {
            return 'draft';
        }
        if ($this->is_warmup) {
            return 'ended'; // a warm-up is always open for practice, never ranked
        }
        if ($now->lt($this->starts_at)) {
            return 'upcoming';
        }

        return $now->lt($this->endsAt()) ? 'live' : 'ended';
    }

    public function isLive(): bool
    {
        return $this->state() === 'live';
    }

    public function hasEnded(): bool
    {
        return $this->state() === 'ended';
    }

    /** Problems are visible once the round starts (to admins always). */
    public function problemsVisible(): bool
    {
        return in_array($this->state(), ['live', 'ended'], true);
    }

    public function localStart(): CarbonInterface
    {
        return $this->starts_at->copy()->timezone(self::TIMEZONE);
    }

    /** "3 hours", "90 minutes", "2 h 30 min". */
    public function durationLabel(): string
    {
        $h = intdiv((int) $this->duration_minutes, 60);
        $m = (int) $this->duration_minutes % 60;
        if ($h === 0) {
            return "{$m} minutes";
        }

        return $m === 0 ? $h . ' ' . ($h === 1 ? 'hour' : 'hours') : "{$h} h {$m} min";
    }

    public function stateLabel(): string
    {
        if ($this->is_warmup) {
            return $this->published_at ? 'Warm-up · always open' : 'Draft (warm-up)';
        }

        return ['draft' => 'Draft', 'upcoming' => 'Upcoming', 'live' => 'Live now', 'ended' => 'Finished'][$this->state()];
    }
}
