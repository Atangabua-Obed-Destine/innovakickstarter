<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A pop-up message from the team. Each recipient sees it in a window on their next
 * page and must press "I've read this"; the team sees who has and hasn't read it.
 */
class Announcement extends Model
{
    public const KIND_MESSAGE = 'message';
    public const KIND_WARNING = 'warning';
    public const KIND_SANCTION = 'sanction';

    protected $fillable = ['sender_id', 'kind', 'audience', 'audience_id', 'audience_label', 'title', 'body', 'action_url', 'action_label', 'recipients_count'];

    /** Where the reader is signed in (config/portals.php), also for links from before each side had its own address. */
    public function getActionUrlAttribute(?string $value): ?string
    {
        return \App\Support\Portals::forReader($value);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(AnnouncementRecipient::class);
    }
}
