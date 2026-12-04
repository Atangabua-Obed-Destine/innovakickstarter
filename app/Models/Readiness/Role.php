<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $table = 'readiness_roles';

    protected $fillable = ['programme_id','key','name','description','sort','is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function programme(): BelongsTo { return $this->belongsTo(Programme::class, 'programme_id'); }
    public function modules(): HasMany { return $this->hasMany(Module::class, 'role_id')->where('is_active', true)->orderBy('sort'); }
    public function checklist(): HasMany { return $this->hasMany(ChecklistItem::class, 'role_id')->where('is_active', true)->orderBy('sort'); }
    public function members(): HasMany { return $this->hasMany(Member::class, 'role_id'); }
}
