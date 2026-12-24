<?php

namespace App\Services;

use App\Models\FellowCurriculumProgress;
use App\Models\FoundationResult;
use App\Models\TrackCurriculumActivity;
use App\Models\TypingSession;
use App\Models\User;
use App\Support\LessonSteps;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Lessons and the other pages of the portal, connected. A step that says "take the Base Camp check" gets the button that
 * opens it, the page opened from there leads back to the step, and what the system already knows (the typing result, the
 * result of the check) is shown in the step, ticks it and goes along with the work: nobody takes a picture of it.
 *
 * The lesson text stays plain: a page is recognised by its name or its address (/typing) in a step.
 */
class LessonToolService
{
    /**
     * says: how a step names the page. knows: the result the system has (see result()). instead: a page this one replaces in the same step.
     * pages: where the way back to the lesson is shown.
     */
    public const TOOLS = [
        'typing-test' => ['name' => 'Typing test', 'says' => '~(?<![\w/])/typing(?![\w/-])|\btyping test\b~i', 'icon' => 'keys', 'cta' => 'Take the typing test', 'again' => 'Take it again',
            'route' => 'typing.practice', 'with' => ['mode' => 'test'], 'pages' => ['typing.*'], 'knows' => 'typing'],
        'base-camp-check' => ['name' => 'Base Camp check', 'says' => '~(?<![\w/])/base-camp(?![\w/-])|\bBase Camp check\b~i', 'icon' => 'tent', 'cta' => 'Take the Base Camp check', 'again' => 'Take it again',
            'route' => 'base-camp.check', 'pages' => ['base-camp.*', 'typing.*'], 'knows' => 'check'],
        'base-camp' => ['name' => 'Base Camp', 'says' => '~\bBase Camp (?:areas?|lessons?)\b~i', 'icon' => 'tent', 'cta' => 'Open Base Camp',
            'route' => 'base-camp.index', 'pages' => ['base-camp.*', 'typing.*'], 'tells' => 'gaps'],
        'advert' => ['name' => 'You vs a job advert', 'says' => '~\bYou vs a job advert\b~i', 'icon' => 'bag', 'cta' => 'Compare with an advert', 'route' => 'career.index', 'with' => ['tab' => 'advert'], 'pages' => ['career.*'], 'instead' => 'job-market'],
        'job-market' => ['name' => 'Job Market', 'says' => '~(?<![\w/])/job-market(?![\w/-])|\bJob Market\b~i', 'icon' => 'bag', 'cta' => 'Open the Job Market', 'route' => 'career.index', 'pages' => ['career.*']],
        'standing' => ['name' => 'My Standing', 'says' => '~(?<![\w/])/my-standing(?![\w/-])|\bMy Standing\b~', 'icon' => 'flag', 'cta' => 'Open My Standing', 'route' => 'standing.show', 'pages' => ['standing.*']],
        'practice' => ['name' => 'Practice Lab', 'says' => '~(?<![\w/])/practice(?![\w/-])|\bPractice Lab\b~', 'icon' => 'code', 'cta' => 'Open the Practice Lab', 'route' => 'practice.index', 'pages' => ['practice.*']],
        'interviews' => ['name' => 'Interviews', 'says' => '~(?<![\w/])/interviews(?![\w/-])|\bInterviews page\b~', 'icon' => 'mic', 'cta' => 'Open the Interviews page', 'route' => 'interviews.index', 'pages' => ['interviews.*']],
        'help' => ['name' => 'Ask a person', 'says' => '~(?<![\w/])/help(?![\w/-])|\bAsk a human\b~', 'icon' => 'users', 'cta' => 'Ask a person', 'route' => 'help.index', 'pages' => ['help.*']],
        'workshop' => ['name' => 'Workshop', 'says' => '~\bguided workshop\b~i', 'icon' => 'code', 'cta' => 'Open the workshop', 'again' => 'Open it again', 'on' => 'Go on with the workshop',
            'route' => 'curriculum.activity.workshop', 'pages' => [], 'knows' => 'workshop'],
        'first-lesson' => ['name' => 'Your first lesson', 'says' => '~\bOpen your first submission\b~i', 'icon' => 'book', 'cta' => 'Open my first lesson', 'route' => 'curriculum.activity.show', 'pages' => []],
    ];

    /** Addresses a lesson writes in brackets after the name of a page: "the Typing page (`/typing`)". */
    protected const ADDRESSES = ['typing' => 'typing.index', 'base-camp' => 'base-camp.index', 'job-market' => 'career.index', 'my-standing' => 'standing.show', 'practice' => 'practice.index', 'interviews' => 'interviews.index', 'help' => 'help.index'];

    public function __construct(protected FoundationService $foundations) {}

    /** The pages a text sends the fellow to. @return string[] keys of TOOLS */
    public static function named(string $text): array
    {
        $keys = array_keys(array_filter(self::TOOLS, fn ($t) => preg_match($t['says'], $text)));

        return array_values(array_diff($keys, array_filter(array_map(fn ($k) => self::TOOLS[$k]['instead'] ?? null, $keys))));
    }

