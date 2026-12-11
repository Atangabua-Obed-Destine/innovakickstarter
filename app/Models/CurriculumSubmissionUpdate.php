<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A new version of approved work, waiting for (or after) review. Has the same evidence
 * accessors as FellowCurriculumProgress, so the same "submission" partial shows both.
 */
class CurriculumSubmissionUpdate extends Model
{
    use HasUuids;

    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';

    protected $fillable = ['progress_id', 'fellow_id', 'evidence', 'submission_notes', 'status', 'submitted_at', 'reviewer_id', 'review_notes', 'reviewed_at',
        'rubric_scores', 'score_awarded', 'points_awarded', 'previous_evidence', 'previous_notes', 'previous_score', 'previous_points', 'previous_review_notes'];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'previous_evidence' => 'array',
            'rubric_scores' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'score_awarded' => 'integer',
            'points_awarded' => 'integer',
            'previous_score' => 'integer',
            'previous_points' => 'integer',
        ];
    }

    public function progress(): BelongsTo
    {
        return $this->belongsTo(FellowCurriculumProgress::class, 'progress_id');
    }

    public function fellow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fellow_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    // Same evidence accessors as FellowCurriculumProgress.
    public function getEvidenceUrlAttribute()
    {
        return $this->evidence['evidence_url'] ?? null;
    }

    public function getEvidenceTextAttribute()
    {
        return $this->evidence['evidence_text'] ?? null;
    }

    public function getEvidenceFilesAttribute()
    {
        return $this->evidence['evidence_files'] ?? [];
    }

    public function getReflectionAttribute()
    {
        return $this->submission_notes;
    }

    public function getAiAssistanceAttribute(): ?array
    {
        return $this->evidence['ai_assistance'] ?? null;
    }

    public function getShowTellVideoAttribute(): ?array
    {
        $v = $this->evidence['video'] ?? null;
        if (!is_array($v) || !preg_match('/^[A-Za-z0-9_-]{11}$/', (string) ($v['id'] ?? ''))) {
            return null;
        }

        return $v + [
            'watch' => "https://www.youtube.com/watch?v={$v['id']}",
            'embed' => "https://www.youtube-nocookie.com/embed/{$v['id']}?rel=0",
            'thumb' => "https://i.ytimg.com/vi/{$v['id']}/hqdefault.jpg",
        ];
    }
}
