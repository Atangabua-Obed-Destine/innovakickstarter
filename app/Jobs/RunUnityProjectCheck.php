<?php

namespace App\Jobs;

use App\Models\FellowCurriculumProgress;
use App\Services\UnityProjectCheckService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Game pathway: checks the submitted Unity project (GitHub repository and itch.io page) after
 * submitting, and keeps the result in the evidence, for the reviewer and the AI review.
 */
class RunUnityProjectCheck implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 180;

    /** $updateId: the check belongs to an update of approved work, so its result goes into the update. */
    public function __construct(public string $progressId, public string $repoUrl, public ?string $itchUrl, public ?string $updateId = null) {}

    public function handle(UnityProjectCheckService $checks): void
    {
        $progress = FellowCurriculumProgress::with('curriculumActivity')->find($this->progressId);
        $config = $progress?->curriculumActivity?->build_check;
        if (!$progress || !$checks->isUnity($config)) {
            return;
        }
        $result = $checks->run($config, $this->repoUrl, $this->itchUrl);
        $this->store($progress, $result['ok'] ? $result : ['ok' => false, 'repo' => $this->repoUrl, 'itch' => $this->itchUrl, 'error' => $result['error'] ?? 'The check could not run.', 'checked_at' => now()->toIso8601String()]);
    }

    public function failed(\Throwable $e): void
    {
        $progress = FellowCurriculumProgress::find($this->progressId);
        if ($progress) {
            $this->store($progress, ['ok' => false, 'repo' => $this->repoUrl, 'itch' => $this->itchUrl, 'error' => 'The check stopped unexpectedly.', 'checked_at' => now()->toIso8601String()]);
        }
    }

    protected function store(FellowCurriculumProgress $progress, array $stored): void
    {
        if ($this->updateId) {
            $update = \App\Models\CurriculumSubmissionUpdate::find($this->updateId);
            if ($update) {
                $evidence = (array) $update->evidence;
                $evidence['unity'] = $stored;
                $update->forceFill(['evidence' => $evidence])->save();
            }

            return;
        }
        $evidence = (array) $progress->evidence;
        $evidence['unity'] = $stored;
        $progress->forceFill(['evidence' => $evidence])->save();
    }
}
