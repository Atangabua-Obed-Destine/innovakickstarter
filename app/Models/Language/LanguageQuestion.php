<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A key-word question (meaning, context, pick, confuse or polish) about one term of a track's glossary. */
class LanguageQuestion extends Model
{
    use HasUuids;

    public const TYPES = ['meaning', 'context', 'pick', 'confuse', 'polish'];

    protected $fillable = ['track_id', 'key', 'chapter', 'term_key', 'type', 'question', 'options', 'answer_index', 'explanation', 'is_active'];

    protected $hidden = ['answer_index', 'explanation'];

    protected function casts(): array
    {
        return ['options' => 'array', 'answer_index' => 'integer', 'chapter' => 'integer', 'is_active' => 'boolean'];
    }
}
