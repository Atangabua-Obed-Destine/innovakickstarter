<?php

namespace App\Http\Controllers;

use App\Models\CurriculumSubmissionUpdate;
use App\Models\FellowCurriculumProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Opens a file attached to a submission (or to an update of approved work): only for its fellow, the classmate who was asked to review it, and admins. */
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
        $reviewer = $submission instanceof FellowCurriculumProgress && $submission->peerReviews()->where('reviewer_id', $user->id)->exists();
        abort_unless($submission->fellow_id === $user->id || $reviewer || $user->hasRole('admin'), 403);

        // Files of the version before an accepted update stay reachable from the update's history.
        $files = $request->boolean('previous') && $submission instanceof CurriculumSubmissionUpdate
            ? (array) ($submission->previous_evidence['evidence_files'] ?? [])
            : (array) $submission->evidence_files;
        $files = array_values($files);
        $path = $files[$index] ?? null;
        abort_unless(is_string($path) && $path !== '', 404);

        // Older files were saved on the server's public disk, before uploads moved to the default (bucket) disk.
        foreach (array_unique([config('filesystems.default'), 'public']) as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path, basename($path));
            }
        }
        abort(404);
    }
}
