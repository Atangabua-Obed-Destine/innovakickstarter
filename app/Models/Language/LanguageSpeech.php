<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;

/** A spoken (or typed, when the microphone fails) workplace moment, rated on the communication standard. */
class LanguageSpeech extends Model
{
    protected $fillable = ['fellow_id', 'track_id', 'chapter', 'moment_key', 'mode', 'transcript', 'duration_seconds', 'words', 'wpm', 'fillers', 'scores', 'overall', 'feedback', 'terms_used', 'model'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'feedback' => 'array', 'terms_used' => 'array', 'overall' => 'float', 'duration_seconds' => 'float', 'chapter' => 'integer'];
    }
}
