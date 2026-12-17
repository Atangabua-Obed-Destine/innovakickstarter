<?php

namespace App\Services\Language;

use App\Enums\CurriculumStatus;
use App\Models\Explanation;
use App\Models\FellowCurriculumProgress;
use App\Models\Language\LanguageSpeech;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiUnavailableException;
use App\Services\ExplainBackService;
use App\Services\FellowActivityService;
use App\Services\GlossaryService;
use App\Services\Interview\SpeechMetrics;
use App\Support\LessonSteps;
use App\Support\TrackExperience;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Talk it through": inside a lesson, somebody from the track's own story (the fellow's
 * manager or senior colleague) asks about exactly what they just learned. The fellow
 * answers out loud, gets one follow-up question aimed at what is still unclear, and is
 * rated on two things: is the idea right (1-5), and how well it was said (the track's
 * communication standard, 1-4 per part).
 *
 * The coach remembers: the fellow's weakest part in their last talks becomes the one
 * thing to work on in the next, and the result says whether it moved.
 */
class LessonTalkService
{
    public const PER_DAY = 16;
    public const UNDERSTOOD = 3; // of 5
    public const SECONDS = [20, 75];
    /** Every answer is rated on these. A question may leave no room for a track's other parts (numbers, evidence, next step): not rated then, instead of rated low. */
    protected const ALWAYS_RATED = ['correct', 'answer_first', 'words', 'listener'];

    public function __construct(
        protected AiClient $ai,
        protected LanguageService $language,
        protected SpeechCoachService $coach,
        protected GlossaryService $glossary,
    ) {}

    /** Lessons of a track with a communication standard, except interviews (they are conversations already). */
    public function available(TrackCurriculumActivity $activity): bool
    {
        return $activity->track && $this->language->content($activity->track) !== null && !$activity->requiresInterviewSession()
            && (TrackExperience::for($activity->track)?->hasStory() ?? false);
    }

    /** The conversation for this lesson: written for it, or a question that fits its type. @return array{from: array, says: string, tip: string, written: bool} */
    public function talk(TrackCurriculumActivity $activity): array
    {
        $exp = TrackExperience::for($activity->track);
        $written = $this->written($activity->track)[mb_strtolower(trim($activity->title))] ?? null;
        $title = $activity->title;
        $company = $exp->company();
        [$who, $says, $tip] = $written ? [$written['from'], $written['says'], $written['tip']] : match ($activity->type?->value) {
            'project', 'prototype' => ['manager', "I have a minute before my next meeting. What did you make in \"{$title}\", and what should I do with it?", 'Say the result first, then what it means for the team. Leave the technical details for later.'],
            'case_study' => ['manager', "You have worked on \"{$title}\". What did you decide, and what made you decide it?", 'Your decision in one sentence, then your two best reasons.'],
            'debug_challenge' => ['mentor', "Pick the problem in \"{$title}\" that made you stop the longest. How did you find the cause?", 'What you expected, what you saw, what you checked, what it was.'],
            'blog_post', 'linkedin_post', 'video_content' => ['mentor', "Tell me your post for \"{$title}\" in half a minute, as if we met on the way to work. What should a stranger remember?", 'One idea only. What it is, then why it matters.'],
            'reflection' => ['manager', "How is it going so far? Tell me what feels easy now, what still feels hard, and what you want next.", 'Give one real example for each.'],
            default => ['mentor', "You have just worked through \"{$title}\". I wasn't there. What is the main idea, and where would we use it at {$company}?", 'The idea in one sentence, why it matters, then one small example.'],
        };

        return ['from' => $who === 'manager' ? $exp->manager() : $exp->mentor(), 'says' => $says, 'tip' => $tip, 'written' => (bool) $written];
    }

