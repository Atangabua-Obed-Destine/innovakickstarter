<?php

namespace App\Services;

use App\Models\Track;
use App\Models\User;
use App\Support\LessonMarkdown;
use App\Support\LessonShape;
use App\Support\TrackExperience;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** The curriculum as a road: the chapters in the fellow's own order, and in each one its lessons with their state. */
class RoadService
{
    /** What a lesson's state is called in a list. */
    protected const SAYS = ['locked' => 'Opens later', 'open' => 'Open', 'going' => 'In progress', 'late' => 'Past its date', 'waiting' => 'In review', 'back' => 'Came back', 'done' => 'Approved'];

    /** Filters over the road => the states they show. */
    public const FILTERS = ['todo' => ['To do', ['open', 'going', 'late', 'back']], 'waiting' => ['In review', ['waiting']], 'done' => ['Approved', ['done']]];

    /**
     * @param array $dashboard from CurriculumService::getFellowCurriculumDashboard()
     * @param array $classmates from CurriculumPageService::classmates()
     * @param array<string, string> $marks from UnderstandingService::marks()
     * @param string|null $currentId the chapter the fellow works in: the one of the next step, else the first unfinished one
     * @return array{chapters: array, at: string, counts: array<string, int>, done: int, total: int, finished: bool, choosing: bool}
     */
    public function road(User $fellow, Track $track, array $dashboard, ?string $currentId, array $classmates, array $marks): array
    {
        $progress = collect($dashboard['progress'] ?? [])->keyBy('curriculum_activity_id');
        $info = $dashboard['pathwayInfo'] ?? null;
        $numbers = $info['chapter_numbers'] ?? [];
        $manager = TrackExperience::for($track)?->manager();
        $chapters = [];
        $counts = array_fill_keys(array_keys(self::FILTERS), 0);
        $last = 0;

        foreach (collect($dashboard['milestones'] ?? [])->values() as $i => $m) {
            $minor = ($m->pathway_role ?? null) === 'minor';
            $number = $minor ? null : ($numbers[$m->id] ?? $i + 1);
            // Until a pathway is chosen its chapters are not in the list: the gap in the numbers is shown as the choice it is.
            if ($info && !$info['major'] && $number && $number > $last + 1) {
                $size = $number - $last - 1;
                $chapters[] = ['id' => 'choose', 'choice' => true, 'number' => $size > 1 ? ($last + 1) . '-' . ($number - 1) : $last + 1, 'size' => $size, 'state' => $info['core_complete'] ? 'now' : 'later',
                    'title' => 'Your pathway: ' . $size . ' ' . Str::plural('chapter', $size) . ' you choose', 'lessons' => []];
            }
            $last = $number ?? $last;

            $lessons = collect($m->curriculumActivities ?? [])->sortBy('sequence_order')->values()
                ->map(fn ($a, $n) => $this->lesson($a, $n + 1, $progress->get($a->id), $marks[$a->id] ?? null, $classmates['activities'][$a->id] ?? null));
            foreach (self::FILTERS as $key => [, $states]) {
                $counts[$key] += $lessons->whereIn('state', $states)->count();
            }
            $must = $lessons->where('required', true);
            $done = $must->where('state', 'done')->count();
            $open = $m->isUnlockedFor($fellow) || $lessons->whereIn('state', ['going', 'late', 'back', 'waiting'])->isNotEmpty();
            $finished = $must->isNotEmpty() && $done === $must->count();
            $story = (array) $m->story;

            $chapters[] = [
                'id' => $m->id, 'choice' => false, 'number' => $number, 'minor' => $minor, 'title' => preg_replace('/^Chapter\s+\d+\s*[:·.-]\s*/i', '', (string) ($story['chapter'] ?? $m->title)),
                'state' => $finished ? 'done' : ($m->id === $currentId ? 'now' : ($open ? 'open' : 'later')),
                'done' => $done, 'total' => $must->count(), 'about' => $this->short((string) $m->description),
                // The manager hands out the chapter, and tells what came of it when it is finished.
                'says' => $manager && ($text = $finished ? ($story['debrief'] ?? null) : ($open ? ($story['brief'] ?? null) : null))
                    ? ['name' => $manager['name'], 'initials' => $manager['initials'], 'html' => LessonMarkdown::render($text), 'long' => mb_strlen($text) > 260] : null,
                'builds' => $finished ? [] : array_slice(self::projects($m->curriculumActivities ?? []), 0, 2),
                // Lessons approved before the one to do now stay out of the way until they are asked for.
                'past' => $finished ? 0 : (($first = $lessons->search(fn ($l) => $l['state'] !== 'done')) >= 3 ? $first : 0),
                'near' => $classmates['chapters'][$m->id] ?? [], 'lessons' => $lessons->all(),
                'opens' => $open || $finished ? null : $this->opens($m, $info),
            ];
        }

        $road = collect($chapters)->reject(fn ($c) => $c['minor'] ?? false);
        $must = $road->flatMap(fn ($c) => $c['lessons'])->where('required', true);
        $all = $road->isNotEmpty() && $road->every(fn ($c) => $c['state'] === 'done');

        return [
            'chapters' => $chapters, 'counts' => $counts, 'done' => $must->where('state', 'done')->count(), 'total' => $must->count(), 'finished' => $all,
            'chapters_done' => $road->where('state', 'done')->count(), 'chapters_total' => $road->sum(fn ($c) => $c['size'] ?? 1),
            'choosing' => $info && !$info['major'] && $info['core_complete'],
            'at' => $road->firstWhere('state', 'now')['id'] ?? $road->last()['id'] ?? '',
        ];
    }

