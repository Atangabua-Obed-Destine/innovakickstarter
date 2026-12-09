<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's copy of a pop-up message: when they first saw it and when they pressed "I've read this". */
class AnnouncementRecipient extends Model
{
    protected $fillable = ['announcement_id', 'user_id', 'seen_at', 'acknowledged_at'];

    protected function casts(): array
    {
        return ['seen_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
