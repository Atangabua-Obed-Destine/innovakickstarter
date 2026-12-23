<?php

namespace App\Services;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FoundationArea;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Connects Base Camp (foundations: typing, computer, maths, English, spreadsheets) to the
 * curriculum. Each lesson needs some basic comprehension: this works out which foundation
 * areas a lesson leans on (from its skill tags, its type and the words in its instructions),
 * so the lesson can say "before you start, refresh these" to a fellow whose foundations are
 * not ready yet, and Base Camp can say "needed in Chapter N".
 */
class FoundationLinkService
{
    /** Skill tag => [area => [lesson keys]]. Lesson keys are the Base Camp lessons that help most. */
    public const BY_SKILL = [
        'python' => ['computer' => ['computer-files-and-folders', 'computer-downloads-and-zip'], 'typing' => []],
        'pandas' => ['computer' => ['computer-files-and-folders', 'computer-downloads-and-zip'], 'spreadsheets' => ['spreadsheets-rows-columns-cells'], 'typing' => []],
        'statistics' => ['maths' => ['maths-averages-ratios', 'maths-percentages', 'maths-fractions-decimals-rounding']],
        'cleaning' => ['spreadsheets' => ['spreadsheets-rows-columns-cells', 'spreadsheets-sort-filter-freeze'], 'maths' => ['maths-fractions-decimals-rounding']],
        'visualization' => ['maths' => ['maths-percentages', 'maths-tables-negatives-order']],
        'sql' => ['spreadsheets' => ['spreadsheets-rows-columns-cells', 'spreadsheets-sort-filter-freeze'], 'typing' => []],
        'bi' => ['spreadsheets' => ['spreadsheets-formulas-sum-average', 'spreadsheets-min-max-count', 'spreadsheets-sort-filter-freeze'], 'maths' => ['maths-percentages']],
        'communication' => ['english' => ['english-clear-answers', 'english-professional-messages']],
        // Software Engineering
        'javascript' => ['computer' => ['computer-files-and-folders', 'computer-shortcuts-and-browser'], 'typing' => [], 'maths' => ['maths-percentages']],
        'html_css' => ['computer' => ['computer-files-and-folders', 'computer-shortcuts-and-browser'], 'typing' => []],
        'dom' => ['computer' => ['computer-shortcuts-and-browser'], 'typing' => []],
        'http_apis' => ['english' => ['english-reading-instructions', 'english-instruction-words'], 'computer' => ['computer-shortcuts-and-browser']],
        'git' => ['computer' => ['computer-files-and-folders', 'computer-downloads-and-zip'], 'english' => ['english-professional-messages']],
        'testing' => ['english' => ['english-instruction-words'], 'typing' => []],
        'backend' => ['computer' => ['computer-files-and-folders', 'computer-downloads-and-zip'], 'typing' => []],
        'frontend' => ['computer' => ['computer-files-and-folders'], 'typing' => []],
        'mobile' => ['computer' => ['computer-downloads-and-zip', 'computer-drive-and-safety'], 'typing' => []],
        'security' => ['computer' => ['computer-drive-and-safety']],
        // Cybersecurity
        'networking' => ['computer' => ['computer-shortcuts-and-browser'], 'maths' => ['maths-tables-negatives-order']],
        'network_security' => ['maths' => ['maths-tables-negatives-order'], 'english' => ['english-reading-instructions']],
        'linux' => ['computer' => ['computer-files-and-folders', 'computer-downloads-and-zip'], 'typing' => []],
        'windows_ad' => ['computer' => ['computer-files-and-folders', 'computer-shortcuts-and-browser'], 'spreadsheets' => ['spreadsheets-rows-columns-cells']],
        'security_fundamentals' => ['computer' => ['computer-drive-and-safety'], 'english' => ['english-reading-instructions']],
        'cryptography' => ['computer' => ['computer-drive-and-safety', 'computer-files-and-folders']],
        'iam' => ['computer' => ['computer-drive-and-safety'], 'spreadsheets' => ['spreadsheets-rows-columns-cells', 'spreadsheets-sort-filter-freeze']],
        'email_phishing' => ['english' => ['english-reading-instructions', 'english-professional-messages'], 'computer' => ['computer-shortcuts-and-browser']],
        'endpoint_security' => ['computer' => ['computer-files-and-folders', 'computer-downloads-and-zip']],
        'siem_logs' => ['spreadsheets' => ['spreadsheets-rows-columns-cells', 'spreadsheets-sort-filter-freeze'], 'english' => ['english-instruction-words'], 'typing' => []],
        'incident_response' => ['english' => ['english-clear-answers', 'english-professional-messages', 'english-instruction-words']],
        'threat_intel' => ['english' => ['english-reading-instructions'], 'spreadsheets' => ['spreadsheets-sort-filter-freeze']],
        'fraud' => ['maths' => ['maths-percentages', 'maths-averages-ratios'], 'spreadsheets' => ['spreadsheets-sort-filter-freeze', 'spreadsheets-min-max-count']],
        'vuln_management' => ['spreadsheets' => ['spreadsheets-sort-filter-freeze', 'spreadsheets-min-max-count'], 'maths' => ['maths-fractions-decimals-rounding', 'maths-percentages']],
        'pentest' => ['english' => ['english-reading-instructions'], 'computer' => ['computer-shortcuts-and-browser'], 'typing' => []],
        'web_appsec' => ['computer' => ['computer-shortcuts-and-browser', 'computer-files-and-folders'], 'typing' => []],
        'scripting' => ['computer' => ['computer-files-and-folders', 'computer-downloads-and-zip'], 'typing' => []],
        'cloud_security' => ['computer' => ['computer-drive-and-safety', 'computer-files-and-folders']],
        'grc_risk' => ['spreadsheets' => ['spreadsheets-rows-columns-cells', 'spreadsheets-formulas-sum-average'], 'maths' => ['maths-tables-negatives-order'], 'english' => ['english-clear-answers']],
        'frameworks' => ['english' => ['english-reading-instructions', 'english-instruction-words']],
        'documentation' => ['english' => ['english-clear-answers', 'english-professional-messages'], 'computer' => ['computer-files-and-folders']],
        // Cloud Engineering
        'windows_server' => ['computer' => ['computer-files-and-folders', 'computer-shortcuts-and-browser']],
        'vpc_networking' => ['maths' => ['maths-tables-negatives-order'], 'computer' => ['computer-shortcuts-and-browser']],
        'aws' => ['computer' => ['computer-shortcuts-and-browser', 'computer-drive-and-safety'], 'english' => ['english-reading-instructions']],
        'azure' => ['computer' => ['computer-shortcuts-and-browser', 'computer-drive-and-safety'], 'english' => ['english-reading-instructions']],
        'gcp' => ['computer' => ['computer-shortcuts-and-browser', 'computer-drive-and-safety']],
        'compute' => ['computer' => ['computer-downloads-and-zip'], 'typing' => []],
        'storage_databases' => ['computer' => ['computer-files-and-folders'], 'spreadsheets' => ['spreadsheets-rows-columns-cells']],
        'containers' => ['computer' => ['computer-files-and-folders', 'computer-downloads-and-zip'], 'typing' => []],
        'kubernetes' => ['computer' => ['computer-files-and-folders'], 'typing' => [], 'english' => ['english-instruction-words']],
        'iac_terraform' => ['computer' => ['computer-files-and-folders'], 'typing' => []],
        'config_mgmt' => ['computer' => ['computer-files-and-folders'], 'typing' => []],
        'cicd' => ['computer' => ['computer-files-and-folders'], 'english' => ['english-instruction-words']],
        'monitoring_observability' => ['maths' => ['maths-averages-ratios', 'maths-percentages'], 'spreadsheets' => ['spreadsheets-sort-filter-freeze']],
        'cost_finops' => ['maths' => ['maths-percentages', 'maths-fractions-decimals-rounding'], 'spreadsheets' => ['spreadsheets-formulas-sum-average', 'spreadsheets-sort-filter-freeze']],
        'serverless' => ['computer' => ['computer-files-and-folders'], 'typing' => []],
        'backup_dr' => ['computer' => ['computer-drive-and-safety', 'computer-files-and-folders'], 'maths' => ['maths-tables-negatives-order']],
        'troubleshooting' => ['english' => ['english-reading-instructions', 'english-clear-answers']],
    ];

