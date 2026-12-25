<?php

namespace App\Models;

use App\Services\ProfileService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An achievement shown in a track's community feed. */
class TrackFeedEvent extends Model
{
    public const ICONS = [
        'chapter' => '🏁',
        'project' => '🛠️',
        'brand_post' => '📣',
        'presentation' => '🎤',
        'level_up' => '🚀',
        'practice_streak' => '🔥',
        'certificate' => '🎓',
        'detective' => '🕵️',
        'brief' => '💼',
        'orientation' => '🪪',
    ];

    protected $fillable = ['track_id', 'fellow_id', 'type', 'title', 'body', 'url', 'subject_key'];

    /** Where the reader is signed in (config/portals.php): a certificate is recorded while an admin approves the work. */
    public function getUrlAttribute(?string $value): ?string
    {
        return \App\Support\Portals::forReader($value);
    }

    public function fellow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fellow_id');
    }

    public function kudos(): HasMany
    {
        return $this->hasMany(TrackFeedKudo::class, 'event_id');
    }

    public function icon(): string
    {
        return self::ICONS[$this->type] ?? '⭐';
    }

    /**
     * The sentence in two parts, without the name in front: what the person did, and with what.
     *
     * @return array{did: string, what: string}
     */
    public function said(): array
    {
        $rest = preg_replace('/^\S+(?:\s+\S\.)?\s+(?=(?:completed|presented|published|finished|earned|reached|solved|cracked|unlocked|is|was|won)\b)/u', '', $this->title);
        if ($rest === $this->title) {
            return ['did' => '', 'what' => $this->title];
        }
        $rest = trim(preg_replace('/\p{Extended_Pictographic}\x{FE0F}?/u', '', $rest));
        if (preg_match('/^(published a Brand post|cracked this week\'s case|won|completed|presented|is now an?|reached an?|earned the|unlocked an?)\s*:?\s+(.+)$/us', $rest, $m)) {
            $did = match ($m[1]) {
                'published a Brand post' => 'wrote', "cracked this week's case" => 'solved the case', 'completed' => $this->type === 'project' ? 'built' : 'finished', default => $m[1],
            };

            return ['did' => $did,
                'what' => trim(ProfileService::plain($m[2]), ' "')];
        }

        return ['did' => '', 'what' => mb_strtoupper(mb_substr($rest, 0, 1)) . mb_substr($rest, 1)];
    }
}
