<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KickstartProblem extends Model
{
    use HasUuids;

    protected $fillable = ['round_id', 'letter', 'title', 'statement', 'sample_input', 'sample_output', 'input_extension', 'analysis', 'solution', 'solution_file', 'sort'];

    protected $hidden = ['analysis', 'solution'];

    public function round(): BelongsTo
    {
        return $this->belongsTo(KickstartRound::class, 'round_id');
    }

    public function testSets(): HasMany
    {
        return $this->hasMany(KickstartTestSet::class, 'problem_id')->orderByRaw("case when kind = 'small' then 0 else 1 end");
    }

    /** Language of the reference solution, for the code block (py, js, php, sql…). */
    public function solutionLanguage(): string
    {
        return strtolower(pathinfo((string) $this->solution_file, PATHINFO_EXTENSION)) ?: 'text';
    }

    /** How to run the reference solution on an input. */
    public function solutionCommand(): ?string
    {
        if (!$this->solution_file) {
            return null;
        }
        $in = 'input.' . $this->input_extension;

        return match ($this->solutionLanguage()) {
            'js' => "node {$this->solution_file} {$in} > output.txt",
            'py' => "python {$this->solution_file} {$in} > output.txt",
            'php' => "php {$this->solution_file} {$in} > output.txt",
            default => null,
        };
    }

    public function points(): int
    {
        return (int) $this->testSets->sum('points');
    }
}