    /** Words in a lesson => [area, lesson key, why]. */
    public const BY_WORDS = [
        ['/\b(colab|google drive)\b/i', 'computer', 'computer-drive-and-safety', 'you open notebooks in Google Colab and Drive'],
        ['/\b(download|\.zip|unzip|upload)\b/i', 'computer', 'computer-downloads-and-zip', 'you download and upload files'],
        ['/\b(percent(age)?s?|%)/i', 'maths', 'maths-percentages', 'it works with percentages'],
        ['/\b(average|mean|median|ratio)s?\b/i', 'maths', 'maths-averages-ratios', 'it works with averages'],
        ['/\b(round(ed|ing)?|decimals?)\b/i', 'maths', 'maths-fractions-decimals-rounding', 'it rounds numbers and uses decimals'],
        ['/\b(google sheets|spreadsheet|excel|pivot)\b/i', 'spreadsheets', 'spreadsheets-formulas-sum-average', 'it uses a spreadsheet'],
        ['/\b(sort(ed|ing)?|filter(ed|ing)?)\b/i', 'spreadsheets', 'spreadsheets-sort-filter-freeze', 'you sort and filter data'],
        ['/\b(UTC|WAT)\b|\b[Tt]ime ?zones?\b/', 'english', 'english-instruction-words', 'it uses times and time zones (UTC and WAT)'],
    ];