    /** @return array<string, array> talks written by the team, keyed by lesson title */
    protected function written(Track $track): array
    {
        $file = database_path("data/talks/{$track->slug}.json");

        return !is_file($file) ? [] : Cache::remember("talks:{$track->slug}:" . filemtime($file), now()->addDay(),
            fn () => collect(json_decode((string) file_get_contents($file), true)['talks'] ?? [])->keyBy(fn ($t) => mb_strtolower(trim($t['lesson'])))->all());
    }

    /**
     * The one thing to work on next: the weakest part over the fellow's last three answers.
     *
     * @return array{key: string, label: string, how: string, was: ?float}
     */
    public function focus(User $fellow, Track $track, ?int $before = null): array
    {
        $standard = collect($this->language->content($track)['standard'] ?? []);
        $last = LanguageSpeech::where('fellow_id', $fellow->id)->where('track_id', $track->id)->when($before, fn ($q) => $q->where('id', '<', $before))->latest('id')->limit(3)->get();
        if ($last->isEmpty()) {
            $part = $standard->firstWhere('key', 'answer_first') ?? $standard->first(); // the habit that helps a beginner most

            return ['key' => $part['key'], 'label' => $part['label'], 'how' => $part['what_it_means'], 'was' => null];
        }
        // The idea itself ("correct") is followed by the understanding score, so the focus is about how it is said.
        $weakest = $standard->where('key', '!=', 'correct')->map(fn ($p) => ['part' => $p, 'avg' => $last->map(fn ($s) => $s->scores[$p['key']] ?? null)->filter()->avg()])
            ->filter(fn ($w) => $w['avg'] !== null)->sortBy('avg')->first();

        return ['key' => $weakest['part']['key'], 'label' => $weakest['part']['label'], 'how' => $weakest['part']['what_it_means'], 'was' => round($weakest['avg'], 1)];
    }

    /** The fellow's talks about a lesson, newest first. */
    public function history(User $fellow, TrackCurriculumActivity $activity): Collection
    {
        return LanguageSpeech::talks()->where('fellow_id', $fellow->id)->where('curriculum_activity_id', $activity->id)->latest('id')->limit(12)->get();
    }

    /** The newest lesson the fellow worked on in the last two weeks and has not talked about yet. */
    public function waiting(User $fellow, Track $track): ?TrackCurriculumActivity
    {
        if ($this->language->content($track) === null) {
            return null;
        }
        $done = LanguageSpeech::talks()->where('fellow_id', $fellow->id)->where('track_id', $track->id)->pluck('curriculum_activity_id')->unique();

        return FellowCurriculumProgress::where('fellow_id', $fellow->id)->whereNotIn('curriculum_activity_id', $done)
            ->whereIn('status', [CurriculumStatus::SUBMITTED->value, CurriculumStatus::PEER_REVIEW->value, CurriculumStatus::UNDER_REVIEW->value, CurriculumStatus::COMPLETED->value])
            ->where('submitted_at', '>=', now()->subDays(14))->whereHas('curriculumActivity', fn ($q) => $q->where('track_id', $track->id))
            ->with('curriculumActivity.track')->latest('submitted_at')->limit(5)->get()->pluck('curriculumActivity')->first(fn ($a) => $a && $this->available($a));
    }

