<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Programme extends Model
{
    protected $table = 'readiness_programmes';

    protected $fillable = ['slug','name','client_name','description','status','launch_target_on','settings','created_by'];

    protected function casts(): array
    {
        return ['launch_target_on' => 'date', 'settings' => 'array'];
    }

    public const STATUSES = ['draft' => 'Draft', 'active' => 'Active', 'signed_off' => 'Signed off', 'closed' => 'Closed'];

    public function roles(): HasMany { return $this->hasMany(Role::class, 'programme_id')->orderBy('sort'); }
    public function members(): HasMany { return $this->hasMany(Member::class, 'programme_id'); }
    public function apps(): HasMany { return $this->hasMany(TestApp::class, 'programme_id')->orderBy('sort'); }
    public function reports(): HasMany { return $this->hasMany(Report::class, 'programme_id'); }
    public function payments(): HasMany { return $this->hasMany(TestPayment::class, 'programme_id'); }
    public function signoffs(): HasMany { return $this->hasMany(Signoff::class, 'programme_id'); }
    public function components(): HasMany { return $this->hasMany(Component::class, 'programme_id')->where('is_active', true)->orderBy('sort'); }
    public function milestones(): HasMany { return $this->hasMany(Milestone::class, 'programme_id')->where('is_active', true)->orderBy('sort'); }

    /** A setting with its default (exit criteria, SLA days, report areas). */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, data_get(self::DEFAULTS, $key, $default));
    }

    public const DEFAULTS = [
        // Sign-off rules (agree them in writing with the client before testing starts).
        'exit' => ['max_open_s1' => 0, 'max_open_s2' => 0, 's3_need_workaround' => true, 'min_ready_percent' => 100, 'payments_settled' => true, 'must_changes_done' => true],
        // Working days to fix (defects) or to deliver the written incident report (incidents).
        'sla_days' => ['s1' => 1, 's2' => 3, 's3' => 10, 's4' => null, 'incident_report' => 5],
        // Test payment limits (FCFA).
        'payments' => ['min' => 100, 'max' => 500, 'max_per_tester' => 2000],
        // What a report can be about (apps and portals).
        'areas' => [],
    ];
}