    /** Why an area matters, by skill. */
    private const SKILL_WHY = [
        'python' => ['computer' => 'you save, find and open code files', 'typing' => 'you type code'],
        'pandas' => ['computer' => 'you load data files from folders', 'spreadsheets' => 'a DataFrame is a table of rows and columns', 'typing' => 'you type code'],
        'statistics' => ['maths' => 'statistics is built on averages, percentages and rounding'],
        'cleaning' => ['spreadsheets' => 'you fix rows and columns in a table', 'maths' => 'you round and check numbers'],
        'visualization' => ['maths' => 'charts show percentages and compare numbers'],
        'sql' => ['spreadsheets' => 'SQL tables are rows and columns you sort and filter', 'typing' => 'you type queries'],
        'bi' => ['spreadsheets' => 'dashboards use sums, averages, sorting and filters', 'maths' => 'dashboards show percentages'],
        'communication' => ['english' => 'you explain your work in clear written English'],
        'javascript' => ['computer' => 'you create, save and find code files', 'typing' => 'you type code all day', 'maths' => 'prices, discounts and totals use percentages'],
        'html_css' => ['computer' => 'a website is a folder of files', 'typing' => 'you type a lot of markup'],
        'dom' => ['computer' => 'you use the browser and its developer tools', 'typing' => 'you type code'],
        'http_apis' => ['english' => 'API documentation must be read carefully', 'computer' => 'you test addresses in the browser'],
        'git' => ['computer' => 'Git tracks the files and folders of your project', 'english' => 'commit messages and code reviews are short professional messages'],
        'testing' => ['english' => 'tests are written as precise instructions', 'typing' => 'you type code'],
        'backend' => ['computer' => 'you install tools and work with project folders', 'typing' => 'you type code'],
        'frontend' => ['computer' => 'a React app is a folder of files', 'typing' => 'you type code'],
        'mobile' => ['computer' => 'you download SDKs and install apps safely', 'typing' => 'you type code'],
        'security' => ['computer' => 'safe habits with passwords and accounts'],
        'networking' => ['computer' => 'you work with web addresses and the browser', 'maths' => 'you read tables of addresses, ports and protocols'],
        'network_security' => ['maths' => 'firewall rules are a table read from top to bottom, in order', 'english' => 'every rule and alert must be read carefully, word by word'],
        'linux' => ['computer' => 'Linux is files and folders you reach by typing their paths', 'typing' => 'you type every command in the terminal'],
        'windows_ad' => ['computer' => 'you find your way around Windows: files, folders and shortcuts', 'spreadsheets' => 'Active Directory exports are tables of users and groups'],
        'security_fundamentals' => ['computer' => 'security starts with your own passwords, accounts and saved work', 'english' => 'you read each scenario carefully before you decide'],
        'cryptography' => ['computer' => 'you hash files and learn why passwords must be stored safely'],
        'iam' => ['computer' => 'access starts with passwords and who you share a link with', 'spreadsheets' => 'an access review is a list of accounts you sort, filter and check'],
        'email_phishing' => ['english' => 'phishing hides in the wording, so you read every line carefully', 'computer' => 'you check links in the browser before anyone clicks them'],
        'endpoint_security' => ['computer' => 'malware hides behind file names, extensions and downloads'],
        'siem_logs' => ['spreadsheets' => 'logs are rows and columns you sort and filter', 'english' => 'log times use the 24-hour clock and time zones (UTC and WAT)', 'typing' => 'you type search queries'],
        'incident_response' => ['english' => 'tickets, timelines and escalations are short, precise messages'],
        'threat_intel' => ['english' => 'threat reports must be read carefully', 'spreadsheets' => 'you sort and filter lists of indicators'],
        'fraud' => ['maths' => 'fraud shows up as unusual amounts, averages and percentages', 'spreadsheets' => 'you sort and count transactions to find the odd ones'],
        'vuln_management' => ['spreadsheets' => 'a scan report is a long table you sort, filter and count', 'maths' => 'CVSS scores are decimals and EPSS is a percentage'],
        'pentest' => ['english' => 'the rules of engagement must be read and followed exactly', 'computer' => 'you test web addresses in the browser', 'typing' => 'you type commands all day'],
        'web_appsec' => ['computer' => 'you work in the browser and its developer tools, and a web lab is a folder of files', 'typing' => 'you type requests and code'],
        'scripting' => ['computer' => 'you save, find and run script files', 'typing' => 'you type code'],
        'cloud_security' => ['computer' => 'cloud storage is files and folders shared by link, like Google Drive'],
        'grc_risk' => ['spreadsheets' => 'a risk register is a spreadsheet with formulas', 'maths' => 'risk scores are worked out from a table, in the right order', 'english' => 'findings must be short and clear'],
        'frameworks' => ['english' => 'standards and laws use precise rule words such as "must" and "should"'],
        'documentation' => ['english' => 'reports and tickets are written for someone else to act on', 'computer' => 'evidence files need clear names and the right folder'],
        'windows_server' => ['computer' => 'you find your way around Windows: files, folders, settings and shortcuts'],
        'vpc_networking' => ['maths' => 'route tables and IP ranges are tables read in order', 'computer' => 'you work in the cloud console in the browser'],
        'aws' => ['computer' => 'the AWS console is a website, and safe habits protect the account', 'english' => 'cloud steps must be followed exactly, word by word'],
        'azure' => ['computer' => 'the Azure portal is a website, and safe habits protect the account', 'english' => 'cloud steps must be followed exactly, word by word'],
        'gcp' => ['computer' => 'the Google Cloud console is a website, and safe habits protect the account'],
        'compute' => ['computer' => 'you download keys and tools and keep them safe', 'typing' => 'you type commands to reach servers'],
        'storage_databases' => ['computer' => 'object storage is files and folders (buckets and keys)', 'spreadsheets' => 'database tables are rows and columns'],
        'containers' => ['computer' => 'an image is built from a folder of files', 'typing' => 'you type docker commands'],
        'kubernetes' => ['computer' => 'Kubernetes is driven by files you save and apply', 'typing' => 'you type kubectl commands', 'english' => 'error messages must be read word by word'],
        'iac_terraform' => ['computer' => 'Terraform code is a folder of files', 'typing' => 'you type code'],
        'config_mgmt' => ['computer' => 'playbooks and settings are files in folders', 'typing' => 'you type code'],
        'cicd' => ['computer' => 'a pipeline is a file in your repository', 'english' => 'pipeline steps are precise instructions'],
        'monitoring_observability' => ['maths' => 'dashboards show averages, percentages and limits', 'spreadsheets' => 'you sort and filter metrics and logs'],
        'cost_finops' => ['maths' => 'bills are sums, percentages and rounding in US$ and FCFA', 'spreadsheets' => 'a bill is a table you sum, sort and filter'],
        'serverless' => ['computer' => 'a function is a small code file you upload', 'typing' => 'you type code'],
        'backup_dr' => ['computer' => 'backups are copies of files kept safe somewhere else', 'maths' => 'recovery times and retention are numbers you compare in order'],
        'troubleshooting' => ['english' => 'you read the error carefully and explain the cause clearly'],
    ];

