<?php

namespace App\Console\Commands;

use App\Models\Language\LanguageQuestion;
use App\Models\Track;
use App\Services\GlossaryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Load a track's key-word questions from a PRIVATE file (answers must never be
 * in the public repo). Format:
 *   {"track": "data-science", "questions": [{"key": "ds-c1-001", "chapter": 1, "term": "dataset",
 *     "type": "meaning|context|pick|confuse|polish", "question": "...", "options": ["4"], "answer_index": 0, "explanation": "..."}]}
 * Questions are upserted by key; questions missing from the file are deactivated.
 * Every term must exist in the track's public glossary.
 */
class ImportLanguageQuestions extends Command
{
    protected $signature = 'language:import {file : Path to the private questions JSON} {--dry-run : Validate only}';

    protected $description = 'Import a track\'s key-word questions (professional language)';

    public function handle(GlossaryService $glossary): int
    {
        $path = $this->argument('file');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (!is_array($data) || !is_array($data['questions'] ?? null)) {
            $this->error('The file is missing or is not valid JSON with a "questions" list.');

            return self::FAILURE;
        }
        $track = Track::where('slug', $data['track'] ?? '')->first();
        if (!$track) {
            $this->error('Unknown track: ' . ($data['track'] ?? '(none)'));

            return self::FAILURE;
        }
        $terms = collect($glossary->terms($track))->keyBy('key');

        $errors = [];
        $rows = [];
        foreach ($data['questions'] as $i => $q) {
            $where = 'questions[' . $i . '] ' . ($q['key'] ?? '?');
            $termKey = Str::slug((string) ($q['term'] ?? '')) ?: '';
            $options = $q['options'] ?? null;
            if (!is_string($q['key'] ?? null) || strlen($q['key']) > 40) {
                $errors[] = "$where: key is required (max 40 characters)";
            }
            if (!$terms->has($termKey)) {
                $errors[] = "$where: term '" . ($q['term'] ?? '') . "' is not in the glossary";
            }
            if (!in_array($q['type'] ?? null, LanguageQuestion::TYPES, true)) {
                $errors[] = "$where: bad type";
            }
            if (!is_array($options) || count($options) !== 4 || count(array_filter($options, fn ($o) => is_string($o) && trim($o) !== '')) !== 4) {
                $errors[] = "$where: needs 4 options";
            }
            if (!in_array($q['answer_index'] ?? null, [0, 1, 2, 3], true)) {
                $errors[] = "$where: answer_index must be 0-3";
            }
            if (!is_int($q['chapter'] ?? null) || $q['chapter'] < 1 || $q['chapter'] > 30) {
                $errors[] = "$where: bad chapter";
            }
            if (!is_string($q['question'] ?? null) || trim($q['question']) === '') {
                $errors[] = "$where: question text is required";
            }
            $rows[$q['key'] ?? $i] = [
                'track_id' => $track->id, 'key' => $q['key'] ?? null, 'chapter' => $q['chapter'] ?? null, 'term_key' => $termKey,
                'type' => $q['type'] ?? null, 'question' => $q['question'] ?? null, 'options' => $options,
                'answer_index' => $q['answer_index'] ?? null, 'explanation' => $q['explanation'] ?? null, 'is_active' => true,
            ];
        }
        if (count($rows) !== count($data['questions'])) {
            $errors[] = 'Duplicate question keys.';
        }
        if ($errors) {
            foreach (array_slice($errors, 0, 40) as $e) {
                $this->error($e);
            }
            $this->error(count($errors) . ' problem(s). Nothing was imported.');

            return self::FAILURE;
        }

        $byChapter = collect($rows)->countBy('chapter')->sortKeys();
        $this->info(count($rows) . ' questions for ' . $track->name . ': ' . $byChapter->map(fn ($n, $c) => "ch$c $n")->implode(', ') . '; ' . collect($rows)->pluck('term_key')->unique()->count() . ' words.');
        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing written.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($track, $rows) {
            foreach ($rows as $row) {
                LanguageQuestion::updateOrCreate(['track_id' => $track->id, 'key' => $row['key']], $row);
            }
            $gone = LanguageQuestion::where('track_id', $track->id)->whereNotIn('key', array_keys($rows))->update(['is_active' => false]);
            if ($gone) {
                $this->warn("$gone old question(s) deactivated.");
            }
        });
        Cache::forget("language-q:{$track->id}");
        Cache::forget("language-keys:{$track->id}");
        $this->info('Imported.');

        return self::SUCCESS;
    }
}
