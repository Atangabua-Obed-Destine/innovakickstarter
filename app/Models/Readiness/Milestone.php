<?php

namespace App\Models\Readiness;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Milestone extends Model
{
    protected $table = 'readiness_milestones';

    protected $fillable = ['programme_id', 'key', 'title', 'description', 'due_on', 'status', 'done_on', 'note', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_on' => 'date', 'is_active' => 'boolean'];
    }

    public const STATUSES = ['planned' => 'Planned', 'in_progress' => 'In progress', 'done' => 'Done', 'at_risk' => 'At risk'];

    public function programme(): BelongsTo { return $this->belongsTo(Programme::class, 'programme_id'); }

    public function isLate(): bool { return $this->status !== 'done' && $this->due_on && $this->due_on->lt(now()->startOfDay()); }
}
