<?php

namespace App\Services;

use App\Enums\CurriculumStatus as S;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Services\Language\LanguageService;
use App\Support\LessonAnswers;
use App\Support\LessonShape;
use App\Support\LessonSteps;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The fellow's desk for one lesson: where they are on its way, what is still open before they send it,
 * how it is marked (and where this fellow usually loses points), who else is on it, and what comes after.
 *
 * It adds up what other services know. It decides nothing: whether work can be sent is still up to
 * CurriculumService and LanguageService.
 */
class LessonDeskService
{
    /** state => [label, class, icon] of the coloured label beside the title */
    public const STATES = [
        'locked' => ['Opens later', 's-lock', 'lock'], 'open' => ['Open', 's-open', 'circle'], 'going' => ['In progress', 's-go', 'pencil'], 'late' => ['Past its date', 's-back', 'clock'],
        'waiting' => ['In review', 's-wait', 'eye'], 'back' => ['Came back with advice', 's-back', 'back'], 'done' => ['Approved', 's-done', 'check'],
    ];

    public function __construct(protected CurriculumPageService $page, protected CoachService $coach, protected LanguageService $language) {}

    /**
     * @param array $with what the page already knows: understanding, canStart, isInterview
     * @return array{state: string, label: string, class: string, icon: string, number: int, of: int, chapter: string, way: array, place: ?array, checks: array, needed: int, gate: ?array, marking: array, mates: array, review: ?string, next: ?array}
     */
    public function forLesson(User $fellow, TrackCurriculumActivity $a, ?FellowCurriculumProgress $p, array $with = []): array
    {
        $p?->setRelation('curriculumActivity', $a);
        $state = self::state($p, (bool) ($with['canStart'] ?? false));
        $working = in_array($state, ['going', 'late', 'back'], true);
        $gate = $p && $working ? $this->language->gate($fellow, $a) : null;
        $place = $p && $working ? CoachService::place($p) : null;
        $checks = $working && !$a->requiresInterviewSession() ? $this->checks($a, $p, $gate, $place, $with['understanding'] ?? null) : [];
        $in = TrackCurriculumActivity::where('milestone_id', $a->milestone_id)->where('is_active', true)->orderBy('sequence_order')->pluck('id');

        return [
            'state' => $state, 'label' => self::STATES[$state][0], 'class' => self::STATES[$state][1], 'icon' => self::STATES[$state][2],
            'number' => (int) $in->search($a->id) + 1, 'of' => $in->count(),
            'chapter' => preg_replace('/^Chapter\s+\d+\s*[:·.-]\s*/i', '', (string) ($a->milestone?->story['chapter'] ?? $a->milestone?->title)),
            'way' => LessonShape::way($a, $p), 'place' => $place, 'gate' => $gate,
            'checks' => $checks, 'needed' => count(array_filter($checks, fn ($c) => $c['must'] && !$c['done'])),
            'marking' => $this->marking($fellow, $a, $p, $state), 'mates' => $this->mates($fellow, $a),
            'review' => in_array($state, ['waiting'], true) ? $this->coach->reviewTime() : null,
            'next' => in_array($state, ['waiting', 'done'], true) ? $this->next($fellow, $a) : null,
        ];
    }

    public static function state(?FellowCurriculumProgress $p, bool $canStart): string
    {
        return match ($p?->status) {
            S::COMPLETED => 'done', S::REJECTED => 'back', S::OVERDUE => 'late', S::IN_PROGRESS => 'going',
            S::SUBMITTED, S::PEER_REVIEW, S::UNDER_REVIEW => 'waiting',
            default => $canStart ? 'open' : 'locked',
        };
    }

