@extends('layouts.app')

@section('title', 'Mobile Money payment')

@section('content')
@php
    $status = $transaction->status;
    $tone = match ($status) {
        'successful' => ['border-green-500/40', 'text-green-400', '✅', 'Payment received'],
        'failed' => ['border-red-500/40', 'text-red-400', '✗', 'The payment did not go through'],
        'expired' => ['border-dark-600', 'text-dark-300', '⌛', 'This payment link expired'],
        'refundable' => ['border-amber-500/40', 'text-amber-300', '!', 'Payment not needed'],
        'mismatched' => ['border-amber-500/40', 'text-amber-300', '!', 'We need to check this payment'],
        default => ['border-primary-500/40', 'text-primary-300', '…', 'Waiting for confirmation'],
    };
@endphp
<div class="max-w-2xl mx-auto space-y-6" @if($transaction->isOpen()) x-data x-init="setTimeout(() => window.location.reload(), 15000)" @endif>
    <nav class="text-sm text-dark-400">
        <a href="{{ route('fees.index') }}" class="hover:text-white">My Fees</a>
        @if($fee)<span class="mx-2">›</span><a href="{{ route('fees.show', $fee) }}" class="hover:text-white">{{ $fee->title }}</a>@endif
    </nav>

    <div class="card p-6 border {{ $tone[0] }}">
        <h1 class="text-xl font-bold {{ $tone[1] }}">{{ $tone[2] }} {{ $tone[3] }}</h1>
        <p class="text-dark-200 mt-2">{{ $result['message'] }}</p>

        <dl class="mt-5 grid grid-cols-2 gap-3 text-sm">
            <dt class="text-dark-400">Amount</dt>
            <dd class="text-white">{{ number_format((float) $transaction->charged_amount) }} FCFA</dd>
            <dt class="text-dark-400">For</dt>
            <dd class="text-white">{{ $fee?->title ?? '—' }}</dd>
            <dt class="text-dark-400">Payment reference</dt>
            <dd class="text-white font-mono">{{ $transaction->trans_id ?? $transaction->external_id }}</dd>
            @if($transaction->feePayment)
                <dt class="text-dark-400">Receipt number</dt>
                <dd class="text-white font-mono">{{ $transaction->feePayment->receipt_number }}</dd>
            @endif
        </dl>

        @if($status === 'successful')
            <p class="text-dark-300 text-sm mt-5">
                @if($fee && $fee->balance > 0 && $fee->status !== \App\Models\Fee::STATUS_WAIVED)
                    You paid part of this fee. <strong class="text-white">{{ number_format((float) $fee->balance) }} FCFA</strong> is still left to pay; you can pay it from the fee page whenever you are ready.
                    @if($fee->billable_type === \App\Models\WeeklyStanding::class) The hold stays until the whole penalty is paid. @endif
                @elseif($onHold)
                    You still have another penalty to pay before the hold is lifted.
                @elseif($fee?->billable_type === \App\Models\WeeklyStanding::class)
                    The hold is lifted: you can start and submit activities again.
                @endif
            </p>
        @elseif($transaction->isOpen())
            <p class="text-dark-400 text-sm mt-5">
                If you have approved the payment on your phone, wait here: this page checks again every 15 seconds.
                You can also leave: we keep checking and send you a notification when it is confirmed.
                Do not pay a second time while this one is waiting.
            </p>
        @elseif(in_array($status, ['refundable', 'mismatched'], true))
            <p class="text-dark-400 text-sm mt-5">Keep the payment reference above. The team can see this payment and will contact you.</p>
        @endif

        <div class="flex flex-wrap gap-3 mt-6">
            @if($transaction->feePayment)
                <a href="{{ route('fees.receipt', $transaction->feePayment) }}" target="_blank" class="btn btn-primary">See the receipt</a>
            @endif
            @if($transaction->isOpen() && $transaction->payment_link && !$transaction->linkHasExpired())
                <a href="{{ $transaction->payment_link }}" class="btn btn-outline" rel="noopener">Back to the payment page</a>
            @endif
            @if($fee && in_array($status, ['failed', 'expired'], true) && $fee->balance > 0)
                <a href="{{ route('fees.show', $fee) }}" class="btn btn-primary">Try again</a>
            @endif
            @if($fee)
                <a href="{{ route('fees.show', $fee) }}" class="btn btn-outline">Back to the fee</a>
            @endif
            @if($fee?->billable_type === \App\Models\WeeklyStanding::class)
                <a href="{{ route('standing.show') }}" class="btn btn-outline">My weekly bar</a>
            @endif
        </div>
    </div>
</div>
@endsection
