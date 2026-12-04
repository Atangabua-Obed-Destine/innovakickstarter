<?php

namespace App\Models\Readiness;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Signoff extends Model
{
    protected $table = 'readiness_signoffs';

    protected $fillable = ['programme_id','party','user_id','signer_name','signer_title','organisation','statement','exceptions','snapshot','ip','signed_at'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'signed_at' => 'datetime'];
    }

    public const PARTIES = ['client' => 'Client', 'provider' => 'Provider (I-NNOVA)'];

    public function programme(): BelongsTo { return $this->belongsTo(Programme::class, 'programme_id'); }
}
