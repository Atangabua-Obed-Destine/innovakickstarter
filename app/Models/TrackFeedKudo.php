<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrackFeedKudo extends Model
{
    protected $table = 'track_feed_kudos';

    protected $fillable = ['event_id', 'fellow_id'];

    public function fellow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fellow_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TrackFeedEvent::class, 'event_id');
    }
}