    /**
     * What every step of a lesson offers: its pages, and what is already known there.
     *
     * @param array|null $sections from LessonSteps::parse()
     * @return array<string, array<int, array{key: string, name: string, icon: string, cta: string, url: string, asks: bool, result: ?array, tells: ?string}>> step key => pages
     */
    public function forSteps(User $fellow, TrackCurriculumActivity $activity, ?array $sections): array
    {
        $out = [];
        foreach (collect($sections)->where('kind', 'steps') as $section) {
            foreach ($section['items'] as $item) {
                foreach (self::named(self::text($item['html'])) as $key) {
                    $t = self::TOOLS[$key];
                    if ($key === 'workshop') {
                        if (!WorkshopService::of($activity)) {
                            continue;
                        }
                        $url = route($t['route'], $activity);
                    } elseif ($key === 'first-lesson') {
                        $first = TrackCurriculumActivity::where('track_id', $activity->track_id)->where('is_active', true)->orderBy('sequence_order')->first(['id']);
                        if (!$first || $first->id === $activity->id) {
                            continue;
                        }
                        $url = route($t['route'], $first);
                    } else {
                        $url = route($t['route'], ($t['with'] ?? []) + ['from' => $activity->id, 'step' => $item['key']]);
                    }
                    $result = isset($t['knows']) ? ($key === 'workshop' ? app(WorkshopService::class)->result($fellow, $activity) : $this->result($fellow, $t['knows'])) : null;
                    $out[$item['key']][] = ['key' => $key, 'name' => $t['name'], 'icon' => $t['icon'], 'cta' => $result ? ($result['whole'] ? $t['again'] : ($t['on'] ?? $t['cta'])) : $t['cta'], 'url' => $url,
                        'asks' => isset($t['knows']), 'result' => $result, 'tells' => isset($t['tells']) ? $this->gaps($fellow) : null];
                }
            }
        }

        return $out;
    }

    /** The step of a lesson that names a page, to lead back to it. */
    public static function stepOf(TrackCurriculumActivity $activity, string $key): ?string
    {
        return collect(LessonSteps::parse($activity->instructions) ?? [])->where('kind', 'steps')->flatMap(fn ($s) => $s['items'])
            ->first(fn ($i) => in_array($key, self::named(self::text($i['html'])), true))['key'] ?? null;
    }

    /**
     * Tick the steps whose result is there: the fellow did them, wherever they did them.
     *
     * @param array $tools from forSteps()
     */
    public function tick(FellowCurriculumProgress $progress, array $tools): void
    {
        $done = array_keys(array_filter($tools, fn ($list) => ($asks = array_filter($list, fn ($t) => $t['asks'])) && !array_filter($asks, fn ($t) => !($t['result']['whole'] ?? false))));
        $new = array_diff($done, (array) $progress->checked_steps);
        if (!$new) {
            return;
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($progress, $new) {
            $row = FellowCurriculumProgress::whereKey($progress->getKey())->lockForUpdate()->first();
            $row->checked_steps = array_values(array_unique(array_merge((array) $row->checked_steps, $new)));
            $row->save();
            $progress->checked_steps = $row->checked_steps;
            $progress->syncOriginalAttribute('checked_steps');
        });
    }

    /**
     * What a lesson asks for that the system measured itself. It goes along with the work (evidence.portal).
     *
     * @return array<int, array{key: string, name: string, icon: string, cta: string, url: string, result: ?array}>
     */
    public function asked(User $fellow, TrackCurriculumActivity $activity): array
    {
        return collect($this->forSteps($fellow, $activity, LessonSteps::parse($activity->instructions)))->flatten(1)->where('asks', true)->unique('key')->values()->all();
    }

    /** What is stored with the work that is sent. @return array<int, array{key: string, name: string, text: string, at: string}> */
    public function evidence(User $fellow, TrackCurriculumActivity $activity): array
    {
        return collect($this->asked($fellow, $activity))->filter(fn ($t) => $t['result'])
            ->map(fn ($t) => ['key' => $t['key'], 'name' => $t['name'], 'text' => $t['result']['text'], 'at' => $t['result']['at']->toIso8601String()])->values()->all();
    }

    /** The same as one line for each result, for the AI that checks or reviews the work. */
    public static function lines(?array $evidence): string
    {
        return collect($evidence)->map(fn ($e) => "- {$e['name']}: {$e['text']} (" . substr((string) $e['at'], 0, 10) . ')')->implode("\n");
    }

    /** @return array{text: string, at: \Carbon\CarbonInterface, whole: bool, parts?: array}|null whole: everything that belongs to it is done */
    public function result(User $fellow, string $what): ?array
    {
        return $this->known[$fellow->id . $what] ??= $what === 'typing' ? $this->typing($fellow) : $this->check($fellow);
    }

    /** @var array<string, ?array> */
    protected array $known = [];

