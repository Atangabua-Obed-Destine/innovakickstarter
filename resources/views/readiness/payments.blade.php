@extends('layouts.app')
@section('title', 'Test payments · ' . $programme->name)
@section('content')
@php $input = 'bg-dark-800 border border-dark-600 rounded-lg px-2 py-1 text-white text-xs focus:border-primary-500'; @endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'payments'])
    <div class="grid gap-3 sm:grid-cols-3">
        <div class="card p-4"><p class="text-dark-400 text-xs">Pending refunds</p><p class="text-2xl font-bold text-white">{{ number_format($payments->where('refund_status', 'pending')->sum('amount')) }} <span class="text-sm text-dark-400">FCFA · {{ $payments->where('refund_status', 'pending')->count() }}</span></p></div>
        <div class="card p-4"><p class="text-dark-400 text-xs">Refunded</p><p class="text-2xl font-bold text-green-400">{{ number_format($payments->where('refund_status', 'refunded')->sum('amount')) }} <span class="text-sm text-dark-400">FCFA</span></p></div>
        <div class="card p-4"><p class="text-dark-400 text-xs">Mobile Money fees (not refunded)</p><p class="text-2xl font-bold text-white">{{ number_format($payments->sum('fee')) }} <span class="text-sm text-dark-400">FCFA</span></p></div>
    </div>
    <p class="text-dark-400 text-sm">Refunds are sent by hand from E-RIDE's MoMo or Fapshi account to the phone that paid. Tick each line with the refund reference. Totals per phone are shown so one transfer can cover several payments.</p>

    <div class="card p-4 overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="text-dark-400 text-left"><th class="py-1 pr-3">Date</th><th class="pr-3">Tester</th><th class="pr-3">Phone</th><th class="pr-3">App</th><th class="pr-3">Trip/order</th><th class="pr-3">Fapshi ref</th><th class="pr-3">Amount</th><th>Refund</th></tr></thead>
            <tbody>
            @forelse($payments as $p)
                <tr class="border-t border-dark-700 text-dark-200">
                    <td class="py-2 pr-3">{{ $p->paid_on->format('j M') }}</td>
                    <td class="pr-3">{{ $p->member->user->name }}</td>
                    <td class="pr-3">{{ $p->payer_phone }}</td>
                    <td class="pr-3">{{ $p->app?->name ?? '—' }}</td>
                    <td class="pr-3">{{ $p->trip_ref }}</td>
                    <td class="pr-3">{{ $p->provider_ref }}</td>
                    <td class="pr-3">{{ number_format($p->amount) }}</td>
                    <td>
                        @if($canSettle)
                            <form method="POST" action="{{ route('readiness.payments.refund', [$programme, $p]) }}" class="flex flex-wrap gap-1 items-center">
                                @csrf
                                <select name="refund_status" class="{{ $input }}">@foreach(['pending' => 'Pending', 'refunded' => 'Refunded', 'not_needed' => 'Not needed'] as $k => $l)<option value="{{ $k }}" @selected($p->refund_status === $k)>{{ $l }}</option>@endforeach</select>
                                <input name="refund_ref" value="{{ $p->refund_ref }}" class="{{ $input }}" style="width: 120px" placeholder="Refund ref">
                                <button class="text-primary-400 text-xs">Save</button>
                            </form>
                            @if($p->refunded_at)<p class="text-dark-500 text-xs">{{ $p->refunder?->name }} · {{ $p->refunded_at->format('j M') }}</p>@endif
                        @else
                            {{ ['pending' => 'Pending', 'refunded' => 'Refunded', 'not_needed' => 'Not needed'][$p->refund_status] }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-4 text-dark-400">No test payments logged yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @php $byPhone = $payments->where('refund_status', 'pending')->groupBy('payer_phone'); @endphp
    @if($byPhone->isNotEmpty())
        <div class="card p-4">
            <p class="text-white font-semibold">To send back, per phone</p>
            <div class="mt-2 space-y-1 text-sm">@foreach($byPhone as $phone => $rows)<p class="text-dark-200">{{ $phone }} ({{ $rows->first()->member->user->name }}): <b class="text-white">{{ number_format($rows->sum('amount')) }} FCFA</b> · {{ $rows->count() }} {{ Str::plural('payment', $rows->count()) }}</p>@endforeach</div>
        </div>
    @endif
</div>
@endsection
