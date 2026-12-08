<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Models\Language\LanguageCheck;
use App\Models\Language\LanguageQuestion;
use App\Models\Language\LanguageSpeech;
use App\Models\Track;
use App\Services\Interview\SpeechMetrics;
use App\Services\Interview\WhisperTranscriber;
use App\Services\Language\LanguageService;
use App\Services\Language\SpeechCoachService;
use App\Support\LessonMarkdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * "Speak like a pro": the fellow's professional language for their track. Growth
 * overview, the word bank, daily word practice, chapter key-word checks, and
 * spoken workplace moments rated on the communication standard.
 */
class LanguageController extends Controller
{
    public function __construct(protected LanguageService $language) {}

    protected function track(Request $request): Track
    {
        $track = $request->attributes->get('activeTrack')?->track ?? $request->user()->primaryTrack?->track;
        abort_unless($track, 404);

        return $track;
    }

    /** Chapters beyond the one the fellow has reached stay closed. */
    protected function reachable(Request $request, Track $track, int $chapter): void
    {
        abort_if($chapter < 1, 404);
        if (!$this->language->reachable($request->user(), $track, $chapter)) {
            $route = $this->language->route($request->user(), $track);
            abort(redirect()->route('language.index')->with('warning', $route->has($chapter)
                ? 'Chapter ' . $route[$chapter]['label'] . ' opens when you reach it in your curriculum.'
                : 'That chapter is not on your route.'));
        }
    }

    public function index(Request $request)
    {
        $track = $this->track($request);
        if (!$this->language->enabled($track)) {
            return redirect()->route('language.words');
        }

        return view('fellow.language.index', [
            'track' => $track,
            'content' => $this->language->content($track),
            'growth' => $this->language->growth($request->user(), $track),
            'settings' => $this->language->settings($track),
            'dailyLeft' => $this->language->dailyWords($request->user(), $track)->count(),
            'advertsTotal' => app(\App\Services\GlossaryService::class)->advertsTotal($track),
        ]);
    }

    public function guide(Request $request)
    {
        $track = $this->track($request);
        $content = $this->language->content($track);
        abort_unless($content, 404);

        return view('fellow.language.guide', ['track' => $track, 'content' => $content]);
    }

    /** Every word of the track: meaning, when to use it, how a professional says it, the usual mistake, and the fellow's progress. */
    public function words(Request $request)
    {
        $track = $this->track($request);
        $enabled = $this->language->enabled($track);
        $words = $enabled ? $this->language->words($request->user(), $track) : collect();
        $practisable = $enabled ? $this->language->practisable($track) : collect();
        // The chapters on the fellow's own route (on pathway tracks, other pathways' chapters are left out).
        $chapters = $this->language->route($request->user(), $track);
        $units = $chapters->keys()->all();
        $terms = $this->language->terms($track)->filter(fn ($t) => LanguageService::inUnits($t, $units))->values()
            // Shown under the first of its chapters that is on the fellow's route.
            ->map(fn ($t) => array_merge($t, ['unit' => collect($t['units'])->first(fn ($u) => in_array($u, $units, true)),
                'state' => $practisable->contains($t['key']) ? LanguageService::state($words->get($t['key'])) : null]));

        return view('fellow.language.words', [
            'track' => $track, 'terms' => $terms, 'chapters' => $chapters->values(), 'enabled' => $enabled,
            'advertsTotal' => app(\App\Services\GlossaryService::class)->advertsTotal($track),
        ]);
    }

    public function practice(Request $request)
    {
        $track = $this->track($request);
        abort_unless($this->language->enabled($track), 404);
        $daily = $this->language->dailyWords($request->user(), $track);

        return view('fellow.language.practice', [
            'track' => $track,
            'items' => $daily->map(fn ($d) => [
                'term' => $d['term']['term'],
                'state' => $d['state'],
                'type' => $d['question']->type,
                'question_html' => (string) LessonMarkdown::render($d['question']->question),
                'options_html' => array_map(fn ($o) => (string) LessonMarkdown::render($o), $d['question']->options),
                'url' => route('language.practice.answer', $d['question']),
                'card' => collect($d['term'])->only(['term', 'definition', 'example', 'use_when', 'pro_says', 'mistake', 'not_to_confuse'])->all(),
            ])->values(),
            'growth' => $this->language->growth($request->user(), $track),
        ]);
    }

