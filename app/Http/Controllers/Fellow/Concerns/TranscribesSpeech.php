<?php

namespace App\Http\Controllers\Fellow\Concerns;

use App\Services\Interview\SpeechMetrics;
use App\Services\Interview\WhisperTranscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** A short recording in, its text out. The recording itself is never kept. */
trait TranscribesSpeech
{
    protected function toText(Request $request, WhisperTranscriber $whisper, string $prompt): JsonResponse
    {
        $request->validate([
            'audio' => ['required', 'file', 'max:' . (WhisperTranscriber::MAX_BYTES / 1024),
                'mimetypes:audio/webm,video/webm,audio/ogg,video/ogg,application/ogg,audio/mp4,video/mp4,audio/x-m4a,audio/m4a,audio/aac,audio/wav,audio/x-wav,audio/wave,audio/vnd.wave,audio/mpeg'],
            'duration_seconds' => ['nullable', 'numeric', 'min:0', 'max:' . (WhisperTranscriber::MAX_SECONDS + 5)],
        ]);
        try {
            $result = $whisper->transcribe($request->file('audio'), $prompt);
        } catch (\Throwable $e) {
            Log::warning('Speaking practice transcription failed', ['error' => mb_substr($e->getMessage(), 0, 160)]);

            return response()->json(['fallback' => true, 'message' => 'Transcription is not available right now.'], 503);
        }
        $seconds = $result['duration_seconds'] ?? (is_numeric($request->input('duration_seconds')) ? (float) $request->input('duration_seconds') : null);
        $words = SpeechMetrics::words($result['text']);

        return response()->json(['text' => $result['text'], 'duration_seconds' => $seconds, 'words_per_minute' => $seconds ? SpeechMetrics::wpm($words, $seconds) : null]);
    }
}
