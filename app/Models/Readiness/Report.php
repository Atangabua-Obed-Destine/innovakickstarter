<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Report extends Model
{
    protected $table = 'readiness_reports';

    protected $fillable = ['programme_id','number','type','title','area','component_id','severity','priority','description','steps','expected','actual','app_version','device','network','trip_ref','provider_ref','occurred_at','impact','root_cause','actions_taken','prevention','evidence','status','reported_by','assigned_to','test_task_id','due_at','resolution','closed_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'due_at' => 'datetime', 'closed_at' => 'datetime', 'evidence' => 'array'];
    }

    public const TYPES = ['defect' => 'Defect', 'change' => 'Change request', 'incident' => 'Incident', 'feedback' => 'Feedback or question'];
    public const PREFIX = ['defect' => 'D', 'change' => 'CR', 'incident' => 'INC', 'feedback' => 'FB'];
    public const SEVERITIES = ['s1' => 'S1 Critical', 's2' => 'S2 Major', 's3' => 'S3 Minor', 's4' => 'S4 Cosmetic'];
    public const SEVERITY_HELP = [
        's1' => 'Money is wrong, a payment is lost, the app or a main service is down, or a safety feature fails. Fixed before anything else.',
        's2' => 'A main flow is broken (cannot book, cannot accept, cannot pay) and there is no workaround.',
        's3' => 'Broken, but there is a workaround.',
        's4' => 'Wording, layout or looks only.',
    ];
    public const NETWORKS = ['wifi' => 'Wi-Fi', '4g' => '4G', '3g' => '3G', 'weak' => 'Weak / unstable', 'none' => 'No network'];
    public const PRIORITIES = ['must' => 'Must have before launch', 'should' => 'Should have soon after launch', 'could' => 'Nice to have'];

    /** Status flow per type: status => label. */
    public const FLOW = [
        'defect' => ['open' => 'Open', 'in_progress' => 'Being fixed', 'ready_for_retest' => 'Ready for retest', 'closed' => 'Closed (retest passed)', 'rejected' => 'Not a defect', 'accepted' => 'Accepted with workaround'],
        'change' => ['open' => 'Submitted', 'approved' => 'Approved', 'in_progress' => 'Being built', 'ready_for_retest' => 'Ready to check', 'closed' => 'Done', 'rejected' => 'Declined', 'deferred' => 'After launch'],
        'incident' => ['open' => 'Open', 'in_progress' => 'Being handled', 'resolved' => 'Resolved (report pending)', 'closed' => 'Closed (report delivered)'],
        'feedback' => ['open' => 'Received', 'answered' => 'Answered', 'closed' => 'Closed'],
    ];
    public const DONE = ['closed', 'rejected', 'accepted', 'deferred', 'answered'];

    public function programme(): BelongsTo { return $this->belongsTo(Programme::class, 'programme_id'); }
    public function reporter(): BelongsTo { return $this->belongsTo(User::class, 'reported_by'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function task(): BelongsTo { return $this->belongsTo(TestTask::class, 'test_task_id'); }
    public function component(): BelongsTo { return $this->belongsTo(Component::class, 'component_id'); }
    public function updates(): HasMany { return $this->hasMany(ReportUpdate::class, 'report_id')->orderBy('id'); }

    public function code(): string { return (self::PREFIX[$this->type] ?? 'R') . '-' . str_pad((string) $this->number, 3, '0', STR_PAD_LEFT); }
    public function statusLabel(): string { return self::FLOW[$this->type][$this->status] ?? ucfirst(str_replace('_', ' ', $this->status)); }
    public function isOpen(): bool { return !in_array($this->status, self::DONE, true); }
    public function isOverdue(): bool { return $this->isOpen() && $this->due_at && $this->due_at->isPast(); }
}
