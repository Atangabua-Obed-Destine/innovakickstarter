<?php

namespace App\Http\Controllers;

use App\Models\CurriculumSubmissionUpdate;
use App\Models\FellowCurriculumProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Opens a file attached to a submission (or to an update of approved work): only for its fellow and for admins. */
class SubmissionFileController extends Controller
{
    public function show(Request $request, string $kind, string $id, int $index)
    {
        $submission = match ($kind) {
            'progress' => FellowCurriculumProgress::findOrFail($id),
            'update' => CurriculumSubmissionUpdate::findOrFail($id),
            default => abort(404),
        };
        $user = $request->user();
        abort_unless($submission->fellow_id === $user->id || $user->hasRole('admin'), 403);

        // Files of the version before an accepted update stay reachable from the update's history.
        $files = $request->boolean('previous') && $submission instanceof CurriculumSubmissionUpdate
            ? (array) ($submission->previous_evidence['evidence_files'] ?? [])
            : (array) $submission->evidence_files;
        $files = array_values($files);
        $path = $files[$index] ?? null;
        abort_unless(is_string($path) && $path !== '' && Storage::exists($path), 404);

        return Storage::response($path, basename($path));
    }
}