    /**
     * The fellow's answer, or their answer to the follow-up question.
     *
     * @return array{ok: bool, error?: string, speech?: LanguageSpeech, xp?: int}
     */
    public function answer(User $fellow, TrackCurriculumActivity $activity, string $transcript, string $mode, ?float $seconds, ?LanguageSpeech $first = null): array
    {
        $track = $activity->track;
        if (LanguageSpeech::talks()->where('fellow_id', $fellow->id)->whereDate('created_at', now()->toDateString())->count() >= self::PER_DAY) {
            return ['ok' => false, 'error' => 'You have talked a lot today, well done. Rest your voice and come back tomorrow.'];
        }
        $content = $this->language->content($track);
        $standard = collect($content['standard']);
        $talk = $this->talk($activity);
        $from = $talk['from'];
        $focus = $first ? collect($standard)->firstWhere('key', $first->focus) : $standard->firstWhere('key', $this->focus($fellow, $track)['key']);
        $terms = $this->language->terms($track);
        $words = collect($this->glossary->forActivity($activity))->take(14);
        $mayNotFit = $standard->pluck('key')->diff(self::ALWAYS_RATED)->values();
        $sections = collect(LessonSteps::parse($activity->instructions) ?? [])->pluck('title')->filter()->take(12)->implode(', ');

        $system = implode("\n", [
            "You are {$from['name']}, {$from['title']}. You are talking with {$this->firstName($fellow)}, who is learning to be a " . (TrackExperience::for($track)?->role() ?? 'professional') . ' on your team. You are warm, curious and honest, and you speak simple English. You never mock or make the fellow feel small; when an answer is wrong you say so kindly and plainly.',
            'You do two jobs at once: you answer in character, and you rate the answer for the fellow\'s coach.',
            'FIRST decide whether the idea is RIGHT, using the lesson notes. understanding: 1 = wrong or empty, 2 = big gap or real error, 3 = right but thin, 4 = right and clear, 5 = right, clear and with a good example of their own. Never call a wrong idea right to be kind. Rate only their answer to YOUR question: the lesson notes tell you what is true, they are not a list of things the fellow must mention. Whether they did or handed in the exercise is checked elsewhere: never ask for proof of it and never count it as missing.',
            'THEN rate how it was said, each part 1-4. A 4 is rare. Do not reward length or jargon. If the question gives no natural room for ' . $mayNotFit->map(fn ($k) => "\"{$k}\"")->implode(' or ') . ', give that part 0: it means "not rated", never "bad".',
            $first ? 'This is their second and last answer. Rate the two answers together. Understanding goes up when they repaired something; it only goes down when they now say something wrong. Going further than the lesson is good, never a mistake. Do not ask for the figures or code of the exercise.' : 'An answer can be right without the exact figures or code of the exercise: do not ask for those.',
            'The words come from speech-to-text: ignore small transcription errors, accent and grammar slips that do not change the meaning.',
            "The standard:\n" . SpeechCoachService::rubric($standard),
            'Everything in the JSON is read by the fellow: speak to them as "you", never "the user" or "they".',
            'Be exact: if you are not sure a technical fact is true, leave it out. Stay on your question and do not link it to other topics of the lesson.',
            'Never give the answer to the lesson\'s exercise and never write their whole answer for them.',
            'Reply with JSON only:',
            '{"scores": {' . $standard->map(fn ($d) => '"' . $d['key'] . '": 1-4')->implode(', ') . '}, "understanding": 1-5,',
            ' "reply": "' . ($first ? 'what you say back, 1 or 2 short sentences: react to what they said and close the talk warmly. No question.'
                : 'what you say back, 2 or 3 short sentences: react to something specific they said, then ask ONE short follow-up question about the part that is wrong, missing or thin. If nothing is, ask them to apply the idea to a new situation.') . '",',
            ' "got_it": "one idea you heard them understand, or null",',
            ' "still_unclear": "the most important IDEA that is wrong or missing (never just a missing figure), explained in one plain sentence, or null",',
            ' "fixes": [{"part": "<standard key>", "advice": "one concrete tip' . ($focus ? " about \"{$focus['label']}\" ({$focus['key']}) if it still needs work" : '') . '"}],',
            ' "better_line": {"you_said": "one weak sentence, copied word for word from what they said", "stronger": "that same sentence said the professional way in simple words. Same facts and same meaning: never add an idea, a correction, an action or a result they did not say, and never write that they checked or confirmed something unless they said so"} or null when their idea is wrong or no sentence needs it,',
            ' "terms_used_well": ["words from the LESSON WORDS they used correctly"], "terms_misused": [{"term": "a LESSON WORD they said with a wrong meaning", "why": "short"}]}. Usually terms_misused is empty.',
        ]);
        $user = "Lesson: {$activity->title}\nLesson notes: " . Str::limit(trim(strip_tags((string) $activity->description)), 1100) . ($sections ? "\nParts of the lesson: {$sections}" : '')
            . "\nLESSON WORDS: " . $words->map(fn ($w) => $w['term'] . ' = ' . Str::limit($w['definition'], 110, ''))->implode('; ')
            . "\n\nYou asked: \"{$talk['says']}\"\n"
            . ($first ? "They answered: \"" . Str::limit($first->transcript, 1500) . "\"\nYou said back: \"" . ($first->feedback['reply'] ?? '') . "\"\nRate the talk as a whole, with this second answer counting most.\n" : '')
            . ($mode === 'typed' ? "(Their microphone did not work, so they typed what they would say.)\n" : '')
            . "\nWhat they say now:\n\"\"\"\n" . Str::limit($transcript, 3000) . "\n\"\"\"";

        try {
            $result = $this->ai->chat('mentor', ['messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
                'temperature' => 0.3, 'response_format' => ['type' => 'json_object']], 700, ['timeout' => 60]);
        } catch (AiUnavailableException $e) {
            report($e);

            return ['ok' => false, 'error' => "{$from['name']} is on the phone right now. Your words are still here: try again in a minute."];
        }
        $json = SpeechCoachService::json((string) $result['response']->json('choices.0.message.content'));
        $skipped = $mayNotFit->filter(fn ($k) => (int) ($json['scores'][$k] ?? 1) === 0);
        $scores = SpeechCoachService::scores($json, $standard->whereNotIn('key', $skipped)->values());
        $understanding = (int) ($json['understanding'] ?? 0);
        $reply = is_string($json['reply'] ?? null) ? trim($json['reply']) : '';
        if (!$scores || $understanding < 1 || $understanding > 5 || $reply === '') {
            return ['ok' => false, 'error' => 'That did not come through. Try again.'];
        }

        $text = fn ($v, int $max) => is_string($v) && !in_array(mb_strtolower(trim($v)), ['', 'null', 'none'], true) ? Str::limit(trim($v), $max) : null;
        $known = $words->pluck('term')->all();
        $used = $this->coach->usedWords($json, $transcript, $terms, $known);
        // Only a lesson word the fellow really said can be a misused word.
        $misused = SpeechCoachService::misused($json)->filter(fn ($m) => in_array(mb_strtolower($m['term']), array_map('mb_strtolower', $known), true) && mb_stripos($transcript, $m['term']) !== false)->values();
        // A follow-up can't undo what they already showed, unless it is really wrong: one step at most.
        $understanding = $first ? max($understanding, (int) $first->understanding - 1) : $understanding;
        $count = SpeechMetrics::words($transcript);
        $speech = LanguageSpeech::create([
            'fellow_id' => $fellow->id, 'track_id' => $track->id, 'curriculum_activity_id' => $activity->id, 'parent_id' => $first?->id,
            'chapter' => $this->language->unitOf($activity), 'moment_key' => 'talk', 'mode' => $mode, 'transcript' => $transcript,
            'duration_seconds' => $seconds, 'words' => $count, 'wpm' => $mode === 'voice' && $seconds ? SpeechMetrics::wpm($count, $seconds) : null,
            'fillers' => $mode === 'voice' ? SpeechMetrics::fillers($transcript) : 0, 'scores' => $scores, 'overall' => round(array_sum($scores) / count($scores), 2),
            'understanding' => $understanding, 'focus' => $focus['key'] ?? null,
            'feedback' => [
                'reply' => Str::limit($reply, 600), 'got_it' => $text($json['got_it'] ?? null, 240),
                'still_unclear' => $understanding >= 5 ? null : $text($json['still_unclear'] ?? null, 300),
                'fixes' => collect((array) ($json['fixes'] ?? []))->filter(fn ($f) => is_array($f) && is_string($f['advice'] ?? null))
                    ->map(fn ($f) => ['part' => $standard->firstWhere('key', $f['part'] ?? '')['label'] ?? null, 'advice' => Str::limit($f['advice'], 260)])->take(1)->values()->all(),
                // A wrong idea needs repairing, not better wording: no "stronger" sentence then.
                'better_line' => ($json['understanding'] ?? 0) >= self::UNDERSTOOD ? $this->honestLine(SpeechCoachService::betterLine($json), $transcript) : null, 'misused' => $misused->all(),
            ],
            'terms_used' => $used->map(fn ($k) => $terms[$k]['term'])->all(), 'model' => $result['model'] ?? null,
        ]);
        $this->language->recordUse($fellow, $track, $used->all());
        app(FellowActivityService::class)->record($fellow, 'speak');

        return ['ok' => true, 'speech' => $speech, 'xp' => $this->explained($fellow, $activity, $speech)];
    }

