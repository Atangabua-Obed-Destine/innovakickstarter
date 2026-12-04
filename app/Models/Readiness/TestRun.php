<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestRun extends Model
{
    protected $table = 'readiness_test_runs';

    protected $fillable = ['task_id','member_id','result','device','network','note','answers','evidence_path','report_id','ran_on'];

    protected function casts(): array
    {
        return ['ran_on' => 'date', 'answers' => 'array'];
    }

    public const RESULTS = ['pass' => 'Worked', 'fail' => 'Did not work', 'blocked' => 'Could not try', 'done' => 'Survey sent'];
    public const NETWORKS = ['wifi' => 'Wi-Fi', '4g' => '4G', '3g' => '3G', 'weak' => 'Weak / unstable'];

    public function task(): BelongsTo { return $this->belongsTo(TestTask::class, 'task_id'); }
    public function member(): BelongsTo { return $this->belongsTo(Member::class, 'member_id'); }
    public function report(): BelongsTo { return $this->belongsTo(Report::class, 'report_id'); }
}