    public function __construct(protected FoundationService $foundations) {}

    /**
     * Which foundation areas an activity leans on.
     *
     * @return array<string, array{lessons: string[], why: string[]}>
     */
    public function needs(TrackCurriculumActivity $activity): array
    {
        $out = [];
        $add = function (string $area, array $lessons, ?string $why) use (&$out) {
            $out[$area] ??= ['lessons' => [], 'why' => []];
            $out[$area]['lessons'] = array_values(array_unique([...$out[$area]['lessons'], ...$lessons]));
            if ($why && !in_array($why, $out[$area]['why'], true)) {
                $out[$area]['why'][] = $why;
            }
        };

        foreach ((array) ($activity->skills ?? []) as $skill) {
            foreach (self::BY_SKILL[$skill] ?? [] as $area => $lessons) {
                $add($area, $lessons, self::SKILL_WHY[$skill][$area] ?? null);
            }
        }
        $type = $activity->type?->value ?? (string) $activity->type;
        if (in_array($type, ['project', 'case_study', 'blog_post'], true)) {
            $add('english', ['english-clear-answers'], 'you explain your results in writing');
        }
        if ($activity->requires_video) {
            $add('english', ['english-clear-answers'], 'you explain your work on video');
        }
        $text = strip_tags((string) $activity->description . "\n" . (string) $activity->instructions);
        foreach (self::BY_WORDS as [$pattern, $area, $lesson, $why]) {
            if (preg_match($pattern, $text)) {
                $add($area, [$lesson], $why);
            }
        }
        if (mb_strlen($text) > 2500) {
            $add('english', ['english-reading-instructions', 'english-instruction-words'], 'the instructions are long and precise');
        }

        return $out;
    }

