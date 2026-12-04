<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestApp extends Model
{
    protected $table = 'readiness_test_apps';

    protected $fillable = ['programme_id','key','name','package','is_play','play_test_url','required_testers','required_days','started_on','sort'];

    protected function casts(): array
    {
        return ['started_on' => 'date', 'is_play' => 'boolean'];
    }

    public function programme(): BelongsTo { return $this->belongsTo(Programme::class, 'programme_id'); }
    public function tasks(): HasMany { return $this->hasMany(TestTask::class, 'app_id')->where('is_active', true)->orderBy('day')->orderBy('id'); }
    public function testers(): HasMany { return $this->hasMany(AppTester::class, 'app_id'); }
}
