<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChecklistItem extends Model
{
    protected $table = 'readiness_checklist_items';

    protected $fillable = ['role_id','module_id','key','title','description','requires_evidence','is_gate','sort','is_active'];

    protected function casts(): array
    {
        return ['requires_evidence' => 'boolean', 'is_gate' => 'boolean', 'is_active' => 'boolean'];
    }

    public function role(): BelongsTo { return $this->belongsTo(Role::class, 'role_id'); }
    public function module(): BelongsTo { return $this->belongsTo(Module::class, 'module_id'); }
}
