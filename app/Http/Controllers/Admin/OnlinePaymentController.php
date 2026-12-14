<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FapshiTransaction;
use App\Services\Payment\FapshiClient;
use App\Services\Payment\FeeGatewayPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin view of online (Fapshi) fee payments: what came in, what is still
 * open, and what needs a person (refund due, amount mismatch).
 */
class OnlinePaymentController extends Controller
{
    public function index(Request $request, FapshiClient $client): View
    {
        $filter = $request->query('status');
        $transactions = FapshiTransaction::with(['fellow:id,name,email', 'fee:id,title,reference', 'feePayment:id,receipt_number'])
            ->when($filter === 'attention', fn ($q) => $q->whereIn('status', FapshiTransaction::NEEDS_ATTENTION_STATUSES))
            ->when($filter && $filter !== 'attention', fn ($q) => $q->where('status', $filter))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $counts = FapshiTransaction::selectRaw('status, count(*) as n, sum(amount_received) as received')
            ->groupBy('status')->get()->keyBy('status');

        return view('admin.fees.online', [
            'transactions' => $transactions,
            'counts' => $counts,
            'filter' => $filter,
            'blocker' => $client->blocker(),
            'environment' => $client->environment(),
            'hasWebhookSecret' => $client->hasWebhookSecret(),
        ]);
    }

    /** Ask Fapshi now instead of waiting for the 5-minute check. */
    public function check(FapshiTransaction $transaction, FeeGatewayPayment $gateway): RedirectResponse
    {
        $result = $gateway->syncFromProvider($transaction);

        return back()->with($result['credited'] ? 'success' : 'warning', $transaction->external_id . ': ' . $result['message']);
    }
}
