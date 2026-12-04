<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Check extends Model
{
    protected $table = 'readiness_checks';

    protected $fillable = ['member_id','item_id','status','note','evidence_path','submitted_at','reviewed_by','reviewed_at','review_note'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function member(): BelongsTo { return $this->belongsTo(Member::class, 'member_id'); }
    public function item(): BelongsTo { return $this->belongsTo(ChecklistItem::class, 'item_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
