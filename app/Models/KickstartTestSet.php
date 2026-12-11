<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Small: verdict at once; a wrong or expired try costs a 4-minute penalty if the set is solved later, and the fellow may try again with a new input.
 * Large: unlocked by solving the small set; one input, re-uploads allowed until its timer ends; the verdict is shown when the round ends.
 */
class KickstartTestSet extends Model
{
    use HasUuids;

    public const WRONG_PENALTY_SECONDS = 240;

    protected $fillable = ['problem_id', 'kind', 'points', 'minutes', 'tolerance'];

    protected function casts(): array
    {
        return ['points' => 'integer', 'minutes' => 'integer', 'tolerance' => 'float'];
    }

    public function problem(): BelongsTo
    {
        return $this->belongsTo(KickstartProblem::class, 'problem_id');
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(KickstartInput::class, 'test_set_id');
    }

    public function isLarge(): bool
    {
        return $this->kind === 'large';
    }

    public function label(): string
    {
        return $this->isLarge() ? 'Large' : 'Small';
    }
}
