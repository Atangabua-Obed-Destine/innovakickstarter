<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    protected $table = 'readiness_members';

    /** The yes/no flags a member can have (the admin form and the bulk add use these). */
    public const FLAGS = ['is_tester', 'is_trainer', 'is_signatory', 'is_finance', 'is_stakeholder'];

    protected $fillable = ['programme_id','user_id','role_id','organisation','is_trainer','is_tester','is_signatory','is_finance','is_stakeholder','play_email','status'];

    protected function casts(): array
    {
        return ['is_trainer' => 'boolean', 'is_tester' => 'boolean', 'is_signatory' => 'boolean', 'is_finance' => 'boolean', 'is_stakeholder' => 'boolean'];
    }

    public function programme(): BelongsTo { return $this->belongsTo(Programme::class, 'programme_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
    public function role(): BelongsTo { return $this->belongsTo(Role::class, 'role_id'); }
    public function progress(): HasMany { return $this->hasMany(ModuleProgress::class, 'member_id'); }
    public function checks(): HasMany { return $this->hasMany(Check::class, 'member_id'); }
    public function testerships(): HasMany { return $this->hasMany(AppTester::class, 'member_id'); }
    public function runs(): HasMany { return $this->hasMany(TestRun::class, 'member_id'); }

    /** Trainers confirm checklist items; admins always can. */
    public function canConfirm(): bool { return $this->is_trainer; }
}
