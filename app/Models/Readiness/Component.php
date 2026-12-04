<?php

namespace App\Models\Readiness;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Component extends Model
{
    protected $table = 'readiness_components';

    protected $fillable = ['programme_id', 'key', 'name', 'kind', 'layer', 'description', 'users', 'connects_to', 'test_app_key', 'status', 'status_note', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['connects_to' => 'array', 'is_active' => 'boolean'];
    }

    public const KINDS = ['app' => 'Mobile app', 'portal' => 'Web portal', 'service' => 'Service'];
    public const STATUSES = ['planned' => 'Planned', 'in_progress' => 'Being built', 'testing' => 'In testing', 'ready' => 'Ready', 'live' => 'Live'];

    public function programme(): BelongsTo { return $this->belongsTo(Programme::class, 'programme_id'); }
    public function reports(): HasMany { return $this->hasMany(Report::class, 'component_id'); }
}
