<?php

namespace App\Services;

use App\Http\Controllers\HomeController;
use App\Models\FellowBadge;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Support\Portal;
use App\Support\Portals;
use App\Support\TrackExperience;
use Illuminate\Support\Str;

/**
 * The fellow's own page: what an employer sees, plus what only the fellow sees: what is still missing,
 * the project that comes next, and words to start from, taken from their track and their approved work.
 */
class ProfileService
{
    /** Which kind of work makes a GitHub page worth having, per track. */
    private const GITHUB = ['tone-se' => 'Your code lives there. One click and an employer can read it.', 'tone-ds' => 'Save your notebooks there and an employer can open them.',
        'tone-cy' => 'Keep your scripts and write-ups there, without client names.', 'tone-cl' => 'Keep your scripts and templates there, without access keys.'];

    private const TRACK = ['tone-se' => 'software-engineering', 'tone-ds' => 'data-science', 'tone-cy' => 'cybersecurity', 'tone-cl' => 'cloud-engineering'];

    public function __construct(protected PortfolioService $portfolio, protected HomeService $home) {}

    /** Everything on the page. The visitor's version has nothing that only helps the fellow. */
    public function page(User $fellow, bool $mine): array
    {
        $p = $this->portfolio->build($fellow);
        $track = $p['track'];
        $pins = $this->pins($fellow);
        $p['projects'] = $p['projects']->map(fn ($x) => $x + ['pinned' => in_array($x['id'], $pins, true)])->sortByDesc('pinned')->values();
        // Half a year at most, and not the months before they came.
        $days = $this->home->days($fellow, (int) max(13, min(26, ceil($fellow->created_at->diffInWeeks(now())) + 1)));

        return $p + [
            'mine' => $mine, 'tone' => Portal::tone($track?->name),
            'days' => $days['active'] >= ($mine ? 1 : 10) ? $days : null, // three lonely squares would tell an employer nothing
            'medals' => $this->medals($fellow),
            'can' => $this->can($fellow),
            'start' => ['immediate' => 'Can start now', '2_weeks' => 'Can start in 2 weeks', '1_month' => 'Can start in 1 month', '3_months' => 'Can start in 3 months'][$fellow->availability] ?? null,
            'address' => Portals::at(Portals::SITE, fn () => $fellow->username ? route('talent.profile', $fellow) : route('public.profile.show', $fellow)), // the one to share
            'ready' => $mine ? $this->ready($fellow, $p) : null,
            'next' => $mine ? $this->nextProject($fellow) : null,
        ];
    }

    /** What an employer looks for, and what is still missing. @return array{done: int, total: int, missing: array<int, array>} */
    public function ready(User $fellow, array $page): array
    {
        $tone = Portal::tone($page['track']?->name);
        $list = [
            ['photo', (bool) $fellow->avatar, 'Add a photo', 'People remember a face. Daylight, no filter, you alone.', 'camera'],
            ['headline', mb_strlen(trim((string) $fellow->headline)) >= 12, 'Say who you are in one line', 'It stands under your name, everywhere.', 'pencil'],
            ['bio', mb_strlen(trim((string) $fellow->bio)) >= 120, 'Tell your story', 'What you study or do, what you built, what you look for.', 'user'],
            ['github_url', !empty($page['links']['GitHub']), 'Add your GitHub', self::GITHUB[$tone], 'code'],
            ['linkedin_url', !empty($page['links']['LinkedIn']), 'Add your LinkedIn', 'Most recruiters write there first.', 'link'],
            ['skill', count($this->can($fellow)) >= 3, 'Name three things you can do', 'Small things count.', 'check'],
            ['is_public', (bool) $fellow->is_public, 'Open your page to employers', 'Now only you can see it.', 'eye'],
        ];
        $missing = array_values(array_map(fn ($x) => ['key' => $x[0], 'name' => $x[2], 'why' => $x[3], 'icon' => $x[4], 'url' => route('profile.edit') . '#f-' . $x[0]], array_filter($list, fn ($x) => !$x[1])));

        return ['done' => count($list) - count($missing), 'total' => count($list), 'missing' => $missing];
    }

