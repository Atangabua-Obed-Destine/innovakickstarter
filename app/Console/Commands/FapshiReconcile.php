<?php

namespace App\Console\Commands;

use App\Models\FapshiTransaction;
use App\Services\Payment\FapshiClient;
use App\Services\Payment\FeeGatewayPayment;
use Illuminate\Console\Command;

/**
 * Confirms online fee payments whose webhook never came (Fapshi sends it
 * once, with no retry). Scheduled every 5 minutes; stops on a 429.
 */
class FapshiReconcile extends Command
{
    protected $signature = 'fapshi:reconcile
                            {--minutes=3 : Leave a payment alone until it is at least this old}
                            {--limit=100 : Most payments to check in one run}
                            {--dry-run : Show what would be checked, change nothing}';

    protected $description = 'Confirm open Fapshi fee payments with payment-status';

    public function handle(FapshiClient $client, FeeGatewayPayment $gateway): int
    {
        $open = FapshiTransaction::whereIn('status', FapshiTransaction::OPEN_STATUSES)
            ->where('created_at', '<=', now()->subMinutes((int) $this->option('minutes')))
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->get();

        if ($open->isEmpty()) {
            return self::SUCCESS;
        }
        // Checked even when switched off: a link handed out before switching
        // off can still be paid, and that money must be credited.
        if (!$client->isConfigured()) {
            $this->warn('Fapshi keys are not set; ' . $open->count() . ' open payment(s) cannot be checked.');

            return self::SUCCESS;
        }

        $counts = [];
        foreach ($open as $transaction) {
            if ($this->option('dry-run')) {
                $this->line("  would check {$transaction->external_id} ({$transaction->status}, {$transaction->created_at})");
                continue;
            }
            if (!filled($transaction->trans_id)) {
                if ($transaction->linkHasExpired()) {
                    $transaction->update(['status' => 'expired', 'failure_reason' => 'The payment never reached Fapshi.']);
                    $counts['expired'] = ($counts['expired'] ?? 0) + 1;
                }
                continue;
            }

            $result = $gateway->syncFromProvider($transaction);
            if (!empty($result['rate_limited'])) {
                $this->warn('Rate-limited by Fapshi; the rest wait for the next run.');
                break;
            }
            $counts[$result['status']] = ($counts[$result['status']] ?? 0) + 1;
            $this->line(sprintf('  %-16s %-11s %s', $transaction->external_id, $result['status'], $result['message']));
        }

        foreach ($counts as $status => $n) {
            $this->line("  {$status}: {$n}");
        }

        return self::SUCCESS;
    }
}
