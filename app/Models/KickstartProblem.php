<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KickstartProblem extends Model
{
    use HasUuids;

    protected $fillable = ['round_id', 'letter', 'title', 'statement', 'sample_input', 'sample_output', 'input_extension', 'analysis', 'sort'];

    protected $hidden = ['analysis'];

    public function round(): BelongsTo
    {
        return $this->belongsTo(KickstartRound::class, 'round_id');
    }

    public function testSets(): HasMany
    {
        return $this->hasMany(KickstartTestSet::class, 'problem_id')->orderByRaw("case when kind = 'small' then 0 else 1 end");
    }

    public function points(): int
    {
        return (int) $this->testSets->sum('points');
    }
}
