<?php

namespace App\Console\Commands;

use App\Models\KickstartAttempt;
use App\Models\KickstartInput;
use App\Models\KickstartProblem;
use App\Models\KickstartRound;
use App\Models\KickstartTestSet;
use App\Models\Track;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Load a Kickstart Round from a private package folder (never from the public repo):
 *
 *   round.json                 slug, track, number, title, intro, starts_at (ISO with offset), duration_minutes,
 *                              rookie_max_chapter, problems[letter, title, statement, sample_input, sample_output,
 *                              input_extension, analysis, sets[kind, points, minutes, tolerance]]
 *   inputs/<letter>/<kind>/NNN.in  and  NNN.out   one pair per variant
 *   solutions/<letter>.<ext>   optional reference solution (admins see it; fellows after the round)
 *   "warmup": true             in round.json: an always-open practice round, never ranked
 *
 * The date and length are taken from round.json only when the round is created: after that the
 * admin sets them on the round's page, and a re-import keeps them.
 * Inputs are copied into private storage; expected outputs are stored encrypted. A new round is
 * imported as a draft: an admin publishes it from the Rounds page. Inputs of a round that already
 * has ranked attempts are never replaced.
 */
class ImportKickstartRound extends Command
{
    protected $signature = 'kickstart:import {dir} {--dry-run}';

    protected $description = 'Import a Kickstart Round (problems, inputs, expected outputs) from a private package folder';

    public function handle(): int
    {
        $dir = rtrim($this->argument('dir'), '/\\');
        $data = json_decode((string) @file_get_contents($dir . '/round.json'), true);
        if (!is_array($data)) {
            $this->error('No readable round.json in ' . $dir);

            return self::FAILURE;
        }

        $errors = [];
        $track = Track::where('slug', $data['track'] ?? '')->first();
        foreach (['slug', 'title', 'starts_at'] as $k) {
            if (empty($data[$k])) {
                $errors[] = "round.json: missing {$k}";
            }
        }
        if (!$track) {
            $errors[] = 'round.json: unknown track "' . ($data['track'] ?? '') . '"';
        }
        $problems = $data['problems'] ?? [];
        if (!is_array($problems) || !$problems) {
            $errors[] = 'round.json: no problems';
        }

        $plan = [];
        foreach ((array) $problems as $i => $p) {
            $letter = $p['letter'] ?? null;
            if (!$letter || empty($p['title']) || empty($p['statement'])) {
                $errors[] = "problem #{$i}: needs letter, title and statement";
                continue;
            }
            foreach ($p['sets'] ?? [] as $set) {
                $kind = $set['kind'] ?? '';
                if (!in_array($kind, ['small', 'large'], true) || empty($set['points']) || empty($set['minutes'])) {
                    $errors[] = "{$letter}: each set needs kind small|large, points and minutes";
                    continue;
                }
                $files = glob("{$dir}/inputs/{$letter}/{$kind}/*.in") ?: [];
                if (!$files) {
                    $errors[] = "{$letter} {$kind}: no input files in inputs/{$letter}/{$kind}/";
                }
                foreach ($files as $f) {
                    if (!is_file(substr($f, 0, -3) . '.out')) {
                        $errors[] = "{$letter} {$kind}: " . basename($f) . ' has no .out';
                    }
                }
                $plan[] = [$letter, $kind, count($files), array_sum(array_map('filesize', $files))];
            }
        }

        if ($errors) {
            foreach ($errors as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $this->table(['Problem', 'Set', 'Variants', 'Bytes'], $plan);
        $existing = KickstartRound::where('slug', $data['slug'])->first();
        $locked = $existing && KickstartAttempt::whereIn('entry_id', $existing->entries()->select('id'))->where('is_practice', false)->exists();
        if ($locked) {
            $this->warn('This round already has ranked attempts: texts are updated, inputs and points are kept.');
        }
        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing saved. ' . ($existing ? 'Would update' : 'Would create') . " {$data['slug']}.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($data, $track, $dir, $existing, $locked) {
            $round = $existing ?? new KickstartRound(['slug' => $data['slug']]);
            $round->fill([
                'track_id' => $track->id,
                'is_warmup' => (bool) ($data['warmup'] ?? false),
                'number' => (int) ($data['number'] ?? 1),
                'title' => $data['title'],
                'intro' => $data['intro'] ?? null,
            ]);
            if (!$existing) {
                $round->fill([
                    'starts_at' => Carbon::parse($data['starts_at'])->utc(),
                    'duration_minutes' => (int) ($data['duration_minutes'] ?? 180),
                    'rookie_max_chapter' => (int) ($data['rookie_max_chapter'] ?? 5),
                ]);
            }
            $round->save();

            foreach ($data['problems'] as $sort => $p) {
                $problem = KickstartProblem::updateOrCreate(['round_id' => $round->id, 'letter' => $p['letter']], [
                    'title' => $p['title'], 'statement' => $p['statement'], 'sample_input' => $p['sample_input'] ?? null,
                    'sample_output' => $p['sample_output'] ?? null, 'input_extension' => $p['input_extension'] ?? 'txt',
                    'analysis' => $p['analysis'] ?? null, 'sort' => $sort,
                ] + $this->solution($dir, $p['letter']));
                if ($locked) {
                    continue;
                }
                foreach ($p['sets'] as $s) {
                    $set = KickstartTestSet::updateOrCreate(['problem_id' => $problem->id, 'kind' => $s['kind']], [
                        'points' => (int) $s['points'], 'minutes' => (int) $s['minutes'],
                        'tolerance' => isset($s['tolerance']) ? (float) $s['tolerance'] : null,
                    ]);
                    KickstartInput::where('test_set_id', $set->id)->delete();
                    $folder = "kickstart/{$round->slug}/{$p['letter']}/{$s['kind']}";
                    Storage::disk('local')->deleteDirectory($folder);
                    foreach (glob("{$dir}/inputs/{$p['letter']}/{$s['kind']}/*.in") as $f) {
                        $variant = (int) basename($f, '.in');
                        $path = "{$folder}/{$variant}." . ($p['input_extension'] ?? 'txt');
                        Storage::disk('local')->put($path, (string) file_get_contents($f));
                        KickstartInput::create(['test_set_id' => $set->id, 'variant' => $variant, 'path' => $path,
                            'expected' => (string) file_get_contents(substr($f, 0, -3) . '.out')]);
                    }
                }
            }
        });

        $this->info(($existing ? 'Updated' : 'Imported') . " {$data['slug']}" . ($existing?->published_at ? ' (published).' : ' as a draft: publish it from Admin → Rounds.'));

        return self::SUCCESS;
    }

    /** solutions/<letter>.<ext>, if the package has one. */
    protected function solution(string $dir, string $letter): array
    {
        $file = collect(glob("{$dir}/solutions/{$letter}.*") ?: [])->first(fn ($f) => is_file($f));

        return $file ? ['solution' => (string) file_get_contents($file), 'solution_file' => basename($file)] : [];
    }
}
