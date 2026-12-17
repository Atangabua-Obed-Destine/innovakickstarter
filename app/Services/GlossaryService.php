<?php

namespace App\Services;

use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use Illuminate\Support\Facades\Cache;

/**
 * Key words: plain-English definitions (with a Nkwen Traders example) for the technical
 * words a lesson uses. Read from database/data/glossary/{track-slug}.json (public content).
 * A lesson shows the words it uses, newest first, and the page underlines the first
 * time each word appears so a fellow can tap it for the meaning.
 */
class GlossaryService
{
    /** Everyday words that are also technical terms: shown only in the chapter that teaches them, never underlined. */
    public const EVERYDAY = ['mean', 'table', 'cell', 'filter', 'spread', 'sample', 'index', 'mode', 'trend', 'legend', 'range', 'list', 'row', 'column', 'chart', 'bug', 'function', 'loop', 'string', 'query', 'metric', 'dimension', 'argument', 'method', 'commit', 'insight', 'caveat', 'bins', 'grain', 'axis',
        // Software Engineering and Cybersecurity workplace words that are also plain English (Speak like a pro, 2026-12-08).
        'automation', 'blocker', 'certification', 'debrief', 'evidence', 'exclusion', 'pivot', 'portfolio', 'priority', 'recovery', 'recruiter',
        'redaction', 'script', 'timeline', 'timestamp', 'verdict', 'threshold', 'stacking', 'bottleneck', 'collaborator', 'container', 'demo',
        'estimate', 'feedback', 'hook', 'impact', 'module', 'nit', 'onboarding', 'render', 'retry', 'walkthrough', 'the ask', 'due date',
        'quick win', 'status update', 'decision point', 'watch list', 'write-up', 'action owner',
        // Professional and workplace words that are also plain English: taught in their chapter, never underlined elsewhere.
        'baseline', 'noise', 'proportion', 'anomaly', 'figure', 'audience', 'assumption', 'recommendation', 'deadline', 'scope', 'requirements', 'ticket', 'handover', 'caption', 'finding', 'observation', 'segment', 'driver', 'limitation', 'appendix', 'refresh', 'schema', 'deliverable', 'stand-up'];

    /** @return array<int, array{key: string, term: string, aliases: string[], definition: string, example: string, chapter: int, case_sensitive: bool, not_before: string[], use_when: string, pro_says: string, mistake: string, not_to_confuse: array, kind: string, adverts: int}> */
    public function terms(?Track $track): array
    {
        $file = $track ? database_path("data/glossary/{$track->slug}.json") : null;
        if (!$file || !is_file($file)) {
            return [];
        }

        return Cache::remember("glossary:{$track->slug}:" . filemtime($file), now()->addDay(), function () use ($file) {
            $data = json_decode((string) file_get_contents($file), true);

            return collect($data['terms'] ?? [])
                ->filter(fn ($t) => is_array($t) && is_string($t['term'] ?? null) && is_string($t['definition'] ?? null))
                ->map(fn ($t) => [
                    'key' => \Illuminate\Support\Str::slug($t['term']) ?: md5($t['term']),
                    'term' => $t['term'],
                    'aliases' => array_values(array_filter((array) ($t['aliases'] ?? []), 'is_string')),
                    'definition' => $t['definition'],
                    'example' => (string) ($t['example'] ?? ''),
                    'chapter' => (int) ($t['chapter'] ?? 1),
                    // Pathway tracks: the exact chapter (milestone sequence order), since chapter 7 differs per pathway.
                    'seq' => isset($t['seq']) ? (int) $t['seq'] : null,
                    // ...and other pathways' chapters that teach the same word.
                    'also' => array_values(array_map('intval', array_filter((array) ($t['also'] ?? []), 'is_numeric'))),
                    'case_sensitive' => (bool) ($t['case_sensitive'] ?? false),
                    // Words that, right after the term, mean it is NOT the term (e.g. "log" in "log in").
                    'not_before' => array_values(array_filter((array) ($t['not_before'] ?? []), 'is_string')),
                    // Professional use: when to reach for the word, how a working professional says it, the usual mistake.
                    'use_when' => (string) ($t['use_when'] ?? ''),
                    'pro_says' => (string) ($t['pro_says'] ?? ''),
                    'mistake' => (string) ($t['mistake'] ?? ''),
                    'not_to_confuse' => array_values(array_filter((array) ($t['not_to_confuse'] ?? []), fn ($c) => is_array($c) && is_string($c['term'] ?? null) && is_string($c['difference'] ?? null))),
                    'kind' => in_array($t['kind'] ?? null, ['technical', 'workplace', 'industry'], true) ? $t['kind'] : 'technical',
                    // How many of the track's real job adverts use the word (from the Job Market research).
                    'adverts' => (int) ($t['adverts'] ?? 0),
                ])->unique('key')->values()->all();
        });
    }

