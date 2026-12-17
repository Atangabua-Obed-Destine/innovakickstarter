<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FlashAnswer;
use App\Models\FlashCard;
use App\Models\Language\LanguageSpeech;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Services\Language\LessonTalkService;

/**
 * How well a fellow really knows a lesson, from three things they did: the quick
 * checks (know it), the talk with their team (say it) and the work they sent (do it).
 * Always the latest try, so a lesson can become strong again. It is for the fellow:
 * it never changes a grade.
 */
class UnderstandingService
{
    public const LABELS = ['strong' => 'You have got this', 'building' => 'Getting there', 'shaky' => 'Worth another look', 'new' => 'Not tested yet'];

    public function __construct(protected LessonTalkService $talks) {}

    /** @return array{level: string, label: string, parts: array<int, array>, next: ?array{text: string, href: string}} */
    public function forLesson(User $fellow, TrackCurriculumActivity $activity, ?FellowCurriculumProgress $progress): array
    {
        $cards = FlashCard::where('curriculum_activity_id', $activity->id)->where('is_active', true)->pluck('id');
        $latest = FlashAnswer::where('fellow_id', $fellow->id)->whereIn('card_id', $cards)->orderBy('id')->get(['card_id', 'correct'])->keyBy('card_id');
        $say = $this->talks->available($activity) ? (int) LanguageSpeech::talks()->where('fellow_id', $fellow->id)->where('curriculum_activity_id', $activity->id)->latest('id')->value('understanding') : null;

        return $this->read($cards->count(), $latest->count(), $latest->where('correct', true)->count(), $say, $progress?->status);
    }

    /**
     * Lessons of a track with something to say about them: strong (they explained it well) or shaky.
     *
     * @return array<string, string> activity id => 'strong' | 'shaky'
     */
    public function marks(User $fellow, Track $track): array
    {
        $cards = FlashCard::where('track_id', $track->id)->whereNotNull('curriculum_activity_id')->where('is_active', true)->pluck('curriculum_activity_id', 'id');
        $answers = FlashAnswer::where('fellow_id', $fellow->id)->whereIn('card_id', FlashCard::where('track_id', $track->id)->whereNotNull('curriculum_activity_id')->select('id'))->orderBy('id')->get(['card_id', 'correct'])->keyBy('card_id')
            ->groupBy(fn ($a) => $cards[$a->card_id] ?? '');
        $say = LanguageSpeech::talks()->where('fellow_id', $fellow->id)->where('track_id', $track->id)->orderBy('id')->pluck('understanding', 'curriculum_activity_id');
        $status = FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereIn('curriculum_activity_id', $answers->keys()->merge($say->keys())->filter()->unique())->get(['curriculum_activity_id', 'status'])->keyBy('curriculum_activity_id');
        $total = $cards->countBy();

        return $answers->keys()->merge($say->keys())->filter()->unique()->mapWithKeys(function ($id) use ($answers, $say, $status, $total) {
            $mine = $answers[$id] ?? collect();

            return [$id => $this->read((int) ($total[$id] ?? 0), $mine->count(), $mine->where('correct', true)->count(), (int) ($say[$id] ?? 0), $status->get($id)?->status)['level']];
        })->filter(fn ($level) => in_array($level, ['strong', 'shaky'], true))->all();
    }

    /** @param int|null $say 1-5 from the latest talk, 0 when not talked yet, null when this lesson has no talk */
    protected function read(int $checks, int $answered, int $right, ?int $say, ?CurriculumStatus $status): array
    {
        $sent = in_array($status, [CurriculumStatus::SUBMITTED, CurriculumStatus::PEER_REVIEW, CurriculumStatus::UNDER_REVIEW], true);
        $approved = $status === CurriculumStatus::COMPLETED;
        $back = $status === CurriculumStatus::REJECTED;
        $missed = $answered - $right;
        // "Weak" needs enough evidence: at least two answers, and half of them wrong.
        $checksWeak = $answered >= 2 && $missed * 2 >= $answered;
        $checksGood = !$checks || ($answered === $checks && $right * 5 >= $checks * 4);

        $level = match (true) {
            $checksWeak || ($say && $say < LessonTalkService::UNDERSTOOD) || $back => 'shaky',
            $checksGood && ($approved || $sent) && ($say === null ? $approved : $say >= LessonTalkService::UNDERSTOOD) => 'strong',
            $checksGood && $say !== null && $say >= 4 => 'strong',
            $answered || $say || $sent || $approved => 'building',
            default => 'new',
        };
        $parts = array_values(array_filter([
            $checks ? ['key' => 'know', 'label' => 'Know it', 'text' => $answered ? "{$right} of {$checks} quick checks right" : "{$checks} quick " . ($checks === 1 ? 'check' : 'checks') . ' waiting', 'state' => $checksWeak ? 'low' : ($checksGood ? 'ok' : ($answered ? 'half' : 'none'))] : null,
            $say !== null ? ['key' => 'say', 'label' => 'Say it', 'text' => $say ? self::understood($say) : 'Not explained out loud yet', 'state' => !$say ? 'none' : ($say >= LessonTalkService::UNDERSTOOD ? 'ok' : 'low')] : null,
            ['key' => 'do', 'label' => 'Do it', 'text' => $approved ? 'Your work is approved' : ($sent ? 'Your work is with the reviewers' : ($back ? 'Sent back with advice' : 'Not sent yet')), 'state' => $approved ? 'ok' : ($back ? 'low' : ($sent ? 'half' : 'none'))],
        ]));
        $next = match (true) {
            $missed > 0 => ['text' => 'Look again at the quick ' . ($missed === 1 ? 'check' : 'checks') . ' you missed. They come back in your daily review.', 'href' => '#steps'],
            $say && $say < LessonTalkService::UNDERSTOOD => ['text' => 'Read what was still unclear in your talk, then explain it once more.', 'href' => '#talk'],
            $checks > $answered => ['text' => 'Answer the quick ' . ($checks - $answered === 1 ? 'check' : 'checks') . ' inside the steps.', 'href' => '#steps'],
            $back => ['text' => 'Read the reviewer\'s advice, improve your work and send it again.', 'href' => '#status'],
            $say === 0 => ['text' => 'Explain it out loud once. That is how you find out what you really know.', 'href' => '#talk'],
            default => null,
        };

        return ['level' => $level, 'label' => self::LABELS[$level], 'parts' => $parts, 'next' => $next];
    }

    public static function understood(int $score): string
    {
        return [1 => 'The idea is not there yet', 2 => 'An important part is missing', 3 => 'Right idea, still thin', 4 => 'Right and clear', 5 => 'Right, clear and in your own words'][$score] ?? '';
    }
}
