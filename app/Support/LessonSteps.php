<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Turns lesson instructions (markdown) into sections a fellow can work through:
 * the first numbered list in a section becomes checkable steps, and "- [ ]"
 * lists become a checklist. A numbered list before the lesson's own "Steps"
 * (key ideas, the data, user stories) is for reading and stays text. Returns
 * null when there is nothing to tick, so the page falls back to plain markdown.
 *
 * Step keys ("steps:3", "self-check:2") are what fellows' ticks are saved under.
 *
 * A point can ask for an answer that is typed right there (App\Support\LessonAnswers). The lesson says so with a mark
 * the reader never sees: a heading that ends with {answers} gives each of its points a box, {rating} a number from
 * 1 to 5 with a sentence, and a single step that ends with {answer} gets a box of its own.
 */
class LessonSteps
{
    /**
     * @return array<int, array{key: string, title: ?string, kind: string, asks: ?string, alone: bool, refers: bool, intro: HtmlString, items: array<int, array{key: string, n: int, name: string, asks: ?string, html: HtmlString, plain: string}>, outro: HtmlString}>|null
     *         asks: answer | rating | null, alone: to be answered without AI or a search, name: how the step is called outside its list ("step 3", "Part 2, question 3")
     */
    public static function parse(?string $markdown): ?array
    {
        // One page asks for the same lesson several times (its steps, its stages, where the fellow stopped).
        $id = md5((string) $markdown);
        if (!array_key_exists($id, self::$read)) {
            self::$read = array_slice(self::$read, -7, null, true) + [$id => self::sections($markdown)];
        }

        return self::$read[$id];
    }

    /** What a heading or a step asks for, written at its very end. */
    private const MARK = '/\s*\{(answers?|rating)\}\s*$/i';

    /** The lesson text without those marks, for everyone who reads it as plain text. */
    public static function bare(?string $markdown): string
    {
        return (string) preg_replace('/[ \t]*\{(?:answers?|rating)\}[ \t]*$/mi', '', (string) $markdown);
    }

    /** @var array<string, ?array> the last few lessons read in this request */
    private static array $read = [];

    protected static function sections(?string $markdown): ?array
    {
        $lines = preg_split('/\R/', (string) $markdown);
        $raw = [];
        $current = ['title' => null, 'lines' => []];
        $inFence = false;
        foreach ($lines as $line) {
            if (preg_match('/^\s*```/', $line)) {
                $inFence = !$inFence;
            }
            if (!$inFence && preg_match('/^#{2,3}\s+(.+?)\s*#*\s*$/', $line, $m)) {
                $raw[] = $current;
                $asks = preg_match(self::MARK, $m[1], $mark) ? (strtolower($mark[1]) === 'rating' ? 'rating' : 'answer') : null;
                $current = ['title' => trim(preg_replace(self::MARK, '', $m[1])), 'lines' => [], 'asks' => $asks];
                continue;
            }
            $current['lines'][] = $line;
        }
        $raw[] = $current;

        $sections = [];
        $usedKeys = [];
        $steps = collect($raw)->search(fn ($r) => preg_match('/^(the |your )?steps\b/i', (string) $r['title']) && preg_grep('/^\d+[.)]\s/', $r['lines']));
        foreach ($raw as $n => $r) {
            if ($r['title'] === null && trim(implode("\n", $r['lines'])) === '') {
                continue;
            }
            $key = Str::slug($r['title'] ?? 'intro') ?: 'section';
            $base = $key;
            for ($i = 2; isset($usedKeys[$key]); $i++) {
                $key = "{$base}-{$i}";
            }
            $usedKeys[$key] = true;
            $asks = $r['asks'] ?? null;
            $sections[] = self::section($key, $r['title'], $r['lines'], $asks, $steps !== false && $n < $steps && !$asks);
        }
        $sections = self::named($sections);

        $interactive = array_filter($sections, fn ($s) => $s['kind'] !== 'text');

        return $interactive ? $sections : null;
    }

    /** All step keys, to keep saved ticks valid. */
    public static function keys(?array $sections): array
    {
        return collect($sections ?? [])->flatMap(fn ($s) => array_column($s['items'], 'key'))->values()->all();
    }

    /**
     * The numbers start again in every list, so "step 3" is only clear in the first one. Everywhere else a step is
     * called by its part: "Part 2, question 3", "Clean up, step 2".
     */
    protected static function named(array $sections): array
    {
        $first = collect($sections)->search(fn ($s) => $s['kind'] === 'steps');
        foreach ($sections as $si => $s) {
            $part = preg_match('/^(part|step|chapter|task)\s+(\d+|[a-z])\b/i', (string) $s['title'], $m) ? $m[0]
                : Str::limit(trim((string) preg_split('/[:(,.]/', (string) $s['title'])[0]), 32, '…', true);
            foreach ($s['items'] as $i => $item) {
                $what = match ($item['asks']) { 'rating' => 'skill', 'answer' => 'question', default => $s['kind'] === 'checklist' ? 'point' : 'step' };
                $sections[$si]['items'][$i]['name'] = $part === '' || ($si === $first && !$s['asks'] && !preg_match('/^part\b/i', $part)) ? "step {$item['n']}"
                    : (count($s['items']) === 1 ? $part : "{$part}, {$what} {$item['n']}");
            }
        }

        return $sections;
    }