    /** The project the fellow reaches next: an empty page shows what will stand there. */
    public function nextProject(User $fellow): ?array
    {
        $track = $fellow->primaryTrack?->track;
        if (!$track) {
            return null;
        }
        $done = $fellow->curriculumProgress()->where('status', 'completed')->pluck('curriculum_activity_id')->flip();
        $a = TrackCurriculumActivity::with('milestone')->where('track_id', $track->id)->where('is_active', true)->whereIn('type', ['project', 'case_study'])->whereNotNull('milestone_id')->get()
            ->filter(fn ($a) => $a->milestone?->is_active && !$done->has($a->id) && !$a->milestone->pathways)
            ->pipe(fn ($all) => $all->filter(fn ($a) => PortfolioService::isProject($a->title))->whenEmpty(fn () => $all))->sortBy([['milestone.sequence_order', 'asc'], ['sequence_order', 'asc']])->first();

        return $a ? ['title' => self::plain($a->title), 'chapter' => $a->milestone->story['chapter'] ?? $a->milestone->title, 'url' => route('curriculum.index') . '#milestone-' . $a->milestone_id] : null;
    }

    /** Lines to start from: true for this track and this fellow. @return string[] */
    public function headlines(User $fellow): array
    {
        $track = $fellow->primaryTrack?->track;
        $facts = $track ? HomeController::TRACKS[$track->slug] ?? HomeController::TRACKS[self::TRACK[Portal::tone($track->name)]] : null;
        if (!$facts) {
            return [];
        }
        $best = $this->portfolio->build($fellow)['projects']->sortByDesc('score')->first();
        $town = trim(explode(',', (string) $fellow->location)[0]);

        return array_values(array_filter([
            Str::limit(($facts['first_job'] . ' in training') . ($town !== '' ? ", {$town}" : ''), 150, ''),
            'I am learning to ' . lcfirst(rtrim($facts['pitch'], '.')),
            $best ? Str::limit('I built ' . self::plain($best['title']), 150, '') : null,
        ]));
    }

    /** First words for the story. @return array<string, string> the word on the button => the words it writes */
    public function starters(User $fellow): array
    {
        $best = $this->portfolio->build($fellow)['projects']->sortByDesc('score')->first();

        return array_filter(['I study ...' => 'I study', 'I built ...' => $best ? 'I built ' . self::plain($best['title']) . ':' : 'I built', 'I am good at ...' => 'I am good at', 'I am looking for ...' => 'I am looking for']);
    }

    /** Skills the lessons already proved, for the list the fellow writes themselves. @return string[] */
    public function proved(User $fellow): array
    {
        $track = $fellow->primaryTrack?->track;

        return $track ? collect(app(SkillMapService::class)->forFellow($fellow, $track))->where('percent', '>=', 30)->sortByDesc('percent')->take(8)->pluck('label')->all() : [];
    }

    /** @return string[] what the fellow says they can do */
    public function can(User $fellow): array
    {
        $s = $fellow->skills;

        return is_array($s) ? array_values(array_filter($s['skills'] ?? (array_is_list($s) ? $s : []), 'is_string')) : [];
    }

    /** Show a project first, or put it back in the row. Four at most, as on a shop window. */
    public function pin(User $fellow, string $id): bool
    {
        $pins = $this->pins($fellow);
        $on = !in_array($id, $pins, true);
        $pins = $on ? array_slice([...$pins, $id], -4) : array_values(array_diff($pins, [$id]));
        $fellow->update(['skills' => array_merge($fellow->skills ?? [], ['pinned' => $pins])]);

        return $on;
    }

    /** @return string[] */
    protected function pins(User $fellow): array
    {
        return array_values(array_filter((array) ($fellow->skills['pinned'] ?? []), 'is_string'));
    }

    /** The finished chapters, as medals. @return array<int, array{number: ?string, name: string}> */
    protected function medals(User $fellow): array
    {
        return FellowBadge::with('milestone')->where('fellow_id', $fellow->id)->whereNotNull('milestone_id')->orderBy('earned_at')->get()
            ->map(function ($b) {
                $name = (string) ($b->milestone?->story['chapter'] ?? $b->milestone?->title ?? $b->badge_name);

                return ['number' => preg_match('/(\d+)/', $name, $m) ? $m[1] : null, 'name' => $name];
            })->all();
    }

    /** "Project: Sales Calculator" and "Brand: My first look at data" are names of lessons; on a page for employers the first word goes. */
    public static function plain(string $title): string
    {
        return trim(preg_replace('/^((Mini|Final|Capstone|Chapter) )?(Project|Case study|Brand)\s*:\s*/i', '', $title));
    }
}
