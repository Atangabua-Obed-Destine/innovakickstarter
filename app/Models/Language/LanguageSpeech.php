<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A spoken (or typed, when the microphone fails) workplace moment, rated on the communication standard. */
class LanguageSpeech extends Model
{
    protected $fillable = ['fellow_id', 'track_id', 'curriculum_activity_id', 'parent_id', 'chapter', 'moment_key', 'mode', 'transcript', 'duration_seconds', 'words', 'wpm', 'fillers', 'scores', 'overall', 'understanding', 'focus', 'feedback', 'terms_used', 'model'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'feedback' => 'array', 'terms_used' => 'array', 'overall' => 'float', 'duration_seconds' => 'float', 'chapter' => 'integer', 'understanding' => 'integer'];
    }

    /** The chapter's workplace moment (not a talk about one lesson). */
    public function scopeMoments(Builder $query): Builder
    {
        return $query->whereNull('curriculum_activity_id');
    }

    /** Talks about a lesson. */
    public function scopeTalks(Builder $query): Builder
    {
        return $query->whereNotNull('curriculum_activity_id');
    }
}