    public function answer(Request $request, LanguageQuestion $question): JsonResponse
    {
        abort_unless($question->is_active && $request->user()->isEnrolledIn($question->track_id), 403);
        $data = $request->validate(['option' => ['required', 'integer', 'min:0', 'max:3']]);
        $result = $this->language->answerPractice($request->user(), $question, (int) $data['option']);
        $result['explanation_html'] = $result['explanation'] ? (string) LessonMarkdown::render($result['explanation']) : null;
        unset($result['explanation']);

        return response()->json($result);
    }

    /** The chapter's key-word check: resume the open one or start a new one. */
    public function check(Request $request, int $chapter)
    {
        $track = $this->track($request);
        abort_unless($this->language->enabled($track), 404);
        $this->reachable($request, $track, $chapter);
        $check = $this->language->startCheck($request->user(), $track, $chapter);
        if (!$check) {
            return redirect()->route('language.index')->with('warning', 'Chapter ' . $this->language->label($request->user(), $track, $chapter) . ' has no key-word check yet.');
        }

        return view('fellow.language.check', [
            'track' => $track, 'chapter' => $chapter, 'label' => $this->language->label($request->user(), $track, $chapter), 'check' => $check, 'settings' => $this->language->settings($track),
            'questions' => $this->language->checkQuestions($check)->map(fn ($q) => [
                'id' => $q->id, 'type' => $q->type,
                'question_html' => (string) LessonMarkdown::render($q->question),
                'options_html' => array_map(fn ($o) => (string) LessonMarkdown::render($o), $q->options),
            ]),
            'best' => $this->language->bestCheck($request->user(), $track, $chapter),
        ]);
    }

    public function submitCheck(Request $request, LanguageCheck $check)
    {
        abort_unless($check->fellow_id === $request->user()->id, 403);
        $data = $request->validate(['answers' => ['required', 'array'], 'answers.*' => ['integer', 'min:0', 'max:3']]);
        $check = $this->language->finishCheck($request->user(), $check, $data['answers']);

        return redirect()->route('language.check.result', $check);
    }

    public function checkResult(Request $request, LanguageCheck $check)
    {
        abort_unless($check->fellow_id === $request->user()->id && $check->finished_at, 404);
        $track = Track::findOrFail($check->track_id);
        $terms = $this->language->terms($track);

        return view('fellow.language.check-result', [
            'track' => $track, 'check' => $check, 'label' => $this->language->label($request->user(), $track, (int) $check->chapter), 'settings' => $this->language->settings($track),
            'questions' => $this->language->checkQuestions($check)->map(fn ($q) => [
                'term' => $terms[$q->term_key]['term'] ?? $q->term_key,
                'type' => $q->type,
                'question_html' => (string) LessonMarkdown::render($q->question),
                'options_html' => array_map(fn ($o) => (string) LessonMarkdown::render($o), $q->options),
                'answer' => (int) $q->answer_index,
                'given' => (int) ($check->answers[$q->id] ?? -1),
                'explanation_html' => $q->explanation ? (string) LessonMarkdown::render($q->explanation) : null,
            ]),
        ]);
    }

    /** A chapter's spoken workplace moment. */
    public function moment(Request $request, int $chapter)
    {
        $track = $this->track($request);
        abort_unless($this->language->enabled($track), 404);
        $this->reachable($request, $track, $chapter);
        $moment = $this->language->moment($track, $chapter);
        abort_unless($moment, 404);
        $content = $this->language->content($track);
        $past = LanguageSpeech::where('fellow_id', $request->user()->id)->where('track_id', $track->id)->where('chapter', $chapter)->latest('id')->take(10)->get();

        return view('fellow.language.moment', [
            'track' => $track, 'moment' => $moment, 'content' => $content, 'past' => $past, 'label' => $this->language->label($request->user(), $track, $chapter),
            'terms' => $this->language->terms($track)->filter(fn ($t) => in_array(mb_strtolower($t['term']), array_map('mb_strtolower', (array) ($moment['terms'] ?? [])), true))->values(),
            'canTranscribe' => app(WhisperTranscriber::class)->available(),
        ]);
    }