    /**
     * What is open before the work is sent, like the checks under a pull request. "must" is a real rule
     * (the portal refuses without it); everything else is advice.
     *
     * @return array<int, array{key: string, title: string, note: string, done: bool, must: bool, to: ?string, keys: string[], asks: int}>
     */
    protected function checks(TrackCurriculumActivity $a, FellowCurriculumProgress $p, ?array $gate, ?array $place, ?array $understanding): array
    {
        $ticked = array_flip((array) $p->checked_steps);
        $sections = collect(LessonSteps::parse($a->instructions) ?? []);
        $parts = LessonShape::parts($a);
        $list = [];
        $add = function (string $key, string $title, string $note, bool $done, ?string $to = null, bool $must = false, array $keys = [], int $asks = 0) use (&$list) {
            $list[] = compact('key', 'title', 'note', 'done', 'must', 'to', 'keys', 'asks');
        };
        $open = fn (array $keys) => count(array_filter($keys, fn ($k) => !isset($ticked[$k])));

        $steps = array_values(array_diff($sections->where('kind', 'steps')->flatMap(fn ($s) => array_column($s['items'], 'key'))->all(), $parts['clean']));
        if ($steps) {
            $add('steps', 'All steps done', LessonAnswers::asks($a) ? 'A question ticks itself when you answer it.' : 'You tick them as you work.', $open($steps) === 0, $place && $place['key'] ? '#step-' . $place['key'] : '#steps', false, $steps);
        }
        $asks = (array) ($a->lab_checks['checks'] ?? []);
        if ($asks) {
            $found = collect((array) ($p->evidence['lab']['checks'] ?? []))->where('found', true)->count();
            $add('answers', 'Lab answers found', $a->lab_required ? 'All of them are needed before you can send.' : 'They show your reviewer what you found.', $found >= count($asks), '#lab-questions', (bool) $a->lab_required, [], count($asks));
        }
        $self = $sections->where('kind', 'checklist')->flatMap(fn ($s) => array_column($s['items'], 'key'))->all();
        if ($self) {
            $first = collect($self)->first(fn ($k) => !isset($ticked[$k])) ?? $self[0];
            $add('self', 'You checked it yourself', 'Your reviewer looks at the same points.', $open($self) === 0, '#step-' . str_replace(':', '-', $first), false, $self);
        }
        if ($parts['clean']) {
            $add('clean', 'Nothing left running', LessonShape::onAws($a) ? 'A forgotten server in your own AWS account can cost you money.' : 'Close what you started for this lesson.', $open($parts['clean']) === 0, '#step-' . str_replace(':', '-', $parts['clean'][0]), false, $parts['clean']);
        }
        if ($gate && $gate['has_check']) {
            $add('words', 'Key-word check passed', $gate['check_passed'] ? "{$gate['best_percent']}% right." : 'Ten questions on the words of this chapter.' . ($gate['best_percent'] !== null ? " Best so far: {$gate['best_percent']}%." : ''), $gate['check_passed'], route('language.check', $gate['chapter']), true);
        }
        if ($gate && $gate['moment']) {
            $add('moment', 'Spoken moment recorded', $gate['spoken'] ? 'You can speak it again at any time.' : "\"{$gate['moment']['title']}\". One to two minutes, any rating counts.", $gate['spoken'], route('language.moment', $gate['chapter']), true);
        }
        $say = collect($understanding['parts'] ?? [])->firstWhere('key', 'say');
        if ($say) {
            $add('talk', 'Explained out loud', $say['state'] === 'none' ? 'Two minutes with your team. It shows you what you really understood.' : $say['text'] . '.', $say['state'] === 'ok', '#talk');
        }

        return $list;
    }

    /**
     * How the work is marked, with this fellow's result when there is one, and the parts where they usually lose points.
     *
     * @return array<int, array{name: string, weight: int, says: ?string, score: ?int, weak: ?int}>
     */
    public function marking(User $fellow, TrackCurriculumActivity $a, ?FellowCurriculumProgress $p, string $state): array
    {
        $scores = in_array($state, ['done', 'back', 'late', 'going'], true) ? (array) $p?->rubric_scores : [];
        $habits = $state === 'done' ? collect() : $this->coach->habits($fellow, $a->track);

        return collect((array) $a->evaluation_rubric)->map(fn ($c, $i) => [
            'name' => trim((string) ($c['criterion'] ?? 'Your work')), 'weight' => (int) ($c['weight'] ?? 0), 'says' => $c['description'] ?? null,
            'score' => is_numeric($scores[$i] ?? null) ? (int) $scores[$i] : null, 'weak' => $habits->get(Str::lower(trim((string) ($c['criterion'] ?? '')))),
        ])->values()->all();
    }

    /** Classmates on this lesson now and those who finished it; only people who show their progress. */
    protected function mates(User $fellow, TrackCurriculumActivity $a): array
    {
        $rows = FellowCurriculumProgress::where('curriculum_activity_id', $a->id)->where('fellow_id', '!=', $fellow->id)
            ->whereIn('fellow_id', FellowTrack::where('track_id', $a->track_id)->select('fellow_id'))->whereHas('fellow', fn ($q) => $q->where('show_in_track_feed', true))
            ->whereIn('status', [S::IN_PROGRESS->value, S::REJECTED->value, S::COMPLETED->value])->with('fellow:id,name')->latest('updated_at')->get(['id', 'fellow_id', 'status', 'updated_at']);
        $person = fn (Collection $list) => $list->take(3)->map(fn ($p) => ['first' => explode(' ', trim($p->fellow->name))[0], 'initials' => mb_strtoupper(collect(preg_split('/\s+/', trim($p->fellow->name)))->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''))])->values()->all();
        // Somebody who stopped weeks ago is not "on it now".
        $now = $rows->filter(fn ($p) => $p->status !== S::COMPLETED && $p->updated_at?->gt(now()->subDays(21)));
        $done = $rows->where('status', S::COMPLETED);

        return ['now' => $person($now), 'now_count' => $now->count(), 'done' => $person($done), 'done_count' => $done->count()];
    }

    /** Where to go after this lesson: the one next thing on the fellow's road. */
    protected function next(User $fellow, TrackCurriculumActivity $a): ?array
    {
        $step = $this->page->stepFor($fellow, $a->track);
        if (empty($step['url']) || ($step['activity'] ?? null)?->id === $a->id) {
            return null;
        }
        $lesson = $step['activity'] ?? null;

        return ['title' => $step['title'], 'url' => $step['url'], 'kind' => $lesson ? LessonShape::kind($lesson) : ['kind' => 'path', 'icon' => 'route', 'name' => 'Your road'],
            'note' => $step['kind'] === 'fix' ? 'It came back with advice. Fix it first.' : ($lesson ? (!empty($step['note']) ? $step['note'] . ' ' : '') . 'You work ' . LessonShape::where($lesson) . '.' : (string) ($step['note'] ?? '')),
            'cta' => ['fix' => 'Read the advice', 'continue' => 'Continue', 'start' => 'Open it'][$step['kind']] ?? 'Open it'];
    }
}
