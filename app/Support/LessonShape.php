<?php

namespace App\Support;

use App\Enums\CurriculumStatus as S;
use App\Models\FellowCurriculumProgress;
use App\Models\TrackCurriculumActivity;
use Illuminate\Support\Str;

/**
 * How a lesson is worked on, because the tracks do not work the same way: code that goes to GitHub (Software),
 * a notebook in Google Colab (Data), a lab on the page whose answers are checked at once and a report (Cyber),
 * a lab or a cloud account that has to be cleaned up afterwards (Cloud), a post, an interview.
 *
 * Everything is read from the lesson itself (its lab, its starter files, what it asks to send), so a new
 * lesson or track fits without extra settings.
 */
class LessonShape
{
    /** kind => icon in the portal's set, short name, what the main work is called on the way through the lesson */
    protected const KINDS = [
        'interview' => ['talk', 'Interview', 'Prepare'],
        'post' => ['send', 'Post', 'Write it'],
        'unity' => ['play', 'Unity project', 'Build it in Unity'],
        'terminal' => ['terminal', 'Terminal lab', 'Work in the lab'],
        'sql' => ['data', 'Log lab', 'Search the logs'],
        'iam' => ['lock', 'Access lab', 'Work in the lab'],
        'notebook' => ['notebook', 'Notebook', 'Work in the notebook'],
        'code' => ['code', 'Code', 'Build it'],
        'project' => ['folder', 'Project', 'Build it'],
        'cloud' => ['cloud', 'Cloud project', 'Build it'],
        'tables' => ['data', 'Data lab', 'Work in the lab'],
        'exercise' => ['flask', 'Exercise', 'Do the steps'],
        'talk' => ['mic', 'Presentation', 'Prepare it'],
        'write' => ['pencil', 'Reading and writing', 'Do the steps'],
    ];

    /** @return array{kind: string, icon: string, name: string} cheap: used for every lesson in a list */
    public static function kind(TrackCurriculumActivity $a): array
    {
        $key = self::key($a);

        return ['kind' => $key, 'icon' => self::KINDS[$key][0], 'name' => self::KINDS[$key][1]];
    }

    protected static function key(TrackCurriculumActivity $a): string
    {
        $asks = (array) $a->evidence_requirements;
        $git = (bool) array_intersect($asks, ['github_repo', 'github_commit']);
        $lab = is_array($a->lab) ? ($a->lab['type'] ?? null) : null;
        $tone = Portal::tone($a->track?->name);
        $text = (string) $a->instructions;

        return match (true) {
            $a->type?->value === 'mock_interview' => 'interview',
            ($a->build_check['kind'] ?? null) === 'unity' => 'unity',
            $lab === 'sql' => $tone === 'tone-cy' ? 'sql' : 'tables',
            in_array($lab, ['terminal', 'iam'], true) => $lab,
            in_array('social_post', $asks, true) && !$git => 'post',
            self::notebook($a) !== null => 'notebook',
            in_array('presentation', $asks, true) && !$git => 'talk',
            $git && $tone === 'tone-se' => preg_match('/\bUnity\b/', $text) && !preg_match('/\b(Flutter|Laravel|React)\b/', $text) ? 'unity' : 'code',
            $git && $tone === 'tone-ds' && stripos($text, '.ipynb') !== false => 'notebook',
            $git => $tone === 'tone-cl' ? 'cloud' : 'project',
            $tone === 'tone-cl' && in_array('screenshot', $asks, true) && self::onAws($a) => 'cloud',
            (bool) array_intersect($asks, ['url', 'screenshot']) => 'exercise',
            default => 'write',
        };
    }

    /** Can this lesson be done in the fellow's own AWS account (where forgotten things cost money)? */
    public static function onAws(TrackCurriculumActivity $a): bool
    {
        return (bool) preg_match('/\baws path\b|no aws account|your own (free plan )?aws account/i', (string) $a->instructions);
    }

    /** The lesson's starter notebook: a Colab link when there is one. */
    public static function notebook(TrackCurriculumActivity $a): ?string
    {
        foreach ((array) $a->resources as $r) {
            $url = is_array($r) ? (string) ($r['content'] ?? '') : (string) $r;
            if (str_starts_with($url, 'https://colab.research.google.com/') || str_ends_with((string) parse_url($url, PHP_URL_PATH), '.ipynb')) {
                return $url;
            }
        }

        return null;
    }

