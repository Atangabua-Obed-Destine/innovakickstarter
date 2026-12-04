<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestTask extends Model
{
    protected $table = 'readiness_test_tasks';

    protected $fillable = ['app_id','key','day','title','steps','expected','kind','severity','involves_payment','is_active'];

    protected function casts(): array
    {
        return ['involves_payment' => 'boolean', 'is_active' => 'boolean'];
    }

    public function app(): BelongsTo { return $this->belongsTo(TestApp::class, 'app_id'); }
    public function runs(): HasMany { return $this->hasMany(TestRun::class, 'task_id'); }
}
