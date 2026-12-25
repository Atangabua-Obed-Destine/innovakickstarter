<?php

namespace App\Http\Controllers;

use App\Models\AdminSetting;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Support\PortalHome;
use App\Support\Portals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * The public landing page.
 *
 * Everything it states must be true today: the four tracks with real
 * curricula, counts read from the curriculum and the job-market research,
 * and the organisation's contact details from the admin settings.
 */
class HomeController extends Controller
{
    /** The tracks shown on the landing page, in order, with their story and roads. */
    public const TRACKS = [
        'software-engineering' => [
            'pitch' => 'Build the apps a growing business runs on.',
            'story' => 'You join the engineering team at Nkwen Traders, a business with shops in Bamenda and Bafoussam, and build the tools its staff and customers use.',
            'pathways' => ['backend' => 'Backend (Laravel)', 'frontend' => 'Frontend (React)', 'mobile' => 'Mobile (Flutter)', 'fullstack' => 'Full-stack', 'game' => 'Game development (Unity)'],
            'first_job' => 'Junior Software Developer',
        ],
        'data-science' => [
            'pitch' => 'Turn records nobody reads into decisions.',
            'story' => 'You join the analytics team at Nkwen Traders, where years of sales records sit unread, and help managers decide with numbers instead of feelings.',
            'pathways' => ['analytics' => 'Data Analytics', 'ml' => 'Machine Learning', 'ai' => 'AI & Automation'],
            'first_job' => 'Junior Data Analyst',
        ],
        'cybersecurity' => [
            'pitch' => 'Protect banks, hospitals and mobile wallets.',
            'story' => 'You take a seat on the Watch Floor at Wouri Shield, a security company looking after a bank, a hospital, a mobile wallet and more.',
            'pathways' => ['soc' => 'Defensive / SOC', 'grc' => 'Governance, Risk & Compliance', 'offensive' => 'Offensive / AppSec'],
            'first_job' => 'Junior Security Analyst',
        ],
        'cloud-engineering' => [
            'pitch' => 'Keep real systems running in the cloud.',
            'story' => 'You join the Ops Desk at Sanaga Cloud Services, the company that keeps a shop, a bank, a hospital and a mobile wallet running on AWS.',
            'pathways' => ['cloud-ops' => 'Cloud Ops & Support', 'devops' => 'DevOps & Platform'],
            'first_job' => 'Cloud Support Associate',
        ],
    ];

    /** Activity types as the page names them. */
    protected const KINDS = [
        'research' => 'Lesson', 'reflection' => 'Lesson', 'project' => 'Project', 'debug_challenge' => 'Debug challenge',
        'case_study' => 'Case study', 'mock_interview' => 'Mock interview', 'blog_post' => 'Write-up',
    ];

    public function index(): View|RedirectResponse
    {
        // "/" at the portal's and at the admins' address is their front door.
        if (in_array(Portals::here(), [Portals::APP, Portals::ADMIN], true)) {
            return redirect()->to(auth()->check() ? PortalHome::url(auth()->user()) : route('login'));
        }

        $facts = Cache::remember('home:facts:v2', 600, fn () => $this->facts());

        return view('welcome', $facts + [
            'org' => [
                'name' => (string) AdminSetting::get('company_name', 'I-NNOVA CMR'),
                'address' => (string) AdminSetting::get('attestation_org_address', 'Bamenda, Cameroon'),
                'email' => (string) AdminSetting::get('attestation_org_email', 'contact@i-nnovacmr.com'),
                'website' => (string) AdminSetting::get('attestation_org_website', ''),
            ],
        ]);
    }