    /** Where the work happens, in a few words that fit after "You work". */
    public static function where(TrackCurriculumActivity $a): string
    {
        $notebook = self::notebook($a);

        return match (self::key($a)) {
            'interview' => in_array($a->interview_config['mode'] ?? '', ['human', 'peer'], true) ? 'with a person from the team' : 'in the interview room here',
            'post' => 'on LinkedIn or another place of your own',
            'unity' => 'in Unity, then on GitHub',
            'terminal' => 'in the Linux terminal inside the lesson',
            'sql' => 'in the log tables inside the lesson',
            'tables' => 'in the data tables inside the lesson',
            'iam' => 'in the access simulator inside the lesson',
            'notebook' => $notebook && str_contains($notebook, 'colab.') ? 'in a notebook in Google Colab' : 'in a notebook, then on GitHub',
            'cloud' => self::onAws($a) ? 'on your computer or in your AWS account' : 'on your computer, then on GitHub',
            'project' => 'on your computer, then on GitHub',
            'exercise' => 'with the tools named in the steps, then here',
            'code' => 'in your code editor, then on GitHub',
            'talk' => 'with your slides',
            default => self::phoneIsEnough($a) ? 'here, in your own words' : 'on your computer, then here in your own words',
        };
    }

    /** What the fellow needs to have ready. */
    public static function needs(TrackCurriculumActivity $a): string
    {
        return match (true) {
            self::key($a) === 'interview' => 'A quiet place and a microphone',
            self::phoneIsEnough($a) => 'A phone is enough',
            in_array(self::key($a), ['terminal', 'sql', 'tables', 'iam'], true) => 'A computer. Nothing to install',
            default => 'A computer',
        };
    }

    /** Is a phone enough? Said only when it is clear from what the lesson asks for. */
    public static function phoneIsEnough(TrackCurriculumActivity $a): bool
    {
        $kind = self::key($a);

        return $kind === 'post'
            || ($kind === 'write' && !in_array('file_upload', (array) $a->evidence_requirements, true)
                && !preg_match('/notebook|colab|terminal|vs code|install|docker|power bi|excel|spreadsheet|google sheets|virtualbox|download/i', (string) $a->instructions));
    }

    /** What the fellow hands in, in plain words. @return string[] */
    public static function sends(TrackCurriculumActivity $a): array
    {
        $kind = self::key($a);
        $says = [
            'github_repo' => 'The link to your GitHub repository', 'github_commit' => 'The link to your commit or pull request',
            'url' => $kind === 'notebook' ? 'The link to your notebook' : 'A link', 'file_upload' => 'A file (PDF or document)', 'screenshot' => 'A screenshot', 'text' => 'Your written answer',
            'social_post' => 'The link to your post', 'presentation' => 'Your slides', 'video' => 'A video link', 'interview_session' => null,
        ];

        return array_values(array_unique(array_filter([
            ...array_map(fn ($e) => $says[$e] ?? null, (array) $a->evidence_requirements), $a->requires_video ? 'Your Show & Tell video' : null,
        ])));
    }