    /** What a fellow builds in these lessons: the names of the projects. @return string[] */
    public static function projects(iterable $lessons): array
    {
        return collect($lessons)->pluck('title')->filter(fn ($t) => preg_match('/^[\w\s-]*\b(Project|Capstone)\b[\w\s-]*:/iu', $t))->map(fn ($t) => trim(Str::after($t, ':')))->values()->all();
    }

    /** A chapter's name without its number. */
    public static function name($milestone): string
    {
        return preg_replace('/^Chapter\s+\d+\s*[:·.-]\s*/iu', '', (string) (((array) $milestone->story)['chapter'] ?? $milestone->title));
    }

    protected function lesson($a, int $n, $p, ?string $mark, ?array $peers): array
    {
        $state = LessonDeskService::state($p, $p?->status === \App\Enums\CurriculumStatus::AVAILABLE);
        $kind = LessonShape::kind($a);
        $due = in_array($state, ['going', 'back'], true) ? $p?->deadline_at : null;

        return [
            'id' => $a->id, 'n' => $n, 'title' => $a->title, 'url' => route('curriculum.activity.show', $a), 'state' => $state, 'says' => self::SAYS[$state], 'icon' => LessonDeskService::STATES[$state][2], 'class' => LessonDeskService::STATES[$state][1],
            'kind' => $kind['name'], 'kind_icon' => $kind['icon'], 'required' => (bool) $a->is_required, 'catch_up' => (bool) $p?->catch_up && $state !== 'done',
            'points' => (int) $a->points, 'got' => $state === 'done' ? (int) $p->points_awarded : null, 'score' => $state === 'done' && $p->score_awarded ? (int) $p->score_awarded : null,
            'due' => $due ? (CurriculumPageService::dueIn($due) ?? 'Past its date') : null, 'soon' => $due && now()->diffInHours($due, false) < 24,
            'mark' => $mark, 'peers' => in_array($state, ['open', 'going', 'late', 'back'], true) ? $peers : null,
        ];
    }

    /** The first whole sentences of a description, never cut in the middle of a word. */
    protected function short(string $text): string
    {
        $out = '';
        foreach (preg_split('/(?<=[.!?])\\s+/u', LessonMarkdown::plain($text, 2000)) as $sentence) {
            if ($out !== '' && mb_strlen($out . $sentence) > 280) {
                break;
            }
            $out .= ($out === '' ? '' : ' ') . $sentence;
        }

        return $out;
    }

    /** Why a chapter is still closed, in one sentence. */
    protected function opens($m, ?array $info): string
    {
        if ($info && !$info['major'] && ($m->pathway_role ?? null) === 'core' && $info['other_chapters']->contains(fn ($o) => $o->sequence_order < $m->sequence_order)) {
            return 'This chapter comes after your pathway.';
        }
        $before = $m->prerequisiteMilestone ? preg_replace('/^Chapter\s+\d+\s*[:·.-]\s*/i', '', (string) ($m->prerequisiteMilestone->story['chapter'] ?? $m->prerequisiteMilestone->title)) : null;

        return $before ? "It opens when you finish \"{$before}\"." : 'It opens when you finish the chapter before it.';
    }
}
