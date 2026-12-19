<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\FapshiTransaction;
use App\Models\Fee;
use App\Services\Payment\FapshiClient;
use App\Services\Payment\FeeGatewayPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Fellows paying a fee online with Mobile Money (Fapshi), and Fapshi's webhook.
 */
class FapshiController extends Controller
{
    public function __construct(
        protected FeeGatewayPayment $gateway,
        protected FapshiClient $client,
    ) {}

    /** Start a payment and send the fellow to Fapshi's checkout page. */
    public function initiate(Request $request, Fee $fee): RedirectResponse
    {
        abort_unless((int) $fee->fellow_id === (int) $request->user()->id, 403);

        // Fellows may pay part of a fee; no amount means the whole balance.
        $request->validate(['amount' => ['nullable', 'integer', 'min:1']], [
            'amount.integer' => 'Enter the amount in whole francs, without spaces or dots.',
        ]);
        $amount = $request->filled('amount') ? (int) $request->input('amount') : null;

        $result = $this->gateway->initiate($fee, $request->user(), $amount);
        if (!$result['ok']) {
            return redirect()->route('fees.show', $fee)->with('warning', $result['error'])->withInput();
        }

        return redirect()->away($result['link']);
    }

    /** Where Fapshi sends the fellow back. Asks Fapshi for the real status. */
    public function return(Request $request, FapshiTransaction $transaction): View
    {
        abort_unless((int) $transaction->fellow_id === (int) $request->user()->id, 404);

        $result = $this->gateway->syncFromProvider($transaction);
        $transaction->refresh()->load('fee', 'feePayment');

        return view('fellow.fees.online-return', [
            'transaction' => $transaction,
            'fee' => $transaction->fee,
            'result' => $result,
            'onHold' => app(\App\Services\StandingService::class)->onHold($request->user()),
        ]);
    }

    /**
     * Fapshi's webhook. Unsigned, sent once, so it only triggers a re-check
     * of payment-status; its own claims are never trusted. Always 200 for a
     * genuine call so Fapshi does not think we are down.
     */
    public function webhook(Request $request): JsonResponse
    {
        if (!$this->client->webhookSecretMatches($request->header('x-wh-secret'))) {
            Log::warning('Fapshi webhook rejected: wrong or missing x-wh-secret', ['ip' => $request->ip()]);

            return response()->json(['ok' => false], 403);
        }

        $transId = (string) $request->input('transId');
        $externalId = (string) $request->input('externalId');
        $transaction = match (true) {
            $transId !== '' => FapshiTransaction::where('trans_id', $transId)->first(),
            $externalId !== '' => FapshiTransaction::where('external_id', $externalId)->first(),
            default => null,
        };

        if (!$transaction) {
            Log::warning('Fapshi webhook for an unknown transaction', ['trans_id' => $transId, 'external_id' => $externalId]);

            return response()->json(['ok' => true]);
        }

        $result = $this->gateway->syncFromProvider($transaction);

        return response()->json(['ok' => true, 'status' => $result['status']]);
    }
}