    protected function typing(User $fellow): ?array
    {
        $s = TypingSession::where('fellow_id', $fellow->id)->where('mode', 'test')->latest('id')->first();

        return $s ? ['text' => round($s->wpm) . ' words a minute, ' . round($s->accuracy) . '% right', 'at' => $s->created_at, 'whole' => true] : null;
    }

    protected function check(User $fellow): ?array
    {
        $areas = $this->foundations->areas();
        $rows = FoundationResult::where('fellow_id', $fellow->id)->where('kind', 'check')->orderByDesc('id')->get()->unique('area')->keyBy('area');
        $mine = $areas->filter(fn ($a) => $rows->has($a->key));
        if ($mine->isEmpty()) {
            return null;
        }
        $whole = $mine->count() === $areas->count();

        return ['parts' => $mine->map(fn ($a) => ['name' => $a->title, 'percent' => (int) round($rows[$a->key]->percent), 'ready' => (bool) $rows[$a->key]->passed])->values()->all(),
            'text' => $mine->map(fn ($a) => $a->title . ' ' . round($rows[$a->key]->percent) . '%')->implode(', ') . ($whole ? '' : ' (' . $mine->count() . ' of ' . $areas->count() . ' parts done)'),
            'at' => $mine->map(fn ($a) => $rows[$a->key]->created_at)->max(), 'whole' => $whole];
    }

    /** Which basics are worth a look, for a step that plans the catch-up. */
    protected function gaps(User $fellow): ?string
    {
        $status = collect($this->foundations->status($fellow))->where('checked', true);
        if ($status->isEmpty()) {
            return null;
        }
        $weak = $status->where('ready', false);

        return $weak->isEmpty() ? 'Everything you checked is above the target. You need no catch-up.'
            : 'Below the target: ' . $weak->map(fn ($a) => $a['title'] . ' (' . str_replace([' wpm · ', '%'], [' words a minute, ', '%'], (string) $a['best']) . ')')->implode(', ') . '.';
    }

    /**
     * A page's address in brackets is for reading on paper. In a step that has the button it goes away; elsewhere it opens the page.
     *
     * @param bool $button the text stands above a button to that page
     */
    public static function dress(HtmlString|string|null $html, bool $button = false): HtmlString
    {
        return new HtmlString(preg_replace_callback('~\s*\(<code>/([a-z-]+)</code>\)~', function ($m) use ($button) {
            if (!isset(self::ADDRESSES[$m[1]])) {
                return $m[0];
            }

            return $button ? '' : ' (<a href="' . e(route(self::ADDRESSES[$m[1]])) . '">open it</a>)';
        }, (string) $html));
    }

    protected static function text(HtmlString|string $html): string
    {
        return html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5);
    }

    /**
     * The lesson this page was opened from, to lead back to it: ?from= and ?step= bring it, the session keeps it while the
     * fellow stays on the pages that belong to it.
     *
     * @return array{title: string, step: ?string, url: string}|null
     */
    public function back(Request $request): ?array
    {
        if ($request->attributes->has('lessonWay')) {
            return $request->attributes->get('lessonWay');
        }
        $way = $this->way($request);
        $request->attributes->set('lessonWay', $way);

        return $way;
    }

    protected function way(Request $request): ?array
    {
        if (!$request->hasSession() || !$request->user()) {
            return null;
        }
        $id = $request->query('from');
        if (is_string($id) && Str::isUuid($id) && ($a = TrackCurriculumActivity::find($id, ['id', 'title', 'track_id', 'instructions'])) && $request->user()->isEnrolledIn($a->track_id)) {
            $item = collect(LessonSteps::parse($a->instructions) ?? [])->flatMap(fn ($s) => $s['items'])->firstWhere('key', (string) (is_string($request->query('step')) ? $request->query('step') : ''));
            $step = $item['key'] ?? null;
            $request->session()->put('lesson_way', ['id' => $a->id, 'title' => $a->title, 'step' => $step, 'name' => $item['name'] ?? null, 'from' => $request->route()?->getName(), 'at' => now()->timestamp]);
        }
        $way = $request->session()->get('lesson_way');
        if (!is_array($way) || $way['at'] < now()->subHours(3)->timestamp) {
            return null;
        }
        $pages = collect(self::TOOLS)->first(fn ($t) => Str::is($t['pages'], (string) $way['from']))['pages'] ?? [];
        if (!$pages || !$request->routeIs(...$pages)) {
            return null;
        }

        return ['title' => $way['title'], 'step' => $way['step'] ? ($way['name'] ?? 'step ' . Str::afterLast($way['step'], ':')) : null,
            'url' => route('curriculum.activity.show', $way['id']) . ($way['step'] ? '#step-' . str_replace(':', '-', $way['step']) : '')];
    }

    /** The fellow is back in the lesson. */
    public static function arrived(Request $request, TrackCurriculumActivity $activity): void
    {
        if ($request->hasSession() && ($request->session()->get('lesson_way')['id'] ?? null) === $activity->id) {
            $request->session()->forget('lesson_way');
        }
    }
}
