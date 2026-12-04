<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModuleProgress extends Model
{
    protected $table = 'readiness_module_progress';

    protected $fillable = ['member_id','module_id','read_at','attempts','last_score','best_score','last_answers','passed_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'passed_at' => 'datetime', 'last_answers' => 'array'];
    }

    public function member(): BelongsTo { return $this->belongsTo(Member::class, 'member_id'); }
    public function module(): BelongsTo { return $this->belongsTo(Module::class, 'module_id'); }
}
