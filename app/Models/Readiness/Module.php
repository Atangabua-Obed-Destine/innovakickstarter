<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    protected $table = 'readiness_modules';

    protected $fillable = ['role_id','key','title','summary','body','video_url','minutes','pass_mark','sort','is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function role(): BelongsTo { return $this->belongsTo(Role::class, 'role_id'); }
    public function questions(): HasMany { return $this->hasMany(Question::class, 'module_id')->where('is_active', true)->orderBy('sort'); }
}