    protected static function section(string $key, ?string $title, array $lines, ?string $asks = null, bool $reading = false): array
    {
        // "What to submit" is a list of deliverables, not things to tick off while working.
        $reading = $reading && !preg_grep('/^\d+[.)]\s.*\{answer\}\s*$/i', $lines);
        $listable = !preg_match('/what to submit|submission/i', (string) $title);
        $intro = [];
        $items = [];
        $outro = [];
        $kind = 'text';
        $leads = []; // text between two lists of the same kind (e.g. "**Part B**"), shown above the next item
        $state = 'intro';
        $inFence = false;

        foreach ($lines as $line) {
            $fence = (bool) preg_match('/^\s*```/', $line);
            if (!$inFence && $listable) {
                $isStep = !$reading && preg_match('/^(\d+)[.)]\s+(.*)$/', $line, $sm);
                $isCheck = preg_match('/^[-*]\s+\[[ xX]?\]\s+(.*)$/', $line, $cm);
                $matches = ($isStep && $kind !== 'checklist') || ($isCheck && $kind !== 'steps');
                // A later list of the same kind continues the steps; the text before it becomes its lead.
                if ($matches && $state === 'outro') {
                    $leads[count($items)] = implode("\n", $outro);
                    $outro = [];
                }
                if ($matches) {
                    $kind = $isStep ? 'steps' : 'checklist';
                    $items[] = [$isStep ? $sm[2] : $cm[1]];
                    $state = 'items';
                    continue;
                }
                if ($state === 'items') {
                    if (trim($line) === '') {
                        continue; // blank lines between items
                    }
                    if (preg_match('/^(\s{2,}|\t)/', $line)) {
                        $items[count($items) - 1][] = $line; // indented: part of the item
                        continue;
                    }
                    $state = 'outro';
                }
            }
            if ($fence) {
                $inFence = !$inFence;
            }
            if ($state === 'items' && $inFence) {
                $items[count($items) - 1][] = $line;
                continue;
            }
            $state === 'intro' ? $intro[] = $line : $outro[] = $line;
        }

        $prefix = $kind === 'checklist' ? 'check' : 'step';
        $built = [];
        foreach ($items as $i => $itemLines) {
            $md = self::dedent($itemLines);
            $own = preg_match(self::MARK, $md, $mark) ? (strtolower($mark[1]) === 'rating' ? 'rating' : 'answer') : null;
            $md = $own ? preg_replace(self::MARK, '', $md) : $md;
            $built[] = ['key' => "{$key}:" . ($i + 1), 'n' => $i + 1, 'html' => LessonMarkdown::render($md), 'plain' => LessonMarkdown::plain($md, 400), 'kind' => $prefix, 'asks' => $kind === 'steps' ? $own ?? $asks : null,
                'lead' => isset($leads[$i]) && trim($leads[$i]) !== '' ? LessonMarkdown::render($leads[$i]) : null];
        }

        return [
            'key' => $key, 'title' => $title, 'kind' => $kind, 'asks' => $asks, 'alone' => (bool) preg_match('/\bno (?:ai|search)\b/i', (string) $title),
            'intro' => LessonMarkdown::render(implode("\n", $intro)),
            'items' => $built,
            // A list the work comes back to (the data, the user stories): shown with the steps, not with the reading before them.
            'refers' => $reading && $kind === 'text' && preg_grep('/^\d+[.)]\s/', $lines) && !preg_match('/^(key ideas?|the ideas?|goal|why)\b/i', (string) $title),
            'outro' => LessonMarkdown::render(implode("\n", $outro)),
        ];
    }

    protected static function dedent(array $lines): string
    {
        $first = array_shift($lines);
        // Remove the indentation the step's lines share (2 to 4 spaces), never more: code inside keeps its own.
        $indents = array_map(fn ($l) => strspn($l, ' '), array_filter($lines, fn ($l) => trim($l) !== '' && $l[0] !== "\t"));
        $shared = $indents ? max(0, min(4, min($indents))) : 4;
        $rest = array_map(fn ($l) => str_starts_with($l, "\t") ? substr($l, 1) : substr($l, min($shared, strspn($l, ' '))), $lines);

        return trim(implode("\n", array_merge([$first], $rest)));
    }
}
