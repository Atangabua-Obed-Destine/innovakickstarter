<?php

namespace App\Support;

use App\Models\DetectiveCase;
use App\Models\PracticeChallenge;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * The desk of the Practice Lab: what a challenge or a weekly case puts in front of the fellow (a terminal, SQL
 * tables, Python, JavaScript, the IAM simulator), the names of its tabs, and its tables with their columns.
 * Everything here is public evidence; answers are only ever checked on the server.
 *
 * Drawn by portal/parts/desk.blade.php and run by resources/js/portal/practice.js.
 */
class PracticeDesk
{
    public const TABS = ['terminal' => 'Terminal', 'iam' => 'IAM simulator', 'sql' => 'SQL', 'python' => 'Python', 'javascript' => 'JavaScript'];

    /** The desk of one challenge; null for a question that needs none. */
    public static function challenge(PracticeChallenge $c, User $fellow): ?array
    {
        $setup = (array) ($c->track->experience['practice'] ?? []);
        $base = ['keep' => "iks-practice-{$fellow->id}-{$c->id}", 'ordered' => (bool) $c->ordered, 'setup' => (string) $c->setup, 'pandas' => (bool) $c->needs_pandas];

        if (in_array($c->kind, ['sql', 'python', 'javascript'], true)) {
            $tables = $c->kind === 'sql' ? (array) ($setup['sql_tables'] ?? []) : [];

            return self::desk([$c->kind], self::tables($tables), null, $base + ['tables' => $tables, 'files' => $c->kind === 'python' ? (array) ($setup['python_files'] ?? []) : [], 'start' => [$c->kind => (string) $c->starter_code]]);
        }

        return self::lab(LabWorkspace::resolve((string) $c->track->slug, $c->workspace), $base, "{$fellow->id}:practice:{$c->id}");
    }

    /** The desk of a weekly case: the lab logs of the case, or the data of the fellow's track. */
    public static function case(DetectiveCase $case, User $fellow): array
    {
        $base = ['keep' => "iks-case-{$fellow->id}-{$case->id}", 'ordered' => true, 'setup' => '', 'pandas' => true, 'free' => true];
        $lab = self::lab(LabWorkspace::resolve((string) $case->track->slug, $case->workspace), $base, "{$fellow->id}:case:{$case->id}");
        if ($lab) {
            return $lab;
        }
        $setup = (array) ($case->track->experience['practice'] ?? []);
        $tables = (array) ($setup['sql_tables'] ?? []);
        $files = (array) ($setup['python_files'] ?? []);
        $languages = (array) ($setup['languages'] ?? ['sql', 'python']);
        // Software cases are often about code ("run it in the JS sandbox"): JavaScript comes first when the case says so.
        $code = in_array('web', $languages, true);
        $tabs = array_filter(['javascript' => $code, 'sql' => (bool) $tables, 'python' => in_array('python', $languages, true)]);
        $first = $code && (!$tables || preg_match('/\bJS\b|JavaScript|\bfetch\b|\bAPI:/', $case->data_note . $case->story)) ? 'javascript' : array_key_first($tabs);

        return self::desk(array_keys($tabs), self::tables($tables), null, $base + ['tables' => $tables, 'files' => $files, 'start' => [
            'javascript' => "const res = await fetch('" . Portals::link(Portals::SITE, '/api/course/nkwen/products') . "');\nconst data = await res.json();\nconsole.log(data.count, 'products');\nconsole.log(data.products[0]);",
            'sql' => self::look(array_key_first($tables)),
            'python' => $files ? "import pandas as pd\n\ndata = pd.read_csv(\"" . array_key_first($files) . "\")\nprint(data.head())" : 'print("Start here")',
        ]], $first);
    }

    protected static function lab(?array $lab, array $base, string $place): ?array
    {
        if (!$lab) {
            return null;
        }
        $own = fn ($file) => $file ? ['scenarioUrl' => url($file['url']), 'storageKey' => LabWorkspace::storageKey($place, $file['name'])] : null;
        $data = $lab['dataset'];
        $tabs = array_keys(array_filter(['terminal' => $lab['terminal'], 'iam' => $lab['iam'], 'sql' => $data]));

        return self::desk($tabs, $data['info'] ?? [], $data ? ['title' => $data['title'], 'note' => $data['description']] : null, $base + [
            'terminal' => $own($lab['terminal']), 'iam' => $own($lab['iam']), 'tables' => $data['tables'] ?? [], 'types' => $data['types'] ?? [], 'start' => ['sql' => self::look(array_key_first($data['tables'] ?? []))],
        ], $lab['type']);
    }

    protected static function desk(array $tabs, array $info, ?array $about, array $cfg, ?string $tab = null): array
    {
        return ['tabs' => array_intersect_key(self::TABS, array_flip($tabs)), 'info' => $info, 'about' => $about, 'cfg' => [
            'tables' => array_map(fn ($u) => url($u), $cfg['tables'] ?? []), 'files' => array_map(fn ($u) => url($u), $cfg['files'] ?? []),
        ] + $cfg + [
            'tab' => $tab ?? $tabs[0], 'canon' => ['python' => asset('course-files/practice/practice_canon.py'), 'javascript' => asset('course-files/practice/practice_canon.js')],
        ]];
    }

    /** The first query of an investigation: look before you ask. */
    protected static function look(?string $table): string
    {
        return $table ? "SELECT *\nFROM {$table}\nLIMIT 20;" : '';
    }

    /**
     * Names, columns and number of rows of the track's own tables, read from their public CSV files.
     *
     * @param array<string, string> $tables name => /course-files/….csv
     */
    public static function tables(array $tables): array
    {
        return collect($tables)->map(function ($url, $name) {
            $file = public_path(ltrim((string) parse_url($url, PHP_URL_PATH), '/'));
            if (!str_starts_with($url, '/course-files/') || str_contains($url, '..') || !is_file($file)) {
                return ['name' => $name, 'description' => '', 'rows' => null, 'columns' => []];
            }

            return Cache::remember('desk-table:' . md5($file) . ':' . filemtime($file), 86400, function () use ($file, $name) {
                $in = fopen($file, 'r');
                $head = fgetcsv($in, null, ',', '"', '') ?: [];
                $first = fgetcsv($in, null, ',', '"', '') ?: [];
                $rows = $first ? 1 : 0;
                while (fgetcsv($in, null, ',', '"', '') !== false) {
                    $rows++;
                }
                fclose($in);

                return ['name' => $name, 'description' => '', 'rows' => $rows, 'columns' => collect($head)->map(fn ($h, $i) => ['name' => trim($h, "\u{FEFF} "), 'type' => '', 'description' => isset($first[$i]) && $first[$i] !== '' ? 'for example ' . mb_strimwidth($first[$i], 0, 40, '…') : ''])->all()];
            });
        })->values()->all();
    }
}
