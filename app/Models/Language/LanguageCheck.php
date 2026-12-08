<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;

/** A chapter key-word check: about 10 questions, passed at the track's pass mark. */
class LanguageCheck extends Model
{
    protected $fillable = ['fellow_id', 'track_id', 'chapter', 'question_ids', 'answers', 'score', 'total', 'passed', 'finished_at'];

    protected function casts(): array
    {
        return ['question_ids' => 'array', 'answers' => 'array', 'passed' => 'boolean', 'finished_at' => 'datetime', 'chapter' => 'integer', 'score' => 'integer', 'total' => 'integer'];
    }

    public function percent(): ?int
    {
        return $this->score === null || !$this->total ? null : (int) round(100 * $this->score / $this->total);
    }
}
