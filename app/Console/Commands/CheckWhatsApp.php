<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\Meta;
use App\Services\WhatsApp\Outbox;
use App\Services\WhatsApp\Setup;
use Illuminate\Console\Command;

/** Every morning, before anything is sent: does the connection still work, are our texts still approved? Old messages are deleted. */
class CheckWhatsApp extends Command
{
    protected $signature = 'whatsapp:check';

    protected $description = 'Check the WhatsApp connection and the texts at Meta, and delete old messages';

    public function handle(Setup $setup, Outbox $outbox): int
    {
        $this->info(Setup::forgetOld() . ' old messages deleted.');
        if (Meta::mode() === 'off') {
            $this->info('WhatsApp is off.');

            return self::SUCCESS;
        }
        if ($why = $setup->look()) {
            $outbox->tellTeam('WhatsApp needs your help', $why);
            $this->warn($why);
        } elseif (Meta::mode() === 'on' && $bad = array_filter($setup->texts(), fn ($t) => $t['on'] && !$t['ok'])) {
            $first = reset($bad);
            $outbox->tellTeam(count($bad) === 1 ? 'One WhatsApp text is not sent at the moment' : count($bad) . ' WhatsApp texts are not sent at the moment',
                "Meta says about \"{$first['example']}\": {$first['label']}. On the page you see what to do.", 'texts');
        }

        return self::SUCCESS;
    }
}
