<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestPayment extends Model
{
    protected $table = 'readiness_test_payments';

    protected $fillable = ['programme_id','member_id','app_id','run_id','trip_ref','provider_ref','amount','fee','payer_phone','paid_on','refund_status','refund_ref','refunded_by','refunded_at','note'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'refunded_at' => 'datetime'];
    }

    public function member(): BelongsTo { return $this->belongsTo(Member::class, 'member_id'); }
    public function app(): BelongsTo { return $this->belongsTo(TestApp::class, 'app_id'); }
    public function refunder(): BelongsTo { return $this->belongsTo(User::class, 'refunded_by'); }
}
