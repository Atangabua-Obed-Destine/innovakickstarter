<?php

namespace App\Console\Commands;

use App\Services\Bubble\ReachOut;
use Illuminate\Console\Command;

/** Works out who the team should write to today, for the activity bubble. Nothing is sent. */
class WatchFellows extends Command
{
    protected $signature = 'support:watch';

    protected $description = 'Look at every fellow and keep who needs a word from the team (shown in the activity bubble)';

    public function handle(ReachOut $reach): int
    {
        $this->info($reach->watch() . ' fellows have a sign that they need a word.');

        return self::SUCCESS;
    }
}