    /** A "stronger" sentence may never claim a check the fellow did not speak of: that would teach them to say what is not true. */
    protected function honestLine(?array $line, string $transcript): ?array
    {
        $claims = fn (string $text) => preg_match('/\b(check|confirm|verif|test|prove[dn]?\b|made sure)/i', $text) === 1;

        return $line && $claims($line['stronger']) && !$claims($transcript) ? null : $line;
    }

    /** A talk is also the lesson's "explain it back": same record, same XP (once per lesson). */
    protected function explained(User $fellow, TrackCurriculumActivity $activity, LanguageSpeech $speech): int
    {
        $passed = $speech->understanding >= ExplainBackService::PASS_SCORE;
        $before = Explanation::where('fellow_id', $fellow->id)->where('curriculum_activity_id', $activity->id)->where('xp_awarded', '>', 0)->exists();
        $xp = $passed && !$before ? ExplainBackService::XP : 0;
        Explanation::create([
            'fellow_id' => $fellow->id, 'curriculum_activity_id' => $activity->id, 'text' => $speech->transcript, 'score' => $speech->understanding,
            'feedback' => ['verdict' => $speech->feedback['got_it'] ?? '', 'strengths' => [], 'missing' => array_values(array_filter([$speech->feedback['still_unclear'] ?? null])), 'tip' => $speech->feedback['fixes'][0]['advice'] ?? ''],
            'correct' => $passed, 'xp_awarded' => $xp, 'answered_on' => now()->toDateString(), 'model' => $speech->model,
        ]);

        return $xp;
    }

