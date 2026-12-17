<?php

namespace App\Services\Language;

use App\Models\Language\LanguageSpeech;
use App\Models\Track;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiUnavailableException;
use App\Services\Interview\SpeechMetrics;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Rates a spoken workplace moment (a stand-up, a code walkthrough, explaining a
 * number to a manager...) on the track's communication standard: each part 1-4,
 * what was strong, what to fix, one sentence said better, and which of the
 * field's words were used well or misused. Used words count toward owning them.
 */
class SpeechCoachService
{
    public function __construct(protected AiClient $ai, protected LanguageService $language) {}

    /**
     * @return array{ok: bool, error?: string, speech?: LanguageSpeech}
     */
    public function rate(User $fellow, Track $track, array $moment, string $transcript, string $mode, ?float $seconds): array
    {
        $today = LanguageSpeech::moments()->where('fellow_id', $fellow->id)->where('track_id', $track->id)->whereDate('created_at', now()->toDateString())->count();
        if ($today >= LanguageService::SPEECHES_PER_DAY) {
            return ['ok' => false, 'error' => 'You have practised ' . LanguageService::SPEECHES_PER_DAY . ' times today. Rest your voice and come back tomorrow!'];
        }

        $content = $this->language->content($track) ?? [];
        $standard = collect($content['standard'] ?? []);
        $terms = $this->language->terms($track);
        $reached = [...$this->language->reachedUnits($fellow, $track), (int) $moment['chapter']];
        // Words the fellow has met so far on their own route: the coach only credits these.
        $known = $terms->filter(fn ($t) => LanguageService::inUnits($t, $reached))->pluck('term')->all();

        $rubric = self::rubric($standard);
        $system = implode("\n", [
            'You are an experienced, kind and honest communication coach for ' . ($content['coach_for'] ?? 'junior data analysts') . '. You rate how a fellow SPOKE in a realistic workplace moment.',
            'Rate each part of the standard from 1 to 4. Be honest: a 4 is rare and means a strong professional would say it that way. Judge for the audience given. Do not reward length or jargon.',
            'If the transcript is off-topic, empty or nonsense, rate 1 everywhere and say so kindly.',
            'Spoken answers come from speech-to-text: ignore small transcription errors and punctuation. Fillers (um, uh) are fine to mention only if they get in the way.',
            "The standard:\n" . $rubric,
            'Reply with JSON only, simple English:',
            '{"scores": {' . $standard->map(fn ($d) => '"' . $d['key'] . '": 1-4')->implode(', ') . '},',
            ' "summary": "one encouraging, honest sentence",',
            ' "strengths": ["max 2 specific things they did well, quoting their words"],',
            ' "fixes": [{"part": "<standard key>", "advice": "max 2 concrete fixes, most important first"}],',
            ' "better_line": {"you_said": "one weak sentence quoted from them", "stronger": "the same idea said the professional way, in their situation"},',
            ' "terms_used_well": ["field words from the KNOWN WORDS list they used correctly"],',
            ' "terms_misused": [{"term": "...", "why": "short"}]}',
            'Never write their whole answer for them. Only the one better_line.',
        ]);
        $user = "Moment: {$moment['title']}\nSituation: {$moment['situation']}\nAudience: {$moment['audience']}\nTask: {$moment['task']}\n"
            . 'Suggested structure: ' . implode(' / ', (array) ($moment['structure'] ?? [])) . "\n"
            . 'KNOWN WORDS: ' . implode(', ', $known) . "\n"
            . ($mode === 'typed' ? "(The microphone did not work, so the fellow typed what they would say.)\n" : '')
            . "\nWhat the fellow said:\n\"\"\"\n" . Str::limit($transcript, 4000) . "\n\"\"\"";

        try {
            $result = $this->ai->chat('mentor', ['messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
                'temperature' => 0.2, 'response_format' => ['type' => 'json_object']], 700, ['timeout' => 60]);
        } catch (AiUnavailableException $e) {
            report($e);

            return ['ok' => false, 'error' => 'Your coach is busy right now. Your words are still here: try again in a minute.'];
        }

        $json = self::json((string) $result['response']->json('choices.0.message.content'));
        $scores = self::scores($json, $standard);
        if (!$scores) {
            return ['ok' => false, 'error' => 'Your coach could not read that. Try again.'];
        }

        $usedKeys = $this->usedWords($json, $transcript, $terms, $known);
        $misused = self::misused($json);

        $better = self::betterLine($json);
        $feedback = [
            'summary' => Str::limit((string) ($json['summary'] ?? ''), 300),
            'strengths' => array_slice(array_values(array_map(fn ($s) => Str::limit($s, 240), array_filter((array) ($json['strengths'] ?? []), 'is_string'))), 0, 2),
            'fixes' => collect((array) ($json['fixes'] ?? []))->filter(fn ($f) => is_array($f) && is_string($f['advice'] ?? null))
                ->map(fn ($f) => ['part' => $standard->firstWhere('key', $f['part'] ?? '')['label'] ?? null, 'advice' => Str::limit($f['advice'], 260)])->take(2)->values()->all(),
            'better_line' => $better,
            'misused' => $misused->all(),
        ];

        $words = SpeechMetrics::words($transcript);
        $speech = LanguageSpeech::create([
            'fellow_id' => $fellow->id, 'track_id' => $track->id, 'chapter' => (int) $moment['chapter'], 'moment_key' => (string) $moment['key'],
            'mode' => $mode, 'transcript' => $transcript, 'duration_seconds' => $seconds, 'words' => $words,
            'wpm' => $mode === 'voice' && $seconds ? SpeechMetrics::wpm($words, $seconds) : null,
            'fillers' => $mode === 'voice' ? SpeechMetrics::fillers($transcript) : 0,
            'scores' => $scores, 'overall' => round(array_sum($scores) / count($scores), 2), 'feedback' => $feedback,
            'terms_used' => $usedKeys->map(fn ($k) => $terms[$k]['term'])->all(), 'model' => $result['model'] ?? null,
        ]);
        $this->language->recordUse($fellow, $track, $usedKeys->all());
        app(\App\Services\FellowActivityService::class)->record($fellow, 'speak');

        return ['ok' => true, 'speech' => $speech];
    }

