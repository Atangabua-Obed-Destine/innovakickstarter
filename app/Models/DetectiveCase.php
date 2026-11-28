<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A weekly Data Detective case. The answer key and solution are never serialised. */
class DetectiveCase extends Model
{
    use HasUuids;

    /** workspace: {"dataset"?: "<public data/<name>/>", "scenario"?: "<public labs/<name>.json>"} for cases on lab logs (Incident Detective). */
    protected $fillable = ['track_id', 'slug', 'title', 'difficulty', 'xp', 'story', 'data_note', 'workspace', 'hints', 'questions', 'answer_key', 'solution', 'sort', 'is_active'];

    protected $hidden = ['answer_key', 'solution'];

    protected function casts(): array
    {
        return ['hints' => 'array', 'questions' => 'array', 'answer_key' => 'array', 'workspace' => 'array', 'is_active' => 'boolean', 'difficulty' => 'integer', 'xp' => 'integer'];
    }

    /** Salt for a text question's answer hash (see LabAnswer). */
    public function answerSalt(string $key): string
    {
        return 'detective:' . $this->slug . ':' . $key;
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }
}