    /**
     * The way through this lesson as a few stages, and which one the fellow is at. A stage is only shown when it can
     * be measured or always happens, so the strip never claims more than is known.
     *
     * @return array<int, array{key: string, name: string, state: string, note: ?string, to: ?string, keys: string[], asks: int}> state: done | now | next | back;
     *         keys: the steps this stage is made of, asks: its lab questions (so the page can move on while the fellow works)
     */
    public static function way(TrackCurriculumActivity $a, ?FellowCurriculumProgress $p): array
    {
        $status = $p?->status;
        $started = $p && !in_array($status, [S::LOCKED, S::AVAILABLE], true);
        $sent = in_array($status, [S::SUBMITTED, S::PEER_REVIEW, S::UNDER_REVIEW, S::COMPLETED], true);
        $key = self::key($a);
        $stage = fn (string $k, string $name, bool $done, ?string $note = null, ?string $to = null, array $keys = [], int $asks = 0) => ['key' => $k, 'name' => $name, 'done' => $done || $sent, 'note' => $note, 'to' => $to, 'keys' => $keys, 'asks' => $asks];

        if ($key === 'interview') {
            $list = [$stage('start', 'Prepare', $started, null, '#steps'), $stage('interview', 'Interview', false, null, '#status'), ['key' => 'result', 'name' => 'Result', 'done' => $status === S::COMPLETED, 'note' => null, 'to' => null, 'keys' => [], 'asks' => 0]];
        } else {
            $ticked = array_flip((array) $p?->checked_steps);
            $parts = self::parts($a);
            $n = fn (array $keys) => count(array_filter($keys, fn ($k) => isset($ticked[$k])));
            $list = [$stage('start', 'Read and start', $started, null, '#steps')];
            if ($parts['work']) {
                $done = $n($parts['work']);
                $list[] = $stage('work', self::KINDS[$key][2], $done === count($parts['work']), $started ? $done . ' of ' . count($parts['work']) : count($parts['work']) . ' steps', '#steps', $parts['work']);
            }
            $asks = count((array) ($a->lab_checks['checks'] ?? []));
            if ($asks) {
                $found = collect((array) ($p?->evidence['lab']['checks'] ?? []))->where('found', true)->count();
                $list[] = $stage('answers', 'Find the answers', $found >= $asks, "{$found} of {$asks}", '#lab-questions', [], $asks);
            }
            if ($parts['save']) {
                $list[] = $stage('save', $key === 'post' ? 'Publish it' : 'Save to GitHub', isset($ticked[$parts['save']]), null, '#step-' . str_replace(':', '-', $parts['save']), [$parts['save']]);
            }
            if ($parts['clean']) {
                $list[] = $stage('clean', 'Clean up', $n($parts['clean']) === count($parts['clean']), 'So nothing keeps running', '#step-' . str_replace(':', '-', $parts['clean'][0]), $parts['clean']);
            }
            $list[] = $stage('send', 'Check and send', false, null, '#submit');
            $list[] = ['key' => 'review', 'name' => 'Review', 'done' => $status === S::COMPLETED, 'note' => null, 'to' => '#status', 'keys' => [], 'asks' => 0];
        }

        $now = false;
        foreach ($list as &$s) {
            $s['state'] = $s['done'] ? 'done' : ($now ? 'next' : 'now');
            $now = $now || !$s['done'];
            unset($s['done']);
        }
        unset($s);
        if ($status === S::REJECTED) {
            // Sent once already: what is left is to fix it and send it again.
            foreach ($list as $i => $s) {
                $list[$i]['state'] = match ($s['key']) { 'review' => 'back', 'send', 'interview' => 'now', 'result' => 'back', default => 'done' };
                $list[$i]['name'] = $s['key'] === 'send' ? 'Fix and send again' : ($s['key'] === 'review' ? 'Came back' : $s['name']);
            }
        }

        return $list;
    }

    /**
     * The lesson's steps by what they are for: the work, the step that saves it to GitHub (or publishes it), the clean-up.
     *
     * @return array{work: string[], save: ?string, clean: string[]} step keys
     */
    public static function parts(TrackCurriculumActivity $a): array
    {
        $work = $clean = [];
        $save = null;
        $kind = self::key($a);
        $git = (bool) array_intersect((array) $a->evidence_requirements, ['github_repo', 'github_commit']);
        foreach (LessonSteps::parse($a->instructions) ?? [] as $s) {
            if ($s['kind'] === 'text') {
                continue;
            }
            $title = Str::lower((string) $s['title']);
            if (preg_match('/^clean.?up/', $title)) {
                array_push($clean, ...array_column($s['items'], 'key'));
                continue;
            }
            if ($s['kind'] !== 'steps' || preg_match('/submit|self.?check/', $title)) {
                continue;
            }
            if ($git && str_contains($title, 'github')) {
                $save = array_key_last($s['items']) !== null ? end($s['items'])['key'] : $save;
                continue;
            }
            foreach ($s['items'] as $item) {
                $text = ltrim($item['plain'], "* \t");
                if (preg_match('/^(clean.?up\b|stop and clean|delete everything|terminate and|destroy\b)/i', $text)) {
                    $clean[] = $item['key'];
                    continue;
                }
                $work[] = $item['key'];
                if ($git && preg_match('/\b(commit|push|pull request|save (it|your (work|notebook)) (to|in|on) github|save a copy in github)\b/i', $text)) {
                    $save = $item['key'];
                } elseif ($kind === 'post' && preg_match('/^(publish|post)\b/i', $text)) {
                    $save = $item['key'];
                }
            }
        }

        return ['work' => $work, 'save' => $save, 'clean' => $clean];
    }
}