    /**
     * Foundation areas this lesson needs that the fellow has not made ready yet,
     * with the Base Camp lessons to refresh. Empty when Base Camp is off or all are ready.
     */
    public function forFellow(User $fellow, TrackCurriculumActivity $activity): array
    {
        $needs = $this->needs($activity);
        if (!$needs || FoundationArea::where('is_active', true)->doesntExist()) {
            return [];
        }
        $status = collect($this->foundations->status($fellow))->keyBy('key');
        $order = $status->keys()->flip();

        return collect($needs)
            ->filter(fn ($n, $key) => $status->has($key) && !$status[$key]['ready'])
            ->map(function ($n, $key) use ($status) {
                $s = $status[$key];
                $titles = collect($s['lessons'])->keyBy('key');
                $lessons = $key === 'typing'
                    ? [['title' => 'Typing trainer: 10 minutes a day', 'minutes' => 10, 'done' => false, 'url' => route('typing.index')]]
                    : collect($n['lessons'])->filter(fn ($l) => $titles->has($l))->map(fn ($l) => [
                        'title' => $titles[$l]['title'], 'minutes' => $titles[$l]['minutes'],
                        'done' => in_array($l, $s['lessons_done'], true),
                        'url' => route('base-camp.lesson', [$key, $l]),
                    ])->values()->all();

                return [
                    'key' => $key, 'title' => $s['title'], 'icon' => $s['icon'],
                    'checked' => $s['checked'], 'best' => $s['best'], 'target' => $s['target'],
                    'why' => $n['why'], 'lessons' => $lessons,
                ];
            })
            ->sortBy(fn ($a) => $order[$a['key']] ?? 99)
            ->values()->all();
    }

    /**
     * For Base Camp: area key => the next lesson (not yet completed) in the fellow's track that needs it.
     *
     * @return array<string, array{chapter: int, title: string, id: string}>
     */
    public function upcoming(User $fellow, Track $track): array
    {
        $map = Cache::remember("foundation-needs:{$track->id}:" . TrackCurriculumActivity::where('track_id', $track->id)->max('updated_at'), now()->addDay(), function () use ($track) {
            $all = $track->milestones()->where('is_active', true)->orderBy('sequence_order')->get();
            $pathways = app(PathwayService::class);
            $chapters = $all->mapWithKeys(fn ($m, $i) => [$m->id => ($pathways->hasPathways($track) ? $pathways->chapterNumber($m, $all) : $i + 1) - 1]);

            return TrackCurriculumActivity::where('track_id', $track->id)->where('is_active', true)->where('type', '!=', 'mock_interview')->orderBy('sequence_order')->get()
                ->map(fn ($a) => ['id' => $a->id, 'title' => $a->title, 'chapter' => (int) ($chapters[$a->milestone_id] ?? -1) + 1, 'areas' => array_keys($this->needs($a))])
                ->filter(fn ($a) => $a['chapter'] > 0)->values()->all();
        });

        $done = FellowCurriculumProgress::where('fellow_id', $fellow->id)->where('status', CurriculumStatus::COMPLETED->value)->pluck('curriculum_activity_id')->flip();
        $out = [];
        foreach ($map as $a) {
            if (isset($done[$a['id']])) {
                continue;
            }
            foreach ($a['areas'] as $area) {
                $out[$area] ??= ['chapter' => $a['chapter'], 'title' => $a['title'], 'id' => $a['id']];
            }
        }

        return $out;
    }
}
