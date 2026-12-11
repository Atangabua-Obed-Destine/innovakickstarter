<?php

namespace App\Console\Commands;

use App\Models\KickstartRound;
use App\Services\KickstartService;
use Illuminate\Console\Command;

/** After a round ends: judge large inputs, rank, check for copying, award badges and notify fellows. */
class FinalizeKickstartRounds extends Command
{
    protected $signature = 'kickstart:finalize {--round= : slug, to run again for one round}';

    protected $description = 'Finalize Kickstart Rounds that have ended';

    public function handle(KickstartService $service): int
    {
        $rounds = $this->option('round')
            ? KickstartRound::where('slug', $this->option('round'))->get()
            : KickstartRound::published()->whereNull('finalized_at')->where('starts_at', '<', now())->get();

        foreach ($rounds as $round) {
            if ($service->finalize($round, (bool) $this->option('round'))) {
                $this->info("Finalized {$round->slug}");
            }
        }

        return self::SUCCESS;
    }
}
