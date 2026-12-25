<?php

namespace App\Services\Payment;

use App\Models\FapshiTransaction;
use App\Models\Fee;
use App\Models\FeePayment;
use App\Models\Notification;
use App\Models\User;
use App\Services\FeeService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Online Mobile Money payment of a fee through Fapshi (same design as
 * paxhitestbed's platform-fee payments):
 *
 * - Only GET /payment-status is trusted. The webhook and the fellow coming
 *   back are just nudges to ask it; fapshi:reconcile asks every 5 minutes.
 * - Crediting is idempotent (webhook, return page and reconcile can all race).
 * - A SUCCESSFUL payment must name our externalId and cover what was charged.
 * - Money for a fee that was settled or waived meanwhile is flagged
 *   "refundable", never silently credited twice.
 * - A fellow who taps twice gets the open link again, not a second one.
 */
class FeeGatewayPayment
{
    public function __construct(
        protected FapshiClient $client,
        protected FeeService $fees,
    ) {}

    /**
     * Whether the fellow can be offered online payment for this fee, and what
     * it would cost. $amount is the part of the balance the fellow chose to
     * pay now (null = the whole balance): fellows may pay a fee in parts.
     */
    public function quote(Fee $fee, ?int $amount = null): array
    {
        $balance = (int) ceil(max(0, (float) $fee->balance));
        $minimum = $this->client->minimumAmount();
        $base = $amount ?? $balance;
        $surcharge = (int) ceil($base * $this->client->surchargePercent() / 100);
        $blocker = $this->client->blocker();
        $gatewayOn = $blocker === null;

        if ($blocker === null) {
            $blocker = match (true) {
                in_array($fee->status, [Fee::STATUS_PAID, Fee::STATUS_WAIVED], true) || $balance <= 0 => 'Nothing is owed on this fee.',
                $balance < $minimum => 'Online payment needs at least ' . $minimum . ' FCFA. Upload a receipt instead.',
                default => $this->amountProblem($balance, $base, $minimum),
            };
        }

        return [
            'available' => $blocker === null,
            'blocker' => $blocker,
            // Online payment works in general but not for this fee: worth telling the fellow why.
            'gateway_on' => $gatewayOn,
            'balance' => $balance,
            'minimum' => $minimum,
            // The most a part payment may be while leaving enough to pay online later.
            'largest_part' => max(0, $balance - $minimum),
            'surcharge_percent' => $this->client->surchargePercent(),
            'fee_amount' => $base,
            'surcharge' => $surcharge,
            'charge' => $base + $surcharge,
            'sandbox' => $this->client->environment() === 'sandbox',
        ];
    }

    /** Why this part payment can't be made, or null when it can. */
    protected function amountProblem(int $balance, int $amount, int $minimum): ?string
    {
        $fcfa = fn (int $n) => number_format($n) . ' FCFA';

        return match (true) {
            $amount < $minimum => 'The smallest online payment is ' . $fcfa($minimum) . '.',
            $amount > $balance => 'That is more than you owe. The balance is ' . $fcfa($balance) . '.',
            $amount < $balance && $balance - $amount < $minimum => 'That would leave only ' . $fcfa($balance - $amount)
                . ', too little to pay online later. Pay the full ' . $fcfa($balance) . ', or at most ' . $fcfa($balance - $minimum) . ' now.',
            default => null,
        };
    }

    /**
     * Start (or resume) a payment of $amount FCFA (null = the whole balance). ['ok' => true, 'link' => ..., 'transaction' => ...]
     * or ['ok' => false, 'error' => message for the fellow].
     */
    public function initiate(Fee $fee, User $fellow, ?int $amount = null): array
    {
        if ((int) $fee->fellow_id !== (int) $fellow->id) {
            return $this->refuse('This fee is not yours.');
        }
        $quote = $this->quote($fee, $amount);
        if (!$quote['available']) {
            return $this->refuse($quote['blocker']);
        }

        if ($existing = $this->openTransactionFor($fee, $quote)) {
            return ['ok' => true, 'link' => $existing->payment_link, 'transaction' => $existing, 'reused' => true];
        }

        $transaction = DB::transaction(function () use ($fee, $fellow, $quote) {
            $transaction = FapshiTransaction::create([
                'environment' => $this->client->environment(),
                'external_id' => (string) Str::uuid(), // placeholder: the real one needs the row id
                'fee_id' => $fee->id,
                'fellow_id' => $fellow->id,
                'fee_amount' => $quote['fee_amount'],
                'charged_amount' => $quote['charge'],
                'currency' => 'XAF',
                'status' => 'created',
            ]);
            $transaction->update(['external_id' => 'IKS-FEE-' . $transaction->id]);

            return $transaction;
        });

        $payload = [
            'amount' => $quote['charge'],
            'externalId' => $transaction->external_id,
            'userId' => 'IKS-' . $fellow->id,
            'message' => Str::limit(preg_replace('/\s+/', ' ', (string) ($fee->title ?: 'I-NNOVA fee')), 100, ''),
            'redirectUrl' => route('fees.online.return', $transaction),
        ];
        $transaction->update(['raw_request' => $payload, 'initiated_at' => now()]);

        try {
            $response = $this->client->initiatePay($payload);
        } catch (\Throwable $e) {
            report($e);
            $this->markFailed($transaction, 'Could not reach Fapshi: ' . $e->getMessage());

            return $this->refuse('The payment service could not be reached. Please try again in a moment, or upload a receipt.');
        }

        $transaction->update(['raw_response' => ['initiate-pay' => ['http' => $response->status(), 'body' => $response->json() ?? $response->body()]]]);

        if (!$response->successful() || !filled($response->json('link'))) {
            // The provider's words go to the log, not the fellow: a 403 (IP
            // whitelist) or a revoked key is an admin problem.
            Log::warning('Fapshi initiate-pay rejected', ['external_id' => $transaction->external_id, 'http' => $response->status(), 'body' => Str::limit($response->body(), 500)]);
            $this->markFailed($transaction, 'initiate-pay HTTP ' . $response->status() . ': ' . Str::limit((string) $response->json('message', $response->body()), 150, ''));

            return $this->refuse('The payment service could not start this payment. Please try again later, or upload a receipt.');
        }

        $transaction->update(['trans_id' => $response->json('transId'), 'payment_link' => $response->json('link')]);

        return ['ok' => true, 'link' => $transaction->payment_link, 'transaction' => $transaction, 'reused' => false];
    }

    /**
     * An unexpired open link for the same fee and the same amount. Expired
     * ones are closed on the way. A link for a different amount (the balance
     * changed) is left open (it could still be paid) but not reused.
     */
    public function openTransactionFor(Fee $fee, array $quote): ?FapshiTransaction
    {
        $candidates = FapshiTransaction::where('fee_id', $fee->id)
            ->whereIn('status', FapshiTransaction::OPEN_STATUSES)
            ->orderByDesc('id')
            ->get();

        foreach ($candidates as $candidate) {
            if ($candidate->linkHasExpired()) {
                $candidate->update(['status' => 'expired', 'failure_reason' => 'The payment link passed its 24-hour life without being paid.']);
                continue;
            }
            if (filled($candidate->payment_link)
                && $candidate->environment === $this->client->environment()
                && (int) $candidate->charged_amount === (int) $quote['charge']) {
                return $candidate;
            }
        }

        return null;
    }

    /** Ask Fapshi for the truth and act on it. */
    public function syncFromProvider(FapshiTransaction $transaction): array
    {
        if ($transaction->isTerminal()) {
            return $this->result(false, $transaction->status === 'successful', $transaction->status, 'This payment has already been settled.');
        }
        if (!filled($transaction->trans_id)) {
            return $this->result(false, false, $transaction->status, 'This payment never reached the payment service.');
        }

        try {
            $response = $this->client->paymentStatus($transaction->trans_id);
        } catch (\Throwable $e) {
            report($e);

            return $this->result(false, false, $transaction->status, 'The payment service could not be reached. We will check again automatically.');
        }

        if ($response->status() === 429) {
            return $this->result(false, false, $transaction->status, 'The payment service asked us to slow down. We will check again automatically.') + ['rate_limited' => true];
        }
        if (!$response->successful()) {
            Log::warning('Fapshi payment-status failed', ['external_id' => $transaction->external_id, 'http' => $response->status(), 'body' => Str::limit($response->body(), 500)]);

            return $this->result(false, false, $transaction->status, 'The payment service did not give a status. We will check again automatically.');
        }

        return $this->confirm($transaction, (array) $response->json());
    }

    /** Apply a payment-status answer. Runs in one transaction with the fee locked. */
    public function confirm(FapshiTransaction $transaction, array $status): array
    {
        $result = DB::transaction(function () use ($transaction, $status) {
            $transaction->refresh();
            if ($transaction->status === 'successful' && $transaction->fee_payment_id) {
                return $this->result(false, true, 'successful', 'This payment has already been credited.');
            }

            $providerStatus = strtoupper((string) ($status['status'] ?? ''));
            $transaction->raw_response = array_merge($transaction->raw_response ?? [], ['payment-status' => $status]);
            if (filled($status['financialTransId'] ?? null)) {
                $transaction->financial_trans_id = Str::limit((string) $status['financialTransId'], 100, '');
            }
            if (filled($status['medium'] ?? null)) {
                $transaction->medium = Str::limit((string) $status['medium'], 30, '');
            }

            if ($providerStatus !== 'SUCCESSFUL') {
                return $this->recordUnsuccessful($transaction, $providerStatus, $status);
            }

            // Fapshi echoes the asked amount in every state; only now is it real money.
            $transaction->amount_received = $status['amount'] ?? null;
            $transaction->revenue = $status['revenue'] ?? null;

            $claimed = (string) ($status['externalId'] ?? '');
            if ($claimed !== '' && $claimed !== $transaction->external_id) {
                return $this->flag($transaction, 'mismatched', "Fapshi reported a payment for {$claimed} against {$transaction->external_id}.");
            }
            $received = (float) ($transaction->amount_received ?? 0);
            if ($received + 0.00001 < (float) $transaction->charged_amount) {
                return $this->flag($transaction, 'mismatched', sprintf('Only %s FCFA received against %s FCFA charged.', number_format($received), number_format((float) $transaction->charged_amount)));
            }

            $fee = Fee::whereKey($transaction->fee_id)->lockForUpdate()->first();
            if (!$fee) {
                return $this->flag($transaction, 'refundable', 'The fee no longer exists.');
            }

            // Finished on an earlier call that crashed before linking the rows?
            $already = FeePayment::where('fee_id', $fee->id)->where('source', FeePayment::SOURCE_ONLINE)
                ->where('reference', $transaction->trans_id)->first();
            if ($already) {
                $transaction->fill(['status' => 'successful', 'fee_payment_id' => $already->id, 'confirmed_at' => $transaction->confirmed_at ?? now()])->save();

                return $this->result(true, true, 'successful', 'Payment confirmed.', $already);
            }

            $balance = max(0, (float) $fee->balance);
            if (in_array($fee->status, [Fee::STATUS_PAID, Fee::STATUS_WAIVED], true) || $balance <= 0) {
                return $this->flag($transaction, 'refundable', 'The fee was already ' . ($fee->status === Fee::STATUS_WAIVED ? 'waived' : 'paid') . ' when this payment arrived.');
            }

            $credit = min((float) $transaction->fee_amount, $balance);
            $over = round((float) $transaction->fee_amount - $credit, 2);
            $surcharge = (float) $transaction->charged_amount - (float) $transaction->fee_amount;

            $payment = $this->fees->recordOnlinePayment($fee, $credit, [
                'method' => $this->methodFor($transaction->medium),
                'payment_date' => $this->providerDate($status['dateConfirmed'] ?? null),
                'reference' => $transaction->trans_id,
                'notes' => 'Paid online via Fapshi. Ref ' . $transaction->trans_id
                    . ($transaction->financial_trans_id ? ' / operator ' . $transaction->financial_trans_id : '')
                    . '. Charged ' . number_format((float) $transaction->charged_amount) . ' FCFA'
                    . ($surcharge > 0 ? ' (fee ' . number_format((float) $transaction->fee_amount) . ' + commission ' . number_format($surcharge) . ')' : '') . '.'
                    . ($over > 0 ? ' ' . number_format($over) . ' FCFA more than the remaining balance: refund due.' : ''),
            ]);

            $transaction->fill([
                'status' => 'successful',
                'fee_payment_id' => $payment->id,
                'confirmed_at' => now(),
                'failure_reason' => $over > 0 ? 'Overpaid by ' . number_format($over) . ' FCFA (the balance dropped meanwhile): refund due.' : null,
            ])->save();
            if ($over > 0) {
                Log::warning('Fapshi fee payment overpaid', ['external_id' => $transaction->external_id, 'over' => $over]);
            }

            return $this->result(true, true, 'successful', 'Payment confirmed.', $payment);
        });

        if ($result['credited'] && $result['synced']) {
            $this->notifyPaid($transaction->refresh());
        }

        return $result;
    }

    protected function notifyPaid(FapshiTransaction $transaction): void
    {
        try {
            $fee = $transaction->fee()->first();
            $fellow = $transaction->fellow()->first();
            if (!$fee || !$fellow) {
                return;
            }
            $cleared = $fee->billable_type === \App\Models\WeeklyStanding::class && $fee->status === Fee::STATUS_PAID;
            $note = Notification::send($fellow, Notification::TYPE_ACHIEVEMENT, '✅ Payment received',
                'We received your Mobile Money payment of ' . number_format((float) $transaction->charged_amount) . ' FCFA for "' . $fee->title . '".'
                . ($cleared ? ' Your penalty is paid: if nothing else is owed, the hold is lifted and you can start and submit activities again.' : '')
                . ((float) $fee->balance > 0 && $fee->status !== Fee::STATUS_WAIVED ? ' ' . number_format((float) $fee->balance) . ' FCFA is still left to pay on this fee.' : ''),
                ['action_url' => route('fees.show', $fee), 'action_label' => 'See the receipt', 'data' => ['payment_id' => $transaction->fee_payment_id]]);
            $whatsapp = app(\App\Services\WhatsApp\Notices::class);
            $whatsapp->drop("fee:{$fee->id}", $fellow); // a reminder that still waits is no longer true
            $whatsapp->follow($note, 'payment_received', [number_format((float) $transaction->charged_amount, 0, '.', ' '), $fee->quiet_title], ['subject' => "payment:{$transaction->fee_payment_id}"]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function recordUnsuccessful(FapshiTransaction $transaction, string $providerStatus, array $status): array
    {
        $mapped = ['FAILED' => 'failed', 'EXPIRED' => 'expired', 'PENDING' => 'pending', 'CREATED' => 'created'][$providerStatus] ?? 'pending';
        if ($mapped === 'created' && $transaction->linkHasExpired()) {
            $mapped = 'expired';
        }
        $transaction->status = $mapped;
        if (in_array($mapped, ['failed', 'expired'], true)) {
            $transaction->failure_reason = Str::limit((string) ($status['reason'] ?? ($mapped === 'failed'
                ? 'The mobile money operator reported the payment as failed.'
                : 'The payment link passed its 24-hour life without being paid.')), 250, '');
            $transaction->confirmed_at = now();
        }
        $transaction->save();

        return $this->result(true, false, $mapped, match ($mapped) {
            'failed' => 'The payment did not go through. No money was taken. You can try again.',
            'expired' => 'This payment link has expired. Start a new payment.',
            default => 'The payment is not complete yet. If you approved it on your phone, it can take a minute.',
        });
    }

    protected function flag(FapshiTransaction $transaction, string $status, string $reason): array
    {
        Log::warning('Fapshi fee payment needs attention', ['external_id' => $transaction->external_id, 'flag' => $status, 'reason' => $reason]);
        $transaction->fill(['status' => $status, 'failure_reason' => Str::limit($reason, 250, ''), 'confirmed_at' => now()])->save();

        return $this->result(true, false, $status, $status === 'refundable'
            ? 'This payment was not needed (the fee was already settled). The team will refund you.'
            : 'This payment could not be matched to what you owe. The team has been alerted and will contact you.');
    }

    protected function markFailed(FapshiTransaction $transaction, string $reason): void
    {
        $transaction->update(['status' => 'failed', 'failure_reason' => Str::limit($reason, 250, ''), 'confirmed_at' => now()]);
    }

    protected function methodFor(?string $medium): string
    {
        $medium = strtolower((string) $medium);

        return match (true) {
            str_contains($medium, 'orange') => FeePayment::METHOD_ORANGE_MONEY,
            str_contains($medium, 'mobile') || str_contains($medium, 'mtn') => FeePayment::METHOD_MTN_MOMO,
            default => FeePayment::METHOD_MOBILE_MONEY,
        };
    }

    protected function providerDate(mixed $value): Carbon
    {
        try {
            return filled($value) ? Carbon::parse($value) : now();
        } catch (\Throwable) {
            return now();
        }
    }

    protected function result(bool $synced, bool $credited, string $status, string $message, ?FeePayment $payment = null): array
    {
        return compact('synced', 'credited', 'status', 'message', 'payment');
    }

    protected function refuse(string $error): array
    {
        return ['ok' => false, 'error' => $error];
    }
}
