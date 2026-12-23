<?php

namespace App\Http\Controllers\Fellow;

use App\Enums\CurriculumStatus;
use App\Http\Controllers\Controller;
use App\Services\CurriculumService;
use App\Services\FellowPromptService;
use App\Support\Portal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The portal's own small settings and the list behind the quick search. */
class PortalController extends Controller
{
    /** Dark, light, or like the device. */
    public function look(Request $request): JsonResponse
    {
        $data = $request->validate(['look' => ['required', Rule::in(array_keys(Portal::LOOKS))]]);
        if (!session()->has('impersonate_original_id')) {
            $request->user()->update($data);
        }

        return response()->json(['ok' => true]);
    }

    /** The welcome was read to the end or closed: it doesn't come back. */
    public function welcomed(Request $request, FellowPromptService $windows): JsonResponse
    {
        if (!session()->has('impersonate_original_id')) {
            $windows->welcomed($request->user());
        }

        return response()->json(['ok' => true]);
    }

    /** Every lesson on the fellow's own route, with where it stands. */
    public function lessons(Request $request, CurriculumService $curriculum): JsonResponse
    {
        $track = ($request->attributes->get('activeTrack') ?? $request->user()->activeTrack())?->track;
        if (!$track) {
            return response()->json([]);
        }
        $status = $curriculum->fellowProgress($request->user(), $track)->pluck('status', 'curriculum_activity_id');
        ['milestones' => $milestones] = $curriculum->fellowRoute($request->user(), $track);

        return response()->json($milestones->values()->flatMap(fn ($m, $i) => ($m->curriculumActivities ?? collect())->sortBy('sequence_order')->map(function ($a) use ($m, $status) {
            $s = $status[$a->id] ?? CurriculumStatus::LOCKED;
            $s = $s instanceof CurriculumStatus ? $s : CurriculumStatus::tryFrom((string) $s) ?? CurriculumStatus::LOCKED;

            return ['t' => $a->title, 'n' => $m->story['chapter'] ?? $m->title, 'i' => $s === CurriculumStatus::LOCKED ? 'lock' : ($s === CurriculumStatus::COMPLETED ? 'check' : 'circle'),
                'u' => $s === CurriculumStatus::LOCKED ? route('curriculum.index') . "#milestone-{$m->id}" : route('curriculum.activity.show', $a), 'g' => 'Lessons'];
        }))->values());
    }
}
