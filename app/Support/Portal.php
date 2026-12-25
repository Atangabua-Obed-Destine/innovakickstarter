<?php

namespace App\Support;

use App\Models\KickstartRound;
use App\Models\Readiness\Member;
use App\Models\User;
use App\Services\GlossaryService;
use App\Services\Language\LanguageService;
use App\Services\TodayService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The fellow portal's frame: its six places, the pages inside each one, and dark or light.
 * One list feeds the tabs, the row of pages under them, the phone menu and the quick search.
 */
class Portal
{
    public const LOOKS = ['dark' => 'Dark', 'light' => 'Light', 'auto' => 'Like my device'];

    /** What a fellow sees before choosing. */
    public const DEFAULT_LOOK = 'dark';

    protected ?array $places = null;

    public function __construct(protected Request $request) {}

    public static function look(?User $user): string
    {
        return isset(self::LOOKS[$user?->look]) ? $user->look : self::DEFAULT_LOOK;
    }

    /** Why starting and sending work has to wait, and what to do about it. Null when nothing is on hold. */
    public static function hold(?User $user): ?array
    {
        if (!$user) {
            return null;
        }
        if (app(\App\Services\StandingService::class)->onHold($user)) {
            return ['title' => 'Your progress is on hold.', 'text' => 'A penalty of your weekly bar is still open.', 'url' => route('standing.show'), 'cta' => 'What to do'];
        }
        $team = app(\App\Services\SanctionService::class)->activeHold($user);

        return $team ? ['title' => 'The team has put your progress on hold' . ($team->ends_at ? ' until ' . $team->ends_at->format('j F') : '') . '.', 'text' => $team->reason,
            'url' => route('help.index'), 'cta' => 'Write to the team'] : null;
    }

    /** "25,000 FCFA": francs have no decimals. */
    public static function money(float|int|string|null $amount): string
    {
        return number_format((float) $amount) . ' FCFA';
    }

    /** The picture in front of a notification: its icon has a name from an older set, or one of ours. */
    public static function noteIcon(?string $icon): string
    {
        $ours = ['route', 'mic', 'users', 'spark', 'tent', 'talk', 'search', 'ruler', 'play', 'keys', 'help', 'growth', 'flask', 'eye', 'code', 'clock', 'cards', 'book', 'bag', 'back', 'award', 'calendar', 'phone', 'mail', 'wallet', 'flag', 'heart', 'flame', 'pencil', 'check', 'lock'];

        return in_array($icon, $ours, true) ? $icon : ([
            'check-circle' => 'check', 'x-circle' => 'back', 'arrow-up-circle' => 'growth', 'arrow-down-circle' => 'growth', 'chart-bar' => 'growth', 'video-camera' => 'play', 'star' => 'heart', 'badge-check' => 'award',
            'academic-cap' => 'award', 'briefcase' => 'bag', 'user' => 'users', 'user-group' => 'users', 'sparkles' => 'spark', 'currency-dollar' => 'wallet', 'credit-card' => 'wallet', 'cash' => 'wallet', 'banknotes' => 'wallet', 'exclamation' => 'alert', 'exclamation-triangle' => 'alert', 'fire' => 'flame',
        ][$icon] ?? 'bell');
    }

    /** Fellows get the portal frame; team areas keep the staff frame, also for somebody who is both. */
    public static function frames(?User $user, Request $request): bool
    {
        return (bool) $user?->hasRole('fellow') && !Portals::isAdmin() && !$request->routeIs('admin.*', 'mentor.*', 'recruiter.*');
    }

