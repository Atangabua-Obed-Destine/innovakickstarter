<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportUpdate extends Model
{
    protected $table = 'readiness_report_updates';

    protected $fillable = ['report_id','user_id','from_status','to_status','body'];

    protected function casts(): array
    {
        return [];
    }

    public function report(): BelongsTo { return $this->belongsTo(Report::class, 'report_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
