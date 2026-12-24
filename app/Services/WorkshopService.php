<?php

namespace App\Services;

use App\Models\FlashCard;
use App\Models\FlashReview;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Models\WorkshopRun;
use App\Support\LessonMarkdown;
use Illuminate\Support\Facades\DB;

/**
 * Guided workshops: a small thing is built inside the lesson, one change at a time, before the fellow does the real
 * work alone. The steps, their goals and hints are data (database/data/workshops/{key}.json); the page checks the code,
 * or the answer of a query, in the browser (resources/js/portal/workshop). Nothing here is marked: it is practice, and the server only keeps how
 * far the fellow is, so they can go on tomorrow or on another device.
 */
class WorkshopService
{
    /** @var array<string, ?array> */
    protected static array $read = [];

    public static function get(?string $key): ?array
    {
        if (!$key || !preg_match('/^[a-z0-9-]{1,60}$/', $key)) {
            return null;
        }
        if (!array_key_exists($key, self::$read)) {
            $file = database_path("data/workshops/{$key}.json");
            self::$read[$key] = is_file($file) ? ['key' => $key] + json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR) : null;
        }

        return self::$read[$key];
    }

    public static function of(TrackCurriculumActivity $activity): ?array
    {
        return self::get($activity->workshop);
    }

    public function run(User $fellow, TrackCurriculumActivity $activity): ?WorkshopRun
    {
        return WorkshopRun::where('fellow_id', $fellow->id)->where('curriculum_activity_id', $activity->id)->first();
    }

    /** What the lesson and the reviewer see of it. @return array{text: string, at: \Carbon\CarbonInterface, whole: bool}|null */
    public function result(User $fellow, TrackCurriculumActivity $activity): ?array
    {
        $workshop = self::of($activity);
        $run = $workshop ? $this->run($fellow, $activity) : null;
        if (!$run || (!$run->finished_at && !$run->done)) {
            return null;
        }
        $of = count($workshop['steps']);

        return $run->finished_at ? ['text' => "All {$of} steps done", 'at' => $run->finished_at, 'whole' => true]
            : ['text' => count(array_intersect(array_column($workshop['steps'], 'key'), $run->done)) . " of {$of} steps done", 'at' => $run->updated_at, 'whole' => false];
    }

    /**
     * Everything the page needs, with the texts ready to show.
     *
     * @param ?string $name how the people of the story call the fellow
     */
    public static function page(array $workshop, ?string $name = null): array
    {
        $line = fn (?string $text) => preg_replace('~^<p>(.*)</p>\s*$~s', '$1', trim((string) LessonMarkdown::render($text)));
        $lines = fn (?array $code) => $code === null ? null : implode("\n", $code);
        $step = fn ($s) => array_intersect_key($s, array_flip(['key', 'part', 'name', 'idea', 'goals', 'put', 'mark', 'from', 'pro', 'kind', 'to', 'ask', 'reply', 'carry', 'line', 'tip', 'empty', 'found', 'left', 'change', 'pick', 'stop', 'right', 'values', 'verdict', 'parts', 'doc', 'who', 'persons', 'sign', 'add', 'go', 'cut', 'keys', 'plain', 'replies']))
            + ['text' => $line($s['text'] ?? null), 'task' => $line($s['task']), 'example' => $lines($s['example'] ?? null), 'show' => $lines($s['show']), 'start' => $s['start'] ?? null, 'alone' => (bool) ($s['alone'] ?? false), 'game' => (bool) ($s['game'] ?? false)];

        $people = fn () => ['people' => (object) $workshop['people'], 'name' => trim((string) $name) !== '' ? trim((string) $name) : 'colleague', 'more' => array_map($step, $workshop['more'] ?? [])];

        return [
            'title' => $workshop['title'], 'language' => $workshop['language'], 'ideas' => (object) $workshop['ideas'], 'steps' => array_map($step, $workshop['steps']),
            'game' => $workshop['game'], 'hello' => $workshop['hello'], 'end' => $workshop['end'],
        ] + match ($workshop['language']) {
            // the same engine as in the lesson's notebook, and as in the Practice Lab
            'sql' => $people() + ['table' => $workshop['table'], 'case' => $workshop['case'] ?? null, 'board' => $workshop['board'] ?? [], 'writing' => $workshop['writing'] ?? 'message', 'keepAs' => "{$workshop['key']}.sql",
                'engine' => ['js' => asset('vendor/sql-wasm-1.10.3.js'), 'wasm' => asset('vendor/sql-wasm-1.10.3.wasm')]],
            'python' => $people() + ['file' => $workshop['file']],
            'policy' => $people() + ['world' => $workshop['world'], 'docs' => array_map($lines, $workshop['docs']), 'keepAs' => "{$workshop['key']}.txt"],
            default => ['file' => $workshop['file'], 'start' => $lines($workshop['start']), 'look' => implode("\n", $workshop['look'] ?? []), 'files' => (object) array_map(fn ($path) => asset(ltrim($path, '/')), $workshop['files'] ?? [])],
        };
    }

    /**
     * Keep where the fellow is. Two devices can be open: finished steps and tries only ever add up, and the code is the last one sent.
     *
     * @param array{round: int, at: ?string, done: string[], code: ?string, tries: array, game: ?array} $data
     * @return array{done: string[], finished: bool, back: string[]} back: ideas that come back in the daily review
     */
    public function save(User $fellow, TrackCurriculumActivity $activity, array $workshop, array $data): array
    {
        $keys = array_column($workshop['steps'], 'key');
        [$run, $new, $first] = DB::transaction(function () use ($fellow, $activity, $keys, $data) {
            WorkshopRun::firstOrCreate(['fellow_id' => $fellow->id, 'curriculum_activity_id' => $activity->id]);
            $run = WorkshopRun::where('fellow_id', $fellow->id)->where('curriculum_activity_id', $activity->id)->lockForUpdate()->first();
            if ($data['round'] < $run->round) {
                return [$run, 0, false]; // an old tab, from before they began again
            }
            $again = $data['round'] > $run->round;
            $had = $again ? [] : array_intersect($keys, $run->done);
            $done = array_values(array_intersect($keys, array_merge($had, $data['done'])));
            $tries = (array) $run->tries;
            foreach (array_intersect_key($data['tries'], array_flip($keys)) as $k => $t) {
                $tries[$k] = ['wrong' => min(99, max((int) ($tries[$k]['wrong'] ?? 0), (int) ($t['wrong'] ?? 0))), 'shown' => ($tries[$k]['shown'] ?? false) || ($t['shown'] ?? false)];
            }
            $first = !$run->finished_at && count($done) === count($keys);
            $run->fill(['round' => $data['round'], 'at' => in_array($data['at'], $keys, true) ? $data['at'] : $run->at, 'done' => $done, 'code' => $data['code'] ?? $run->code, 'tries' => $tries]);
            if ($data['game'] && !(($run->game['found'] ?? -1) > $data['game']['found'])) {
                $run->game = $data['game'];
            }
            if ($first) {
                $run->finished_at = now();
            }
            $run->save();

            return [$run, count(array_diff($done, $had)), $first];
        });
        if ($new) {
            app(FellowActivityService::class)->record($fellow, 'step');
        }

        return ['done' => $run->done, 'finished' => (bool) $run->finished_at, 'back' => $first ? $this->bringBack($fellow, $activity, $workshop, $run) : []];
    }

    /** Ideas that took several tries, or were missed in the game. @return array<string, int> idea => how hard */
    public static function hard(array $workshop, WorkshopRun $run): array
    {
        $hard = [];
        foreach ($workshop['steps'] as $s) {
            $weight = (int) ($run->tries[$s['key']]['wrong'] ?? 0) + (($run->tries[$s['key']]['shown'] ?? false) ? 2 : 0);
            if ($weight >= 2) {
                $hard[$s['idea']] = max($hard[$s['idea']] ?? 0, $weight);
            }
        }
        foreach ((array) ($run->game['missed'] ?? []) as $idea) {
            $hard[$idea] = ($hard[$idea] ?? 0) + 2;
        }
        arsort($hard);

        return $hard;
    }

    /** Hard ideas that have a question in the daily review come back there tomorrow. @return string[] names of the ideas */
    protected function bringBack(User $fellow, TrackCurriculumActivity $activity, array $workshop, WorkshopRun $run): array
    {
        $cards = array_intersect_key($workshop['cards'] ?? [], self::hard($workshop, $run));
        $found = $cards ? FlashCard::where('track_id', $activity->track_id)->where('is_active', true)->whereIn('key', $cards)->get()->keyBy('key') : collect();
        $tomorrow = now()->startOfDay()->addDay();
        $back = [];
        foreach ($cards as $idea => $key) {
            if (!$card = $found->get($key)) {
                continue;
            }
            $review = FlashReview::firstOrNew(['fellow_id' => $fellow->id, 'card_id' => $card->id], ['box' => 1, 'times_right' => 0, 'times_wrong' => 0]);
            if (!$review->exists || $review->due_on->gt($tomorrow)) {
                $review->fill(['due_on' => $tomorrow->toDateString()])->save();
            }
            $back[] = $workshop['ideas'][$idea];
        }

        return $back;
    }
}