    /**
     * @return array<string, array{key: string, name: string, icon: string, url: string, count: int, active: bool,
     *         pages: array<int, array{name: string, about: string, icon: string, url: string, active: bool, note: ?string}>}>
     */
    public function places(User $user): array
    {
        if ($this->places !== null) {
            return $this->places;
        }
        $track = ($this->request->attributes->get('activeTrack') ?? $user->activeTrack())?->track;
        // Only what this track really has: rounds, key words and speaking come with the track's own content.
        $rounds = KickstartRound::published()->whereIn('track_id', $user->fellowTracks()->where('status', 'approved')->pluck('track_id'))->get();
        $live = $rounds->contains(fn ($r) => $r->isLive());
        $words = $track && app(GlossaryService::class)->terms($track);
        $speaks = app(LanguageService::class)->enabled($track);
        $lab = match (self::tone($track?->name)) {
            'tone-ds' => 'Python and SQL in your browser', 'tone-cy' => 'Hunt in logs and terminals', 'tone-cl' => 'Terminal, logs and access rules', default => 'JavaScript and SQL in your browser',
        };
        $client = Member::where('user_id', $user->id)->where('status', 'active')->whereHas('programme', fn ($q) => $q->whereIn('status', ['active', 'signed_off']))->exists();

        // name, what it is for, icon, route, routes it covers, note
        $list = [
            'home' => ['Home', 'home', [
                ['Home', 'What to do today', 'home', 'dashboard', ['dashboard', 'today.*']],
            ]],
            'learn' => ['Learn', 'book', [
                ['Curriculum', 'Your chapters and lessons', 'book', 'curriculum.index', ['curriculum.*']],
                ['Daily review', 'Three quick questions', 'cards', 'flash-review.index', ['flash-review.*']],
                $words ? ['Key words', 'The words of your job', 'words', 'curriculum.key-words', ['curriculum.key-words', 'language.words']] : null,
                ['Base Camp', 'Computer, maths and reading basics', 'tent', 'base-camp.index', ['base-camp.*']],
            ]],
            'practice' => ['Practice', 'code', [
                ['Practice Lab', $lab, 'code', 'practice.index', ['practice.*', 'detective.*']],
                $speaks ? ['Speak like a pro', 'Explain your work out loud', 'mic', 'language.index', ['language.*']] : null,
                ['Mock interviews', 'Practise before the real one', 'talk', 'interviews.index', ['interviews.*']],
                ['Typing', 'Five minutes a day', 'keys', 'typing.index', ['typing.*']],
                $rounds->isNotEmpty() ? ['Kickstart Rounds', 'Coding rounds with a ranking', 'flag', 'rounds.index', ['rounds.*'], $live ? 'Live now' : null] : null,
            ]],
            'career' => ['Career', 'bag', [
                ['Job Market', 'What employers ask for', 'market', 'career.index', ['career.*']],
                ['Employer briefs', 'Real tasks from companies', 'folder', 'briefs.index', ['briefs.*']],
                ['Presentations', 'Your demos and talks', 'play', 'presentations.index', ['presentations.*']],
                $client ? ['Client app testing', 'Your client programme', 'bug', 'readiness.home', ['readiness.*']] : null,
            ]],
            'people' => ['People', 'users', [
                ['Community', 'What your classmates finished', 'users', 'community.index', ['community.*']],
                $user->activeMentorshipPod() ? ['My pod', 'Your small group', 'group', 'mentorship-pod.show', ['mentorship-pod.*']] : null,
                ['AI mentor', 'A quick hint, any time', 'spark', 'ai-mentor.index', ['ai-mentor.*']],
                ['Ask a person', 'Write to the team', 'help', 'help.index', ['help.*']],
            ]],
            'me' => ['Me', 'growth', [
                ['My growth', 'How far you have come', 'growth', 'growth.index', ['growth.*', 'dashboard.*', 'activities.*']],
                ['Weekly bar', 'What each week needs', 'ruler', 'standing.show', ['standing.*']],
                ['Badges', 'What you have earned', 'award', 'curriculum.badges', ['curriculum.badges']],
                ['Profile', 'Your page for employers', 'user', 'profile.show', ['profile.*', 'tracks.*']],
                ['Fees', 'What is due and what is paid', 'wallet', 'fees.index', ['fees.*']],
                ['Attendance', 'Days you came in', 'calendar', 'attendance.index', ['attendance.*']],
                $user->internshipProfile ? ['Attestation', 'Your internship paper', 'paper', 'fellow.attestation.show', ['fellow.attestation.*']] : null,
            ]],
        ];

        $route = (string) $this->request->route()?->getName();
        // The page that names this route most closely wins: curriculum.badges belongs to Badges, not to Curriculum.
        $best = ['', -1];
        foreach ($list as $key => [, , $pages]) {
            foreach (array_filter($pages) as $i => $page) {
                foreach ($page[4] as $pattern) {
                    if (Str::is($pattern, $route) && strlen($pattern) > $best[1]) {
                        $best = ["{$key}.{$i}", strlen($pattern)];
                    }
                }
            }
        }

        $left = $this->request->routeIs('fellow.onboarding*') ? 0 : app(TodayService::class)->left($user, $track);
        $places = [];
        foreach ($list as $key => [$name, $icon, $pages]) {
            $made = [];
            foreach (array_filter($pages) as $i => $page) {
                $made[] = ['name' => $page[0], 'about' => $page[1], 'icon' => $page[2], 'url' => route($page[3]), 'active' => $best[0] === "{$key}.{$i}", 'note' => $page[5] ?? null,
                    'exact' => $route === $page[3]];
            }
            $places[$key] = ['key' => $key, 'name' => $name, 'icon' => $icon, 'url' => $made[0]['url'], 'count' => $key === 'home' ? $left : 0,
                'active' => str_starts_with($best[0], $key . '.'), 'pages' => $made];
        }

        return $this->places = $places;
    }

