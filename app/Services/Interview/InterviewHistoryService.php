<?php

namespace App\Services\Interview;

use App\Enums\CurriculumStatus;
use App\Enums\InterviewStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\InterviewSession;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use Illuminate\Support\Collection;

/** What a fellow's own interviews show over time: how the scores move, which part is weakest, and what comes next. */
class InterviewHistoryService
{
    /**
     * The scored interviews, oldest first, for the small chart.
     *
     * @param Collection<int, InterviewSession> $sessions
     * @return array<int, array{score: int, pass: int, passed: bool, practice: bool, title: string, date: string, url: string}>
     */
    public function trend(Collection $sessions, int $limit = 10): array
    {
        return $sessions->filter(fn ($s) => $s->status === InterviewStatus::COMPLETED && $s->score !== null)->sortBy(fn ($s) => $s->completed_at ?? $s->created_at)->take(-$limit)
            ->map(function ($s) {
                $pass = (int) ($s->scorecard['pass_mark'] ?? $s->context['pass_mark'] ?? 70);

                return ['score' => (int) round((float) $s->score), 'pass' => $pass, 'passed' => (float) $s->score >= $pass, 'practice' => (bool) $s->is_practice, 'warm_up' => $s->isWarmUp(),
                    'title' => (string) ($s->title ?? 'Mock interview'), 'date' => ($s->completed_at ?? $s->created_at)->format('j M'), 'url' => route('interviews.show', $s)];
            })->values()->all();
    }

    /**
     * The parts of the scorecard over the last interviews, the weakest first. Needs two parts to compare.
     *
     * @param Collection<int, InterviewSession> $sessions
     * @return array<int, array{label: string, score: int, says: ?string}>
     */
    public function parts(Collection $sessions, int $last = 4): array
    {
        $cards = $sessions->filter(fn ($s) => $s->status === InterviewStatus::COMPLETED && $s->score !== null && !empty($s->scorecard['dimensions']))
            ->sortByDesc(fn ($s) => $s->completed_at ?? $s->created_at)->take($last);
        $parts = $cards->flatMap(fn ($s) => (array) $s->scorecard['dimensions'])->filter(fn ($d) => is_array($d) && isset($d['score'], $d['key']))->groupBy('key')
            ->map(fn ($all) => ['label' => (string) ($all->first()['label'] ?? $all->first()['key']), 'score' => (int) round($all->avg('score')), 'says' => $all->first()['level_text'] ?? null])
            ->sortBy('score')->values();

        return $parts->count() > 1 ? $parts->all() : [];
    }

    /** The number of the chapter on this fellow's own road. */
    protected function number(User $fellow, TrackMilestone $chapter): int
    {
        $paths = app(\App\Services\PathwayService::class);

        return $paths->chapterNumber($chapter, null, $chapter->track ? $paths->major($fellow, $chapter->track) : null);
    }

    /** The mock interview that ends the chapter the fellow is in. @return array{activity: TrackCurriculumActivity, warm_up: bool, chapter: int, state: string}|null state: done | sent | open | later */
    public function chapter(User $fellow, ?TrackMilestone $chapter): ?array
    {
        $a = $chapter ? TrackCurriculumActivity::where('milestone_id', $chapter->id)->where('is_active', true)->where('type', 'mock_interview')->orderBy('sequence_order')->first() : null;
        if (!$a) {
            return null;
        }
        $status = FellowCurriculumProgress::where('fellow_id', $fellow->id)->where('curriculum_activity_id', $a->id)->first()?->status;

        return ['activity' => $a, 'warm_up' => !empty($a->interview_config['warm_up']), 'chapter' => $this->number($fellow, $chapter), 'state' => match (true) {
            $status === CurriculumStatus::COMPLETED => 'done',
            in_array($status, [CurriculumStatus::SUBMITTED, CurriculumStatus::PEER_REVIEW, CurriculumStatus::UNDER_REVIEW], true) => 'sent',
            $status && $status !== CurriculumStatus::LOCKED => 'open',
            default => 'later',
        }];
    }
}
