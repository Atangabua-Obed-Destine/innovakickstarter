<?php

namespace App\Http\Controllers\Fellow;

use App\Enums\CurriculumStatus;
use App\Http\Controllers\Controller;
use App\Models\FellowCurriculumProgress;
use App\Models\FlashCard;
use App\Models\TrackCurriculumActivity;
use App\Services\FlashReviewService;
use App\Services\PreSubmitCheckService;
use App\Services\YouTubeVideoService;
use App\Support\LessonAnswers;
use App\Support\LessonSteps;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Interactive lesson pieces: ticking steps, quick checks and the pre-submit check. */
class LessonController extends Controller
{
    protected function openProgress(Request $request, TrackCurriculumActivity $activity): FellowCurriculumProgress
    {
        $progress = FellowCurriculumProgress::where('fellow_id', $request->user()->id)->where('curriculum_activity_id', $activity->id)->first();
        abort_if(!$progress || $progress->status === CurriculumStatus::LOCKED, 403, 'This lesson is not open for you yet.');

        return $progress;
    }

    /** Tick or untick a step / self-check item. */
    public function step(Request $request, TrackCurriculumActivity $activity)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:120'], 'done' => ['required', 'boolean']]);
        $progress = $this->openProgress($request, $activity);
        $valid = LessonSteps::keys(LessonSteps::parse($activity->instructions));
        // A question is ticked by its answer (see answer()), not by hand.
        abort_unless(in_array($data['key'], $valid, true) && !isset(LessonAnswers::asks($activity)[$data['key']]), 422);

        // Fellows tick quickly: lock the row so two ticks arriving together can't overwrite each other.
        $checked = DB::transaction(function () use ($progress, $valid, $data) {
            $row = FellowCurriculumProgress::whereKey($progress->getKey())->lockForUpdate()->first();
            $checked = collect($row->checked_steps ?? [])->intersect($valid);
            $checked = $data['done'] ? $checked->push($data['key'])->unique() : $checked->reject(fn ($k) => $k === $data['key']);
            $row->checked_steps = $checked->values()->all();
            $row->save();

            return $row->checked_steps;
        });

        if ($data['done']) {
            app(\App\Services\FellowActivityService::class)->record($request->user(), 'step');
        }

