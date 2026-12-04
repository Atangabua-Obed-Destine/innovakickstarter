<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppTester extends Model
{
    protected $table = 'readiness_app_testers';

    protected $fillable = ['app_id','member_id','opted_in_on','confirmed_at','left_on'];

    protected function casts(): array
    {
        return ['opted_in_on' => 'date', 'confirmed_at' => 'datetime', 'left_on' => 'date'];
    }

    public function app(): BelongsTo { return $this->belongsTo(TestApp::class, 'app_id'); }
    public function member(): BelongsTo { return $this->belongsTo(Member::class, 'member_id'); }

    /** Days opted in without a break (counting today), 0 if not opted in or left. */
    public function daysIn(): int
    {
        if (!$this->opted_in_on || $this->left_on) { return 0; }
        return (int) $this->opted_in_on->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1;
    }

    /** Which day of the test plan the tester is on (1-based). */
    public function day(): int { return max(1, $this->daysIn()); }
}
