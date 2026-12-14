@extends('layouts.app')

@section('title', 'Online payments')

@section('content')
<div class="space-y-6">
    <div>
        <nav class="text-sm text-dark-400 mb-2">
            <a href="{{ route('admin.fees.index') }}" class="hover:text-white">Fee Reports</a>
            <span class="mx-2">›</span><span class="text-dark-300">Online payments</span>
        </nav>
        <h1 class="text-2xl font-bold text-white">Online payments (Mobile Money via Fapshi)</h1>
        <p class="text-dark-400 mt-1">
            Fellows pay from the fee page; each payment is confirmed with Fapshi (on return, by webhook, and every 5 minutes) and credited with a receipt automatically.
            Nothing here needs approving, except the rows marked <strong class="text-amber-300">Refund due</strong> or <strong class="text-red-300">Needs checking</strong>.
        </p>
    </div>

    @foreach(['success' => 'green', 'warning' => 'amber'] as $key => $color)
        @if(session($key))
            <div class="bg-{{ $color }}-500/10 border border-{{ $color }}-500/30 rounded-lg p-4 text-{{ $color }}-400">{{ session($key) }}</div>
        @endif
    @endforeach

    <div class="card p-4 text-sm {{ $blocker ? 'border border-amber-500/30' : '' }}">
        @if($blocker)
            <p class="text-amber-300">Fellows cannot pay online right now: {{ $blocker }}
                <a href="{{ route('admin.integrations.index') }}#fapshi" class="underline">Open Integrations → Fapshi</a></p>
        @else
            <p class="text-green-400">Online payment is on ({{ $environment === 'live' ? 'live: real money' : 'sandbox: test money only' }}).</p>
        @endif
        @unless($hasWebhookSecret)
            <p class="text-dark-400 mt-1">No webhook secret set: payments are confirmed when the fellow returns or by the 5-minute check.</p>
        @endunless
    </div>

    <div class="flex flex-wrap gap-2 text-sm">
        @php
            $tabs = ['' => 'All', 'attention' => 'Needs a person', 'successful' => 'Paid', 'pending' => 'Waiting', 'created' => 'Link opened', 'failed' => 'Failed', 'expired' => 'Expired'];
        @endphp
        @foreach($tabs as $value => $label)
            @php
                $n = match ($value) {
                    '' => $counts->sum('n'),
                    'attention' => $counts->only(\App\Models\FapshiTransaction::NEEDS_ATTENTION_STATUSES)->sum('n'),
                    default => $counts[$value]->n ?? 0,
                };
            @endphp
            <a href="{{ route('admin.fees.online', $value ? ['status' => $value] : []) }}"
               class="px-3 py-1.5 rounded-lg border {{ (string) $filter === $value ? 'border-primary-500 text-white bg-primary-500/10' : 'border-dark-700 text-dark-300 bg-dark-800' }}">
                {{ $label }} <span class="text-dark-400">{{ $n }}</span>
            </a>
        @endforeach
        @if($counts->has('successful'))
            <span class="ml-auto text-dark-400 self-center">Received: <strong class="text-white">{{ number_format((float) $counts['successful']->received) }} FCFA</strong></span>
        @endif
    </div>

    <div class="card overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-dark-700 text-dark-400 text-xs uppercase">
                    <th class="p-3">Started</th>
                    <th class="p-3">Fellow</th>
                    <th class="p-3">Fee</th>
                    <th class="p-3 text-right">Charged</th>
                    <th class="p-3">Status</th>
                    <th class="p-3">Reference</th>
                    <th class="p-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $t)
                    <tr class="border-b border-dark-700/50 align-top">
                        <td class="p-3 text-dark-300 whitespace-nowrap">{{ $t->created_at->format('M j, H:i') }}
                            @if($t->environment !== 'live')<span class="text-amber-400 text-xs">test</span>@endif</td>
                        <td class="p-3 text-white">{{ $t->fellow?->name ?? '—' }}</td>
                        <td class="p-3">
                            @if($t->fee)<a href="{{ route('admin.fees.show', $t->fee_id) }}" class="text-primary-400 hover:underline">{{ $t->fee->title }}</a>@else — @endif
                        </td>
                        <td class="p-3 text-right text-white whitespace-nowrap">{{ number_format((float) $t->charged_amount) }}
                            @if($t->amount_received !== null && (float) $t->amount_received !== (float) $t->charged_amount)
                                <div class="text-xs text-dark-400">received {{ number_format((float) $t->amount_received) }}</div>
                            @endif
                        </td>
                        <td class="p-3">
                            <span class="badge bg-{{ $t->status_color }}-600/20 text-{{ $t->status_color }}-400 border-{{ $t->status_color }}-500/30">{{ $t->status_label }}</span>
                            @if($t->failure_reason)<div class="text-xs text-dark-400 mt-1 max-w-xs">{{ $t->failure_reason }}</div>@endif
                        </td>
                        <td class="p-3 font-mono text-xs text-dark-300">
                            {{ $t->trans_id ?? $t->external_id }}
                            @if($t->financial_trans_id)<div>op: {{ $t->financial_trans_id }}</div>@endif
                            @if($t->feePayment)<div class="text-green-400">{{ $t->feePayment->receipt_number }}</div>@endif
                        </td>
                        <td class="p-3">
                            @if($t->isOpen() && $t->trans_id)
                                <form method="POST" action="{{ route('admin.fees.online.check', $t) }}">
                                    @csrf
                                    <button class="btn btn-outline py-1 px-3 text-xs">Check now</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-6 text-center text-dark-400">No online payments yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $transactions->links() }}
</div>
@endsection