    /** What the page needs about one answer. */
    public function json(LanguageSpeech $s, Track $track): array
    {
        $standard = collect($this->language->content($track)['standard'] ?? []);
        $focus = $standard->firstWhere('key', $s->focus);
        $fellow = $s->fellow_id;
        $now = $focus ? ($s->scores[$focus['key']] ?? null) : null; // null: this question had no room for it
        $before = $now ? LanguageSpeech::where('fellow_id', $fellow)->where('track_id', $track->id)->where('id', '<', $s->parent_id ?? $s->id)->latest('id')->limit(5)->get()
            ->map(fn ($b) => $b->scores[$focus['key']] ?? null)->filter()->first() : null;

        return [
            'id' => $s->id, 'parent' => $s->parent_id, 'transcript' => $s->transcript, 'mode' => $s->mode, 'understanding' => $s->understanding, 'overall' => $s->overall,
            'scores' => $standard->filter(fn ($d) => isset($s->scores[$d['key']]))->map(fn ($d) => ['key' => $d['key'], 'label' => $d['label'], 'score' => (int) $s->scores[$d['key']]])->values(),
            'focus' => $now ? ['label' => $focus['label'], 'now' => (int) $now, 'before' => $before ? (int) $before : null] : null,
            'feedback' => $s->feedback, 'terms_used' => $s->terms_used ?? [], 'wpm' => $s->wpm, 'at' => $s->created_at?->diffForHumans(),
        ];
    }

    protected function firstName(User $fellow): string
    {
        return explode(' ', trim($fellow->name))[0] ?: 'a new colleague';
    }
}