        return response()->json(['ok' => true, 'checked' => $checked]);
    }

    /** What the fellow types under a question of the lesson: kept while they type, and it ticks the question. */
    public function answer(Request $request, TrackCurriculumActivity $activity)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:120'], 'text' => ['nullable', 'string', 'max:' . LessonAnswers::MAX], 'rate' => ['nullable', 'integer', 'min:1', 'max:5']]);
        $progress = $this->openProgress($request, $activity);
        abort_unless(isset(LessonAnswers::asks($activity)[$data['key']]), 422);
        abort_if($progress->status === CurriculumStatus::AVAILABLE, 409, 'Press Start first, then answer.');
        // While somebody reads the work it stays as it was sent. Approved work can be improved: the new answers go along with the new version.
        abort_unless(in_array($progress->status, [CurriculumStatus::IN_PROGRESS, CurriculumStatus::OVERDUE, CurriculumStatus::REJECTED, CurriculumStatus::COMPLETED], true), 409, 'This work is with a reviewer now. You can change it when it comes back.');

        $kept = LessonAnswers::keep($progress, $activity, [$data['key'] => $data]);
        if ($kept['new']) {
            app(\App\Services\FellowActivityService::class)->record($request->user(), 'step');
        }

        return response()->json(['ok' => true, 'done' => in_array($data['key'], $kept['checked'], true), 'checked' => $kept['checked']]);
    }

    /** Answer a lesson quick check. It then joins the fellow's spaced daily review. */
    public function quickCheck(Request $request, FlashCard $card, FlashReviewService $flash)
    {
        $data = $request->validate(['option' => ['required', 'integer', 'min:0', 'max:9']]);
        abort_unless($card->curriculum_activity_id && $card->is_active, 404);
        $this->openProgress($request, TrackCurriculumActivity::findOrFail($card->curriculum_activity_id));

        $result = $flash->answer($request->user(), $card, $data['option'], 'lesson');
        unset($result['remaining']);

        return response()->json($result);
    }

    /** "Check my work first": AI feedback on a draft submission against the activity's requirements. */
    public function precheck(Request $request, FellowCurriculumProgress $progress, PreSubmitCheckService $checker)
    {
        abort_unless($progress->fellow_id === $request->user()->id, 403);
        abort_unless($progress->status->canSubmit() || $progress->status === \App\Enums\CurriculumStatus::COMPLETED, 422);
        $data = $request->validate([
            'url' => ['nullable', 'string', 'max:1010'], // the link, and a second one when the lesson asks for the live page too
            'text' => ['nullable', 'string', 'max:5000'],
            'reflection' => ['nullable', 'string', 'max:2000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['string', 'max:200'],
            'video' => ['nullable', 'string', 'max:500'],
        ]);
        $progress->loadMissing('curriculumActivity.track', 'fellow');
        // What was answered inside the lesson is part of the written work.
        $packed = LessonAnswers::pack($progress->curriculumActivity, $progress->answers);
        $data['text'] = trim(LessonAnswers::text($packed) . "\n\n" . ($data['text'] ?? ''));
        if (trim(($data['url'] ?? '') . $data['text']) === '' && empty($data['files'])) {
            return response()->json(['ok' => false, 'error' => 'Add your link, files or written evidence first, then check.'], 422);
        }

        return response()->json($checker->check($progress, $data));
    }

    /** Show & Tell: check a YouTube link with YouTube before the fellow submits. */
    public function videoCheck(Request $request, FellowCurriculumProgress $progress, YouTubeVideoService $youtube)
    {
        abort_unless($progress->fellow_id === $request->user()->id, 403);
        $data = $request->validate(['url' => ['required', 'string', 'max:500']]);
        $r = $youtube->check($data['url']);

        return response()->json($r + ($r['ok'] ? ['embed' => $youtube->embedUrl($r['id'])] : []), $r['ok'] ? 200 : 422);
    }

    /** Backend projects: run the activity's API contract against the fellow's deployed API. */
    public function contractCheck(Request $request, FellowCurriculumProgress $progress, \App\Services\ApiContractService $contracts)
    {
        abort_unless($progress->fellow_id === $request->user()->id, 403);
        $contract = $progress->curriculumActivity?->api_contract;
        abort_unless(is_array($contract) && !empty($contract['checks']), 404);
        $data = $request->validate(['url' => ['required', 'string', 'max:300']]);
        $v = $contracts->validateBaseUrl($data['url']);
        if (!$v['ok']) {
            return response()->json($v, 422);
        }
        // Runs in the background (a sleeping free host can take a minute to wake); the page polls the result.
        $token = (string) \Illuminate\Support\Str::uuid();
        \App\Jobs\RunApiContractCheck::dispatch($progress->id, $v['base'], $token);

        return response()->json(['ok' => true, 'pending' => true, 'poll' => route('curriculum.contract-check.result', [$progress, $token])]);
    }

    /** Game pathway: check the Unity project (GitHub repository, itch.io page) before submitting. */
    public function unityCheck(Request $request, FellowCurriculumProgress $progress, \App\Services\UnityProjectCheckService $checks)
    {
        abort_unless($progress->fellow_id === $request->user()->id, 403);
        $config = $progress->curriculumActivity?->build_check;
        abort_unless($checks->isUnity($config), 404);
        $data = $request->validate(['repo' => ['nullable', 'string', 'max:500'], 'itch' => ['nullable', 'string', 'max:300']]);
        $result = $checks->run($config, $data['repo'] ?? null, $data['itch'] ?? null);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * Browser labs: check one lab answer (a flag, or a value found in the logs). The reply only
     * says found or not yet; attempts and the time found are kept on the progress evidence.
     */
    public function labAnswer(Request $request, FellowCurriculumProgress $progress, \App\Services\LabCheckService $labs)
    {
        abort_unless($progress->fellow_id === $request->user()->id, 403);
        $progress->loadMissing('curriculumActivity');
        abort_unless($progress->curriculumActivity?->hasLabChecks(), 404);
        if (!in_array($progress->status, [CurriculumStatus::IN_PROGRESS, CurriculumStatus::REJECTED, CurriculumStatus::OVERDUE], true)) {
            return response()->json(['ok' => false, 'error' => $progress->status->canSubmit()
                ? 'Start the activity first, then answer the lab questions.'
                : 'This activity is not open for lab answers (it was submitted or is locked).'], 422);
        }
        $data = $request->validate([
            'key' => ['required', 'string', 'max:40'],
            'answer' => ['required', 'string', 'max:' . \App\Services\LabCheckService::MAX_ANSWER],
        ]);
        $result = $labs->answer($progress, $data['key'], $data['answer']);
        app(\App\Services\FellowActivityService::class)->record($request->user(), 'step');

        return response()->json(['ok' => true] + $result);
    }

    /** Result of a background API contract check (pending until the job has run). */
    public function contractResult(Request $request, FellowCurriculumProgress $progress, string $token)
    {
        abort_unless($progress->fellow_id === $request->user()->id, 403);
        $r = \Illuminate\Support\Facades\Cache::get(\App\Jobs\RunApiContractCheck::cacheKey($token));

        return response()->json($r ?? ['ok' => true, 'pending' => true]);
    }
}