    /** How many real job adverts the 'adverts' counts were measured against (0 when unknown). */
    public function advertsTotal(?Track $track): int
    {
        $file = $track ? database_path("data/glossary/{$track->slug}.json") : null;
        if (!$file || !is_file($file)) {
            return 0;
        }

        return (int) Cache::remember("glossary-adverts:{$track->slug}:" . filemtime($file), now()->addDay(),
            fn () => (int) (json_decode((string) file_get_contents($file), true)['adverts_total'] ?? 0));
    }

    /** The chapter number (1-based) of an activity in its track. */
    public function chapterOf(TrackCurriculumActivity $activity): int
    {
        if (!$activity->milestone) {
            return 1;
        }
        $pathways = app(PathwayService::class);

        return $pathways->hasPathways($activity->track)
            ? $pathways->chapterNumber($activity->milestone)
            : max(1, TrackMilestone::where('track_id', $activity->track_id)->where('is_active', true)->where('sequence_order', '<=', $activity->milestone->sequence_order)->count());
    }

    /**
     * Terms used in a lesson, in the order they first appear, each with 'new' (introduced in this chapter).
     * 'highlight' marks terms worth underlining (taught in this chapter or recently).
     */
    public function forActivity(TrackCurriculumActivity $activity): array
    {
        $terms = $this->terms($activity->track);
        if (!$terms) {
            return [];
        }
        $text = html_entity_decode(strip_tags((string) $activity->description . "\n" . (string) $activity->instructions), ENT_QUOTES | ENT_HTML5);
        $chapter = $this->chapterOf($activity);

        // Pathway tracks: "chapter 10" is a different chapter on each pathway, so a lesson only shows words from
        // the shared chapters and words that every reader of the lesson meets, and "new" means taught in exactly this chapter.
        $unit = (int) ($activity->milestone?->sequence_order ?? 0);
        $routes = $unit && app(PathwayService::class)->hasPathways($activity->track)
            ? TrackMilestone::where('track_id', $activity->track_id)->where('is_active', true)->get(['sequence_order', 'pathways'])
                ->mapWithKeys(fn ($m) => [(int) $m->sequence_order => (array) ($m->pathways ?? [])])->all()
            : null;
        $own = $routes[$unit] ?? [];
        $known = function (array $units) use ($routes, $own, $unit) {
            if (in_array($unit, $units, true) || array_filter($units, fn ($u) => !($routes[$u] ?? []))) {
                return true;
            }

            return $own && !array_diff($own, array_merge(...array_map(fn ($u) => $routes[$u], $units)));
        };

        $found = [];
        foreach ($terms as $t) {
            $units = $routes !== null && $t['seq'] ? [$t['seq'], ...$t['also']] : null;
            if ($units && !$known($units)) {
                continue;
            }
            $pos = null;
            foreach ([$t['term'], ...$t['aliases']] as $word) {
                $p = $this->position($text, $word, $t['case_sensitive'], $t['not_before'] ?? []);
                if ($p !== null && ($pos === null || $p < $pos)) {
                    $pos = $p;
                }
            }
            if ($pos === null) {
                continue;
            }
            $new = $units ? in_array($unit, $units, true) : $t['chapter'] === $chapter;
            $everyday = in_array(mb_strtolower($t['term']), self::EVERYDAY, true);
            if ($everyday && !$new) {
                continue;
            }
            $found[] = $t + ['pos' => $pos, 'new' => $new, 'highlight' => !$everyday && $t['chapter'] >= $chapter - 2];
        }
        usort($found, fn ($a, $b) => [$b['new'], $a['pos']] <=> [$a['new'], $b['pos']]);

        return array_map(function ($t) {
            unset($t['pos']);

            return $t;
        }, $found);
    }

    private function position(string $text, string $word, bool $caseSensitive, array $notBefore = []): ?int
    {
        $after = $notBefore ? '(?!\s+(?:' . implode('|', array_map(fn ($w) => preg_quote($w, '/'), $notBefore)) . ')(?![\p{L}\p{N}_]))' : '';
        $pattern = '/(?<![\p{L}\p{N}_])' . preg_quote($word, '/') . '(?![\p{L}\p{N}_])' . $after . '/u' . ($caseSensitive ? '' : 'i');

        return preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : null;
    }
}
