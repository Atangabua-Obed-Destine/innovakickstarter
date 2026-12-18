<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Make the keys for phone notifications and write them into .env. They are never printed.
 * Changing them later cuts off every device that turned reminders on, so it refuses to replace them.
 */
class MakePushKeys extends Command
{
    protected $signature = 'push:keys';

    protected $description = 'Create the phone notification (VAPID) keys in .env, once';

    public function handle(): int
    {
        $file = base_path('.env');
        $env = is_file($file) ? file_get_contents($file) : '';
        if (preg_match('/^VAPID_(PUBLIC|PRIVATE)_KEY=/m', $env)) {
            $this->info('The keys are already in .env (or an empty line for them). Nothing changed.');

            return self::SUCCESS;
        }
        $keys = VAPID::createVapidKeys();
        // Only ever appended: the rest of .env is never rewritten.
        file_put_contents($file, (str_ends_with($env, "\n") || $env === '' ? '' : "\n") . "\nVAPID_PUBLIC_KEY={$keys['publicKey']}\nVAPID_PRIVATE_KEY={$keys['privateKey']}\n", FILE_APPEND | LOCK_EX);
        $this->info('Keys written to .env. Clear the config cache for them to take effect.');

        return self::SUCCESS;
    }
}