    public function transcribe(Request $request, int $chapter, WhisperTranscriber $whisper): JsonResponse
    {
        $track = $this->track($request);
        $moment = $this->language->moment($track, $chapter);
        abort_unless($moment && $this->language->reachable($request->user(), $track, $chapter), 404);
        $request->validate([
            'audio' => ['required', 'file', 'max:' . (WhisperTranscriber::MAX_BYTES / 1024),
                'mimetypes:audio/webm,video/webm,audio/ogg,video/ogg,application/ogg,audio/mp4,video/mp4,audio/x-m4a,audio/m4a,audio/aac,audio/wav,audio/x-wav,audio/wave,audio/vnd.wave,audio/mpeg'],
            'duration_seconds' => ['nullable', 'numeric', 'min:0', 'max:' . (WhisperTranscriber::MAX_SECONDS + 5)],
        ]);
        try {
            $prompt = 'Umm, so, this is a spoken update by ' . ($this->language->content($track)['speaker'] ?? 'a junior data analyst at Nkwen Traders') . ': ' . implode(', ', array_slice((array) ($moment['terms'] ?? []), 0, 10)) . '.';
            $result = $whisper->transcribe($request->file('audio'), $prompt);
        } catch (\Throwable $e) {
            Log::warning('Speaking practice transcription failed', ['error' => mb_substr($e->getMessage(), 0, 160)]);

            return response()->json(['fallback' => true, 'message' => 'Transcription is not available right now.'], 503);
        }
        $seconds = $result['duration_seconds'] ?? (is_numeric($request->input('duration_seconds')) ? (float) $request->input('duration_seconds') : null);
        $words = SpeechMetrics::words($result['text']);

        return response()->json(['text' => $result['text'], 'duration_seconds' => $seconds, 'words_per_minute' => $seconds ? SpeechMetrics::wpm($words, $seconds) : null]);
    }

    public function rate(Request $request, int $chapter, SpeechCoachService $coach): JsonResponse
    {
        $track = $this->track($request);
        $moment = $this->language->moment($track, $chapter);
        abort_unless($moment && $this->language->reachable($request->user(), $track, $chapter), 404);
        $data = $request->validate([
            'transcript' => ['required', 'string', 'min:40', 'max:6000'],
            'mode' => ['required', 'in:voice,typed'],
            'duration_seconds' => ['nullable', 'numeric', 'min:0', 'max:' . (WhisperTranscriber::MAX_SECONDS + 5)],
        ], ['transcript.min' => 'Say a little more: a few full sentences.']);
        $result = $coach->rate($request->user(), $track, $moment, trim($data['transcript']), $data['mode'], isset($data['duration_seconds']) ? (float) $data['duration_seconds'] : null);
        if (!$result['ok']) {
            return response()->json(['message' => $result['error']], 422);
        }

        return response()->json(['speech' => $this->speechJson($result['speech'], $track)]);
    }

    public static function speechJson(LanguageSpeech $s, Track $track): array
    {
        $labels = collect(app(LanguageService::class)->content($track)['standard'] ?? [])->pluck('label', 'key');

        return [
            'id' => $s->id, 'mode' => $s->mode, 'transcript' => $s->transcript, 'overall' => $s->overall,
            'seconds' => $s->duration_seconds, 'wpm' => $s->wpm, 'fillers' => $s->fillers, 'words' => $s->words,
            'scores' => collect($s->scores)->map(fn ($v, $k) => ['label' => $labels[$k] ?? $k, 'score' => $v])->values(),
            'feedback' => $s->feedback, 'terms_used' => $s->terms_used ?? [], 'at' => $s->created_at?->diffForHumans(),
        ];
    }
}
