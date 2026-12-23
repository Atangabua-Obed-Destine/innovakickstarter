<?php

namespace App\Http\Controllers;

use App\Models\AdminSetting;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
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
            'icon' => '💻',
            'tone' => 'violet',
            'pitch' => 'Build the apps a growing business runs on.',
            'story' => 'You join the engineering team at Nkwen Traders, a business with shops in Bamenda and Bafoussam, and build the tools its staff and customers use.',
            'pathways' => ['Backend (Laravel)', 'Frontend (React)', 'Mobile (Flutter)', 'Full-stack', 'Game development (Unity)'],
            'first_job' => 'Junior Software Developer',
        ],
        'data-science' => [
            'icon' => '📊',
            'tone' => 'sky',
            'pitch' => 'Turn records nobody reads into decisions.',
            'story' => 'You join the analytics team at Nkwen Traders, where years of sales records sit unread, and help managers decide with numbers instead of feelings.',
            'pathways' => ['Data Analytics', 'Machine Learning', 'AI & Automation'],
            'first_job' => 'Junior Data Analyst',
        ],
        'cybersecurity' => [
            'icon' => '🛡️',
            'tone' => 'emerald',
            'pitch' => 'Protect banks, hospitals and mobile wallets.',
            'story' => 'You take a seat on the Watch Floor at Wouri Shield, a security company looking after a bank, a hospital, a mobile wallet and more.',
            'pathways' => ['Defensive / SOC', 'Governance, Risk & Compliance', 'Offensive / AppSec'],
            'first_job' => 'Junior Security Analyst',
        ],
        'cloud-engineering' => [
            'icon' => '☁️',
            'tone' => 'amber',
            'pitch' => 'Keep real systems running in the cloud.',
            'story' => 'You join the Ops Desk at Sanaga Cloud Services, the company that keeps a shop, a bank, a hospital and a mobile wallet running on AWS.',
            'pathways' => ['Cloud Ops & Support', 'DevOps & Platform'],
            'first_job' => 'Cloud Support Associate',
        ],
    ];

    public function index(): View
    {
        $facts = Cache::remember('home:facts:v1', 600, fn () => $this->facts());

        return view('welcome', [
            'tracks' => $facts['tracks'],
            'activityTotal' => $facts['activity_total'],
            'advertTotal' => $facts['advert_total'],
            'org' => [
                'name' => (string) AdminSetting::get('company_name', 'I-NNOVA CMR'),
                'address' => (string) AdminSetting::get('attestation_org_address', 'Bamenda, Cameroon'),
                'email' => (string) AdminSetting::get('attestation_org_email', 'contact@i-nnovacmr.com'),
                'website' => (string) AdminSetting::get('attestation_org_website', ''),
            ],
        ]);
    }

    /** Live counts behind the page: activities per track and real job adverts researched. */
    protected function facts(): array
    {
        $rows = Track::whereIn('slug', array_keys(self::TRACKS))->where('is_active', true)->get()->keyBy('slug');
        $counts = TrackCurriculumActivity::query()
            ->whereIn('track_id', $rows->pluck('id'))
            ->selectRaw('track_id, count(*) as n')
            ->groupBy('track_id')
            ->pluck('n', 'track_id');

        $tracks = [];
        $adverts = 0;
        foreach (self::TRACKS as $slug => $info) {
            $track = $rows->get($slug);
            if (!$track) {
                continue;
            }
            $postings = $this->advertCount($slug);
            $adverts += $postings;
            $tracks[] = $info + [
                'slug' => $slug,
                'name' => $track->name,
                'activities' => (int) ($counts[$track->id] ?? 0),
                'adverts' => $postings,
            ];
        }

        return [
            'tracks' => $tracks,
            'activity_total' => array_sum(array_column($tracks, 'activities')),
            'advert_total' => $adverts,
        ];
    }

    /** How many real job adverts the track's Job Market research is built on. */
    protected function advertCount(string $slug): int
    {
        $file = database_path("data/job-market/{$slug}.json");
        if (!is_file($file)) {
            return 0;
        }
        $data = json_decode((string) file_get_contents($file), true);

        return (int) ($data['summary']['postings'] ?? 0);
    }
}
