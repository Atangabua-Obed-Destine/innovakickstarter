<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\Outbox;
use Illuminate\Console\Command;

class SendWhatsApp extends Command
{
    protected $signature = 'whatsapp:send';

    protected $description = 'Send the WhatsApp notices whose time has come (every minute)';

    public function handle(Outbox $outbox): int
    {
        $n = $outbox->run();
        $this->info("{$n['sent']} sent, {$n['skipped']} not needed, {$n['failed']} failed.");

        return self::SUCCESS;
    }
}