    /** Everything on the page that is counted or named: read from the curriculum and the job-market research. */
    public function facts(): array
    {
        $rows = Track::whereIn('slug', array_keys(self::TRACKS))->where('is_active', true)->get()->keyBy('slug');
        $activities = TrackCurriculumActivity::query()
            ->whereIn('track_id', $rows->pluck('id'))
            ->where('is_active', true)
            ->orderBy('sequence_order')
            ->get(['id', 'track_id', 'milestone_id', 'title', 'type'])
            ->groupBy('milestone_id');
        $milestones = TrackMilestone::query()
            ->whereIn('track_id', $rows->pluck('id'))
            ->where('is_active', true)
            ->orderBy('sequence_order')
            ->get(['id', 'track_id', 'title', 'pathways', 'sequence_order'])
            ->filter(fn ($m) => $activities->has($m->id))
            ->groupBy('track_id');

        $tracks = [];
        $board = [];
        $feed = [];
        foreach (self::TRACKS as $slug => $info) {
            $track = $rows->get($slug);
            if (!$track) {
                continue;
            }
            $chapters = $milestones->get($track->id, collect())->values();
            $own = $chapters->flatMap(fn ($m) => $activities->get($m->id)->map(fn ($a) => [
                'title' => trim((string) preg_replace('/^((Mini )?Project|Problem Solving( \d+)?|Mock Interview|Brand|Hands-On):\s*/', '', $a->title)),
                'kind' => self::KINDS[$a->getRawOriginal('type')] ?? 'Activity',
                'type' => $a->getRawOriginal('type'),
                'capstone' => str_starts_with($a->title, 'Project:'),
                'chapter' => $m->title,
                'track' => $track->name,
                'slug' => $slug,
            ]));

            $tracks[] = $info + [
                'slug' => $slug,
                'name' => $track->name,
                'activities' => $own->count(),
                'projects' => $own->where('type', 'project')->count(),
                'adverts' => $this->advertCount($slug),
            ] + $this->route($chapters, $info['pathways']);
            $board[] = $this->spread($own->where('capstone', true)->values(), 3);
            $feed[] = $this->spread($own->where('capstone', false)->where('kind', '!=', 'Activity')->values(), 4);
        }

        return [
            'tracks' => $tracks,
            'board' => $this->interleave($board),
            'feed' => $this->interleave($feed),
            'activityTotal' => array_sum(array_column($tracks, 'activities')),
            'projectTotal' => array_sum(array_column($tracks, 'projects')),
            'advertTotal' => array_sum(array_column($tracks, 'adverts')),
            'roadTotal' => array_sum(array_map(fn ($t) => count($t['pathways']), $tracks)),
            'skills' => $this->skills('data-science', ['communication', 'sql', 'python', 'bi_dashboards', 'statistics']),
        ];
    }

    /** The chapters of a track: what everyone starts with, each direction, and what everyone finishes with. */
    protected function route(Collection $chapters, array $pathways): array
    {
        $first = $chapters->search(fn ($m) => !empty($m->pathways));
        $shared = $chapters->filter(fn ($m) => empty($m->pathways));

        return [
            'start' => $shared->filter(fn ($m, $i) => $first === false || $i < $first)->pluck('title')->values()->all(),
            'finish' => $shared->filter(fn ($m, $i) => $first !== false && $i > $first)->pluck('title')->values()->all(),
            'roads' => collect($pathways)->map(fn ($label, $key) => [
                'name' => $label,
                'chapters' => $chapters->filter(fn ($m) => in_array($key, (array) $m->pathways, true))->pluck('title')->values()->all(),
            ])->values()->all(),
        ];
    }

    /** A few items spread evenly over the whole track, so the page shows its beginning, middle and end. */
    protected function spread(Collection $items, int $count): array
    {
        if ($items->count() <= $count) {
            return $items->all();
        }

        return collect(range(0, $count - 1))
            ->map(fn ($i) => $items[(int) floor(($i + 0.5) * $items->count() / $count)])
            ->all();
    }

    /** One from each track in turn. */
    protected function interleave(array $lists): array
    {
        $out = [];
        for ($i = 0, $max = $lists ? max(array_map('count', $lists)) : 0; $i < $max; $i++) {
            foreach ($lists as $list) {
                if (isset($list[$i])) {
                    $out[] = $list[$i];
                }
            }
        }

        return $out;
    }

    /** How often employers asked for some skills, from the real adverts behind the Job Market page. */
    protected function skills(string $slug, array $keys): array
    {
        $data = $this->market($slug);

        return collect($data['skills'] ?? [])
            ->filter(fn ($s) => in_array($s['key'] ?? '', $keys, true))
            ->map(fn ($s) => ['label' => trim((string) preg_replace('/\s*\(.*\)$/', '', $s['label'])), 'percent' => (int) round(100 * $s['frequency'])])
            ->values()->all();
    }

    /** How many real job adverts the track's Job Market research is built on. */
    protected function advertCount(string $slug): int
    {
        return (int) ($this->market($slug)['summary']['postings'] ?? 0);
    }

    protected function market(string $slug): array
    {
        $file = database_path("data/job-market/{$slug}.json");

        return is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
    }
}
