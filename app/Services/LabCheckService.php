<?php

namespace App\Services;

use App\Models\FellowCurriculumProgress;
use App\Models\TrackCurriculumActivity;
use App\Support\LabAnswer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lab questions on an activity ("What IP did the attacker use?", "Submit the flag IKS{...}").
 *
 * Stored on the activity (lab_checks, hidden from serialisation):
 *   {"salt": "<per-activity random>", "checks": [{"key", "label", "prompt", "normalize", "points", "answer_hashes": [...]}]}
 * Stored on the fellow's progress while they work (evidence.lab):
 *   {"checks": {"<key>": {"attempts", "found", "found_at", "first_try_at", "last_try_at"}}, "terminal_history": [...]}
 * The endpoint only ever says found / not yet: no closeness hints, no answers sent to the page.
 */
class LabCheckService
{
    public const MAX_ANSWER = 300;
    public const MAX_HISTORY = 1000;

    // ------------------------------------------------------------------ import

    /** Problems with the draft's lab_checks (plain answers are expected: the importer hashes them). */
    public static function errors(mixed $checks, string $label): array
    {
        if (!is_array($checks) || !array_is_list($checks)) {
            return ["{$label}: lab_checks must be a list."];
        }
        $errors = [];
        $keys = [];
        foreach ($checks as $i => $c) {
            $l = "{$label} lab check " . ($c['key'] ?? '#' . ($i + 1));
            if (!is_array($c)) {
                $errors[] = "{$l}: must be an object.";
                continue;
            }
            $key = (string) ($c['key'] ?? '');
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $key)) {
                $errors[] = "{$l}: key must be lowercase letters, digits, - or _ (max 40).";
            }
            if (in_array($key, $keys, true)) {
                $errors[] = "{$l}: duplicate key.";
            }
            $keys[] = $key;
            if (blank($c['prompt'] ?? null)) {
                $errors[] = "{$l}: prompt is missing.";
            }
            if (isset($c['answer_hash']) || isset($c['answer_hashes'])) {
                $errors[] = "{$l}: give the plain answer in \"answer\" (in the private draft); the importer hashes it.";
            }
            $answers = is_array($c['answer'] ?? null) ? $c['answer'] : [$c['answer'] ?? null];
            if (!$answers || collect($answers)->contains(fn ($a) => !is_scalar($a) || trim((string) $a) === '')) {
                $errors[] = "{$l}: answer is missing (a string, or a list of accepted answers).";
            }
            $mode = $c['normalize'] ?? 'exact';
            if (!in_array($mode, LabAnswer::MODES, true)) {
                $errors[] = "{$l}: normalize must be one of " . implode(', ', LabAnswer::MODES) . '.';
            } elseif ($mode === 'number') {
                foreach ($answers as $a) {
                    if (is_scalar($a) && !is_numeric(str_replace([' ', ','], '', (string) $a))) {
                        $errors[] = "{$l}: answer {$a} is not a number.";
                    }
                }
            }
            if (isset($c['points']) && (!is_numeric($c['points']) || $c['points'] < 0 || $c['points'] > 1000)) {
                $errors[] = "{$l}: points must be a number from 0 to 1000.";
            }
        }

        return $errors;
    }

    /** Hash the draft's plain answers. Keeps the activity's salt when it already has one. */
    public static function build(array $checks, ?array $existing): ?array
    {
        if (!$checks) {
            return null;
        }
        $salt = is_string($existing['salt'] ?? null) && strlen($existing['salt']) >= 16 ? $existing['salt'] : Str::random(32);

        return [
            'salt' => $salt,
            'checks' => array_map(function ($c) use ($salt) {
                $mode = $c['normalize'] ?? 'exact';
                $answers = is_array($c['answer']) ? $c['answer'] : [$c['answer']];

                return [
                    'key' => (string) $c['key'],
                    'label' => (string) ($c['label'] ?? ''),
                    'prompt' => (string) $c['prompt'],
                    'normalize' => $mode,
                    'points' => isset($c['points']) ? (int) $c['points'] : null,
                    'answer_hashes' => array_values(array_unique(array_map(fn ($a) => LabAnswer::hash(LabAnswer::normalize((string) $a, $mode), $salt), $answers))),
                ];
            }, array_values($checks)),
        ];
    }

    // ------------------------------------------------------------------ reading

    /** The questions as the page may see them (no hashes, no salt). */
    public function questions(TrackCurriculumActivity $activity): array
    {
        return array_map(fn ($c) => [
            'key' => $c['key'], 'label' => $c['label'] ?: null, 'prompt' => $c['prompt'], 'points' => $c['points'] ?? null, 'normalize' => $c['normalize'] ?? 'exact',
        ], (array) ($activity->lab_checks['checks'] ?? []));
    }

    /** Per question: what the fellow has found so far. */
    public function state(?FellowCurriculumProgress $progress, TrackCurriculumActivity $activity): array
    {
        $mine = (array) ($progress?->evidence['lab']['checks'] ?? []);

        return array_map(fn ($q) => $q + [
            'found' => !empty($mine[$q['key']]['found']),
            'found_at' => $mine[$q['key']]['found_at'] ?? null,
            'attempts' => (int) ($mine[$q['key']]['attempts'] ?? 0),
        ], $this->questions($activity));
    }

    /** found / total / points for a stored evidence.lab (also used on review pages after submission). */
    public function summary(TrackCurriculumActivity $activity, ?array $lab): array
    {
        $mine = (array) ($lab['checks'] ?? []);
        $rows = [];
        foreach ($this->questions($activity) as $q) {
            $c = $mine[$q['key']] ?? [];
            $rows[] = ['key' => $q['key'], 'label' => $q['label'] ?: Str::limit(strip_tags($q['prompt']), 80), 'points' => $q['points'],
                'found' => !empty($c['found']), 'found_at' => $c['found_at'] ?? null, 'attempts' => (int) ($c['attempts'] ?? 0)];
        }
        $found = collect($rows)->where('found', true);

        return [
            'rows' => $rows,
            'found' => $found->count(),
            'total' => count($rows),
            'points' => $found->sum(fn ($r) => (int) $r['points']),
            'points_total' => collect($rows)->sum(fn ($r) => (int) $r['points']),
            'attempts' => collect($rows)->sum('attempts'),
            'terminal_history' => array_values(array_map('strval', (array) ($lab['terminal_history'] ?? []))),
        ];
    }

    public function allFound(FellowCurriculumProgress $progress): bool
    {
        $activity = $progress->curriculumActivity;
        $s = $this->summary($activity, $progress->evidence['lab'] ?? null);

        return $s['found'] === $s['total'];
    }

    // ------------------------------------------------------------------ answering

    /** @return array{found: bool, already: bool, attempts: int, found_count: int, total: int} */
    public function answer(FellowCurriculumProgress $progress, string $key, string $answer): array
    {
        $activity = $progress->curriculumActivity;
        $check = collect($activity->lab_checks['checks'] ?? [])->firstWhere('key', $key);
        abort_unless($check, 404, 'This lab question does not exist.');
        $salt = (string) ($activity->lab_checks['salt'] ?? '');

        return DB::transaction(function () use ($progress, $activity, $check, $key, $answer, $salt) {
            $row = FellowCurriculumProgress::whereKey($progress->getKey())->lockForUpdate()->first();
            $evidence = (array) $row->evidence;
            $lab = (array) ($evidence['lab'] ?? []);
            $c = (array) ($lab['checks'][$key] ?? []) + ['attempts' => 0, 'found' => false];
            $already = !empty($c['found']);
            $found = $already;
            if (!$already) {
                $now = now()->toIso8601String();
                $c['attempts']++;
                $c['first_try_at'] ??= $now;
                $c['last_try_at'] = $now;
                $found = LabAnswer::matches($answer, (string) ($check['normalize'] ?? 'exact'), (array) ($check['answer_hashes'] ?? []), $salt);
                if ($found) {
                    $c['found'] = true;
                    $c['found_at'] = $now;
                }
                $lab['checks'][$key] = $c;
                $evidence['lab'] = $lab;
                $row->forceFill(['evidence' => $evidence])->save();
            }
            $summary = $this->summary($activity, $lab);

            return ['found' => $found, 'already' => $already, 'attempts' => (int) $c['attempts'], 'found_count' => $summary['found'], 'total' => $summary['total']];
        });
    }

    /** Clean a terminal history the browser sent (commands only, capped). */
    public static function cleanHistory(mixed $raw): array
    {
        $list = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        foreach (array_slice(array_values($list), -self::MAX_HISTORY) as $cmd) {
            if (is_scalar($cmd) && trim((string) $cmd) !== '') {
                $out[] = mb_substr(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', (string) $cmd) ?? '', 0, 500);
            }
        }

        return $out;
    }
}
