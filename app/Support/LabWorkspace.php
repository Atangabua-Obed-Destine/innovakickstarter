<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Where a browser lab's public files live, and what the page needs to load them:
 *   terminal scenarios  public/course-files/<track>/labs/<scenario>.json
 *   SQL datasets        public/course-files/<track>/data/<dataset>/manifest.json (+ one CSV per table)
 *
 * A lab spec (activity "lab", a practice challenge's or a case's "workspace") looks like
 * {"type": "terminal"|"sql", "scenario": "example-ssh-bruteforce", "dataset": "example-incident"}.
 * Public files hold the evidence only; answers are checked on the server (LabAnswer).
 */
class LabWorkspace
{
    public const TYPES = ['terminal', 'sql'];
    protected const NAME = '/^[a-z0-9][a-z0-9-]{0,79}$/';

    public static function scenario(string $track, ?string $name): ?array
    {
        if (!$name || !preg_match(self::NAME, $name) || !preg_match(self::NAME, $track)) {
            return null;
        }
        $rel = "/course-files/{$track}/labs/{$name}.json";
        if (!is_file(public_path(ltrim($rel, '/')))) {
            return null;
        }

        return ['name' => $name, 'url' => $rel];
    }

    /** The dataset manifest with each table's URL, column types and descriptions, or null. */
    public static function dataset(string $track, ?string $name): ?array
    {
        if (!$name || !preg_match(self::NAME, $name) || !preg_match(self::NAME, $track)) {
            return null;
        }
        $dir = "course-files/{$track}/data/{$name}";
        $file = public_path($dir . '/manifest.json');
        if (!is_file($file)) {
            return null;
        }

        return Cache::remember('lab-dataset:' . md5($file) . ':' . filemtime($file), 3600, function () use ($file, $dir, $name) {
            $m = json_decode((string) file_get_contents($file), true);
            if (!is_array($m) || !is_array($m['tables'] ?? null)) {
                return null;
            }
            $tables = $types = $info = [];
            foreach ($m['tables'] as $t) {
                $tname = (string) ($t['name'] ?? '');
                $csv = (string) ($t['file'] ?? '');
                if (!preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $tname) || !preg_match('/^[A-Za-z0-9_.-]+\.csv$/', $csv) || !is_file(public_path("{$dir}/{$csv}"))) {
                    continue;
                }
                $tables[$tname] = "/{$dir}/{$csv}";
                $cols = [];
                foreach ((array) ($t['columns'] ?? []) as $c) {
                    if (!is_array($c) || !isset($c['name'])) {
                        continue;
                    }
                    $type = strtoupper((string) ($c['type'] ?? 'TEXT'));
                    $types[$tname][(string) $c['name']] = in_array($type, ['INTEGER', 'REAL', 'TEXT'], true) ? $type : 'TEXT';
                    $cols[] = ['name' => (string) $c['name'], 'type' => $types[$tname][(string) $c['name']], 'description' => (string) ($c['description'] ?? '')];
                }
                $info[] = ['name' => $tname, 'description' => (string) ($t['description'] ?? ''), 'rows' => isset($t['rows']) ? (int) $t['rows'] : null, 'columns' => $cols];
            }

            return $tables ? [
                'name' => $name,
                'title' => (string) ($m['title'] ?? $name),
                'description' => (string) ($m['description'] ?? ''),
                'tables' => $tables,
                'types' => $types,
                'info' => $info,
            ] : null;
        });
    }

    /** @return array{type: string, terminal: ?array, dataset: ?array}|null */
    public static function resolve(string $track, mixed $spec): ?array
    {
        if (!is_array($spec)) {
            return null;
        }
        $terminal = self::scenario($track, $spec['scenario'] ?? null);
        $dataset = self::dataset($track, $spec['dataset'] ?? null);
        if (!$terminal && !$dataset) {
            return null;
        }
        $type = in_array($spec['type'] ?? null, self::TYPES, true) ? $spec['type'] : ($terminal ? 'terminal' : 'sql');
        if ($type === 'terminal' && !$terminal) {
            $type = 'sql';
        }
        if ($type === 'sql' && !$dataset) {
            $type = 'terminal';
        }

        return ['type' => $type, 'terminal' => $terminal, 'dataset' => $dataset];
    }

    /** Problems with a lab spec in a draft or import file (empty when it is fine). */
    public static function errors(string $track, mixed $spec, string $label): array
    {
        if (!is_array($spec)) {
            return ["{$label}: lab must be an object like {\"type\": \"terminal\", \"scenario\": \"...\"}."];
        }
        $errors = [];
        $type = $spec['type'] ?? null;
        if ($type !== null && !in_array($type, self::TYPES, true)) {
            $errors[] = "{$label}: lab type must be terminal or sql.";
        }
        if (empty($spec['scenario']) && empty($spec['dataset'])) {
            $errors[] = "{$label}: lab needs a scenario (terminal) or a dataset (sql).";
        }
        if (!empty($spec['scenario']) && !self::scenario($track, $spec['scenario'])) {
            $errors[] = "{$label}: lab scenario public/course-files/{$track}/labs/{$spec['scenario']}.json was not found.";
        }
        if (!empty($spec['dataset']) && !self::dataset($track, $spec['dataset'])) {
            $errors[] = "{$label}: lab dataset public/course-files/{$track}/data/{$spec['dataset']}/manifest.json was not found or has no readable tables.";
        }
        if ($type === 'terminal' && empty($spec['scenario'])) {
            $errors[] = "{$label}: a terminal lab needs a scenario.";
        }
        if ($type === 'sql' && empty($spec['dataset'])) {
            $errors[] = "{$label}: a sql lab needs a dataset.";
        }

        return $errors;
    }

    /** Browser storage key for a terminal session (the same on the lesson and the submit page). */
    public static function storageKey(string $owner, string $scenario): string
    {
        return 'iks-term:' . $owner . ':' . $scenario;
    }
}