    /** The place and the page the fellow is on now (null on pages outside the six places, such as notifications). */
    public function here(User $user): array
    {
        $place = collect($this->places($user))->firstWhere('active', true);

        return ['place' => $place, 'page' => collect($place['pages'] ?? [])->firstWhere('active', true)];
    }

    /** The sign of a pathway. */
    public static function forkIcon(string $key): string
    {
        return ['frontend' => 'grid', 'backend' => 'data', 'mobile' => 'phone', 'fullstack' => 'code', 'game' => 'play', 'analytics' => 'chart', 'ml' => 'growth', 'ai' => 'spark',
            'soc' => 'eye', 'grc' => 'paper', 'offensive' => 'bug', 'cloud-ops' => 'cloud', 'devops' => 'swap'][$key] ?? 'route';
    }

    /** The sign of a Base Camp area. */
    public static function areaIcon(string $key): string
    {
        return ['typing' => 'keys', 'computer' => 'terminal', 'maths' => 'chart', 'english' => 'book', 'spreadsheets' => 'grid'][$key] ?? 'tent';
    }

    /**
     * A practice challenge in the fellow's words: the icon, what they work with, and how long it usually takes.
     *
     * @return array{icon: string, name: string, minutes: int}
     */
    public static function challenge(\App\Models\PracticeChallenge $c): array
    {
        $lab = (array) $c->workspace;
        [$icon, $name, $minutes] = match (true) {
            $c->kind === 'sql' => ['data', 'SQL', [5, 8, 12]],
            $c->kind === 'python' => ['notebook', 'Python', [6, 10, 15]],
            $c->kind === 'javascript' => ['code', 'JavaScript', [6, 10, 15]],
            $c->kind === 'quiz' => ['help', 'Quick question', [2, 2, 3]],
            !empty($lab['scenario']) => ['terminal', 'Terminal', [6, 10, 15]],
            !empty($lab['iam']) => ['users', 'IAM simulator', [6, 10, 15]],
            !empty($lab['dataset']) => ['search', 'Logs and records', [5, 8, 12]],
            default => ['target', 'Work it out', [3, 4, 6]],
        };

        return ['icon' => $icon, 'name' => $name, 'minutes' => $minutes[max(1, min(3, (int) $c->difficulty)) - 1]];
    }

