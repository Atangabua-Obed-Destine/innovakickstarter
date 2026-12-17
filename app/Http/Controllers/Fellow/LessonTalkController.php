<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Models\FellowCurriculumProgress;
use App\Models\Language\LanguageSpeech;
use App\Models\TrackCurriculumActivity;
use App\Services\GlossaryService;
use App\Services\Interview\WhisperTranscriber;
use App\Services\Language\LessonTalkService;
use App\Services\UnderstandingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Talk it through" inside a lesson: the fellow answers somebody from their track's team, out loud. */
class LessonTalkController extends Controller
{
    use Concerns\TranscribesSpeech;

    public function __construct(protected LessonTalkService $talks) {}

    /** Only in a lesson the fellow has started, on a track where the team talks. */
    protected function open(Request $request, TrackCurriculumActivity $activity): FellowCurriculumProgress
    {
        abort_unless($request->user()->isEnrolledIn($activity->track_id), 403);
        $progress = FellowCurriculumProgress::where('fellow_id', $request->user()->id)->where('curriculum_activity_id', $activity->id)->first();
        abort_unless($this->talks->available($activity) && $progress && !in_array($progress->status->value, ['locked', 'available'], true), 404);

        return $progress;
    }

    public function transcribe(Request $request, TrackCurriculumActivity $activity, WhisperTranscriber $whisper): JsonResponse
    {
        $this->open($request, $activity);
        $words = collect(app(GlossaryService::class)->forActivity($activity))->pluck('term')->take(12)->implode(', ');

        return $this->toText($request, $whisper, "Umm, so, I am explaining my lesson, {$activity->title}: {$words}.");
    }

    public function store(Request $request, TrackCurriculumActivity $activity, UnderstandingService $understanding): JsonResponse
    {
        $progress = $this->open($request, $activity);
        $data = $request->validate([
            'transcript' => ['required', 'string', 'min:40', 'max:4000'],
            'mode' => ['required', 'in:voice,typed'],
            'duration_seconds' => ['nullable', 'numeric', 'min:0', 'max:' . (WhisperTranscriber::MAX_SECONDS + 5)],
            'reply_to' => ['nullable', 'integer'],
        ], ['transcript.min' => 'Say a little more: two or three full sentences.']);
        // A follow-up belongs to the fellow's own first answer in this lesson, and is answered once.
        $first = null;
        if (!empty($data['reply_to'])) {
            $first = LanguageSpeech::talks()->where('fellow_id', $request->user()->id)->where('curriculum_activity_id', $activity->id)->whereNull('parent_id')->findOrFail($data['reply_to']);
            if (LanguageSpeech::where('parent_id', $first->id)->exists()) {
                return response()->json(['message' => 'You already answered that question. Start a new talk if you want to try again.'], 422);
            }
        }
        $result = $this->talks->answer($request->user(), $activity, trim($data['transcript']), $data['mode'], isset($data['duration_seconds']) ? (float) $data['duration_seconds'] : null, $first);
        if (!$result['ok']) {
            return response()->json(['message' => $result['error']], 422);
        }

        return response()->json([
            'speech' => $this->talks->json($result['speech'], $activity->track), 'xp' => $result['xp'],
            'understanding' => $understanding->forLesson($request->user(), $activity, $progress),
        ]);
    }
}
