<?php

namespace App\Support;

use App\Models\FellowCurriculumProgress;
use App\Models\TrackCurriculumActivity;
use Illuminate\Support\Facades\DB;

/**
 * Questions that are answered inside the lesson. The fellow types under each question (or taps a number from 1 to 5
 * and adds a sentence), it is kept while they type, and an answered question ticks itself. When the work is sent the
 * answers go along: as a list for the people who read it (evidence.answers) and as text for everything that reads
 * the written work (evidence.evidence_text).
 *
 * Which points are questions is written in the lesson text, see LessonSteps.
 */
class LessonAnswers
{
    /** Letters in one answer. */
    public const MAX = 4000;

    /** What the numbers of a rating mean. */
    public const RATES = [1 => 'I have never done it', 2 => 'I tried it once or twice', 3 => 'I can do it with some help', 4 => 'I do it alone', 5 => 'I could teach it'];

    /** @return array<int, array{key: string, title: string, alone: bool, items: array}> the parts of the lesson that have questions, only with their questions */
    public static function parts(TrackCurriculumActivity $a): array
    {
        return collect(LessonSteps::parse($a->instructions) ?? [])
            ->map(fn ($s) => ['key' => $s['key'], 'title' => (string) $s['title'], 'alone' => $s['alone'], 'items' => array_values(array_filter($s['items'], fn ($i) => $i['asks'] !== null))])
            ->filter(fn ($s) => $s['items'] !== [])->values()->all();
    }

    /** @return array<string, string> step key => answer | rating */
    public static function asks(TrackCurriculumActivity $a): array
    {
        return collect(self::parts($a))->flatMap(fn ($s) => $s['items'])->pluck('asks', 'key')->all();
    }

    /** Are the answers all the writing this lesson wants? Its "What to submit" says so with {answers}. */
    public static function areAll(TrackCurriculumActivity $a): bool
    {
        return collect(LessonSteps::parse($a->instructions) ?? [])->contains(fn ($s) => $s['asks'] !== null && $s['kind'] === 'text' && preg_match('/what to submit|submission/i', (string) $s['title']));
    }

    /** Something is written, and a rating has its number too. "I don't know" is an answer. (The same rule: answered() in portal/logic.js.) */
    public static function done(string $asks, ?array $answer): bool
    {
        return trim((string) ($answer['text'] ?? '')) !== '' && ($asks !== 'rating' || !empty($answer['rate']));
    }

    /** What may be kept of what came in. @return array{text: string, rate?: int, at: string}|null null: nothing written */
    public static function clean(string $asks, mixed $text, mixed $rate): ?array
    {
        $text = mb_substr(trim(str_replace("\r\n", "\n", is_string($text) ? $text : '')), 0, self::MAX);
        $rate = $asks === 'rating' && is_numeric($rate) && isset(self::RATES[(int) $rate]) ? (int) $rate : null;

        return $text === '' && !$rate ? null : array_filter(['text' => $text, 'rate' => $rate], fn ($v) => $v !== null) + ['at' => now()->toIso8601String()];
    }

    /**
     * Keep answers and tick (or untick) their steps. The row is locked: answers and ticks come quickly after each other.
     *
     * @param array<string, array{text?: mixed, rate?: mixed}> $given step key => what was typed; keys that are no question are left out
     * @return array{checked: string[], new: bool} new: a question was answered that was open before
     */
    public static function keep(FellowCurriculumProgress $progress, TrackCurriculumActivity $a, array $given): array
    {
        $asks = self::asks($a);
        $given = array_intersect_key($given, $asks);
        $valid = LessonSteps::keys(LessonSteps::parse($a->instructions));

        return DB::transaction(function () use ($progress, $asks, $given, $valid) {
            $row = FellowCurriculumProgress::whereKey($progress->getKey())->lockForUpdate()->first();
            $answers = (array) $row->answers;
            $checked = array_values(array_intersect((array) $row->checked_steps, $valid));
            $new = false;
            foreach ($given as $key => $g) {
                $answer = self::clean($asks[$key], $g['text'] ?? null, $g['rate'] ?? null);
                unset($answers[$key]);
                if ($answer) {
                    $answers[$key] = $answer;
                }
                $done = self::done($asks[$key], $answer);
                $new = $new || ($done && !in_array($key, $checked, true));
                $checked = $done ? array_values(array_unique([...$checked, $key])) : array_values(array_diff($checked, [$key]));
            }
            $row->update(['answers' => $answers ?: null, 'checked_steps' => $checked]);
            $progress->setRawAttributes($row->getAttributes(), true);

            return ['checked' => $checked, 'new' => $new];
        });
    }

    /** @return array{0: int, 1: int} answered, asked */
    public static function count(TrackCurriculumActivity $a, ?array $answers): array
    {
        $asks = self::asks($a);

        return [count(array_filter($asks, fn ($how, $key) => self::done($how, $answers[$key] ?? null), ARRAY_FILTER_USE_BOTH)), count($asks)];
    }

    /**
     * What is sent along with the work: the questions as they were, with the answers.
     *
     * @return array<int, array{title: string, items: array<int, array{n: int, q: string, text: ?string, rate?: int}>}> empty when nothing was answered
     */
    public static function pack(TrackCurriculumActivity $a, ?array $answers): array
    {
        if (self::count($a, $answers)[0] === 0) {
            return [];
        }

        return array_map(fn ($s) => ['title' => $s['title'], 'items' => array_map(function ($i) use ($answers) {
            $got = $answers[$i['key']] ?? null;

            return ['n' => $i['n'], 'q' => self::question($i), 'text' => ($got['text'] ?? '') !== '' ? $got['text'] : null] + (!empty($got['rate']) ? ['rate' => (int) $got['rate']] : []);
        }, $s['items'])], self::parts($a));
    }

    /** A step that starts with its own short name ("Check your laptop.") is asked by that name; a question by its whole text. */
    protected static function question(array $item): string
    {
        return preg_match('~^\s*<p>\s*<strong>(.{4,90}?)[.:]?</strong>[.:]?\s*\S~s', (string) $item['html'], $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5)) : $item['plain'];
    }

    /** The packed answers as plain text, for the AI and everything else that reads the written work. */
    public static function text(array $packed): string
    {
        return implode("\n\n", array_map(fn ($s) => mb_strtoupper($s['title']) . "\n" . implode("\n", array_map(fn ($i) => "{$i['n']}. {$i['q']}\n"
            . (isset($i['rate']) ? "{$i['rate']} of 5. " : '') . ($i['text'] ?? (isset($i['rate']) ? '' : '(no answer)')), $s['items'])), $packed));
    }

    /** Only what the fellow wrote, without our questions: for counting words and comparing the work of two people. */
    public static function own(?array $packed): string
    {
        return collect($packed)->flatMap(fn ($s) => $s['items'])->pluck('text')->filter()->implode("\n");
    }
}