    /** The colour of the fellow's track, as on the landing page. */
    public static function tone(?string $slugOrName): string
    {
        $s = Str::lower((string) $slugOrName);

        return match (true) {
            str_contains($s, 'data') => 'tone-ds',
            str_contains($s, 'cyber'), str_starts_with($s, 'cy-') => 'tone-cy',
            str_contains($s, 'cloud'), str_starts_with($s, 'cl-') => 'tone-cl',
            default => 'tone-se',
        };
    }

    /** The sign of a track. */
    public static function sign(?string $slugOrName): string
    {
        return ['tone-ds' => 'chart', 'tone-cy' => 'shield', 'tone-cl' => 'cloud'][self::tone($slugOrName)] ?? 'code';
    }

    /**
     * How a lesson goes in this track: the tracks do not work the same way, and the first day says so.
     *
     * @return array<int, array{0: string, 1: string, 2: string}> icon, name, one sentence
     */
    public static function way(?string $track): array
    {
        $back = ['talk', 'Get advice', 'A person from the team reads it and writes back: approved, or what to make better.'];

        return match (self::tone($track)) {
            'tone-ds' => [['book', 'Read', 'Short, with examples from a real shop.'], ['notebook', 'Work in a notebook', 'It opens in Google Colab in your browser, with the data already inside.'],
                ['send', 'Send what you found', 'The link to your notebook, and the answer in your own words.'], $back],
            'tone-cy' => [['book', 'Read', 'What the attack or the tool is, in plain words.'], ['terminal', 'Work in the lab', 'Real logs and a Linux terminal on the page. Nothing to install, nothing you can break.'],
                ['check', 'Find the answers', 'The lab tells you at once if you are right.'], ['pencil', 'Write the report', 'As an analyst does: what happened, how you know, what to do.'], $back],
            'tone-cl' => [['book', 'Read', 'What the service does and when to use it.'], ['terminal', 'Work in the lab', 'A terminal and an access simulator on the page. No bank card needed.'],
                ['cloud', 'Try it for real, if you can', 'In your own AWS account, then clean up so nothing costs money.'], ['pencil', 'Write the note', 'What you did and how you checked it, as in a real team.'], $back],
            default => [['book', 'Read', 'Short, with code you can try on the page.'], ['code', 'Build it', 'In your own code editor, step by step.'],
                ['send', 'Send it', 'Push it to GitHub and share the link, as developers do every day.'], $back],
        };
    }

    /** Five minutes in front of people: one thing a minute, as people of this job present their work. @return string[] */
    public static function demo(?string $track): array
    {
        return match (self::tone($track)) {
            'tone-ds' => ['The question somebody asked you.', 'Where the data came from, and what was wrong with it.', 'One chart that answers the question.', 'What the manager should do now.', 'How sure you are, and what could change your mind.'],
            'tone-cy' => ['What was reported, and by whom.', 'Where you looked.', 'The proof: one log line or one screen.', 'What it means for the customer.', 'What to do first, and what can wait.'],
            'tone-cl' => ['What the system does, in one picture.', 'What was broken, slow or missing.', 'What you changed.', 'How you checked that it works.', 'What it costs in a month.'],
            default => ['The problem, in one sentence.', 'The app working, on a phone.', 'One piece of code you are proud of.', 'What broke, and how you fixed it.', 'What you would build next.'],
        };
    }

    /** A title as an example, from the fellow's own kind of work. */
    public static function demoTitle(?string $track): string
    {
        return ['tone-ds' => 'Which branch sells most rice, and why', 'tone-cy' => 'How we found the stolen password at the bank', 'tone-cl' => 'Moving a shop website to AWS for under 5 000 FCFA a month'][self::tone($track)] ?? 'A price list customers can search on their phone';
    }

    public static function greeting(): string
    {
        $hour = (int) now('Africa/Douala')->format('G');

        return $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    }
}