    // ------------------------------------------------------------------ shared with lesson talks

    /** The communication standard as rating instructions. */
    public static function rubric(Collection $standard): string
    {
        return $standard->map(fn ($d) => "- {$d['key']} ({$d['label']}): {$d['what_it_means']} Levels: 1 = {$d['levels']['1']} 2 = {$d['levels']['2']} 3 = {$d['levels']['3']} 4 = {$d['levels']['4']}")->implode("\n");
    }

    public static function json(string $raw): array
    {
        $raw = trim(preg_replace('/<think>.*?<\/think>/s', '', $raw));
        $json = json_decode(preg_replace('/^```(json)?|```$/m', '', $raw), true);

        return is_array($json) ? $json : [];
    }

    /** Every part of the standard rated 1-4, or null when the answer can't be trusted. @return array<string, int>|null */
    public static function scores(array $json, Collection $standard): ?array
    {
        $scores = [];
        foreach ($standard as $d) {
            $v = (int) ($json['scores'][$d['key']] ?? 0);
            if ($v < 1 || $v > 4) {
                return null;
            }
            $scores[$d['key']] = $v;
        }

        return $scores ?: null;
    }

    /** Keys of the field's words really used well: only words the fellow has met, and that appear in what they said. */
    public function usedWords(array $json, string $transcript, Collection $terms, array $known): Collection
    {
        $lookup = $terms->filter(fn ($t) => in_array($t['term'], $known, true))
            ->flatMap(fn ($t) => collect([$t['term'], ...$t['aliases']])->mapWithKeys(fn ($w) => [mb_strtolower($w) => $t['key']]));

        return collect((array) ($json['terms_used_well'] ?? []))->filter(fn ($w) => is_string($w))
            ->map(fn ($w) => $lookup[mb_strtolower(trim($w))] ?? null)->filter()
            ->filter(fn ($key) => $this->mentions($transcript, $terms[$key]))->unique()->values();
    }

    public static function misused(array $json): Collection
    {
        return collect((array) ($json['terms_misused'] ?? []))->filter(fn ($m) => is_array($m) && is_string($m['term'] ?? null))
            ->map(fn ($m) => ['term' => Str::limit($m['term'], 60), 'why' => Str::limit((string) ($m['why'] ?? ''), 200)])->take(3)->values();
    }

    public static function betterLine(array $json): ?array
    {
        return is_array($json['better_line'] ?? null) && is_string($json['better_line']['stronger'] ?? null)
            ? ['you_said' => Str::limit((string) ($json['better_line']['you_said'] ?? ''), 300), 'stronger' => Str::limit($json['better_line']['stronger'], 400)] : null;
    }

    /** The term (or an alias) really appears in what they said. */
    protected function mentions(string $text, array $term): bool
    {
        foreach ([$term['term'], ...$term['aliases']] as $w) {
            if (preg_match('/(?<![\p{L}\p{N}_])' . preg_quote($w, '/') . '(?![\p{L}\p{N}_])/iu', $text)) {
                return true;
            }
        }

        return false;
    }
}
