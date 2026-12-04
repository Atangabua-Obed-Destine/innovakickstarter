<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    protected $table = 'readiness_questions';

    protected $fillable = ['module_id','key','question','options','answer_index','explanation','sort','is_active'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_active' => 'boolean'];
    }

    public function module(): BelongsTo { return $this->belongsTo(Module::class, 'module_id'); }
}
