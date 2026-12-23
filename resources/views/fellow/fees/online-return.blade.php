{{-- Back from the payment page: what became of the money. While it is open, the page asks again every 15 seconds. --}}
@extends('layouts.app')

@section('title', 'Mobile Money payment')
@section('crumb', 'Mobile Money payment')
@section('deep', '1')

@php
    use App\Support\Portal;
    $status = $transaction->status;
    $open = $transaction->isOpen();
    $won = $status === 'successful';
    $head = ['successful' => 'Payment received', 'failed' => 'The payment did not go through', 'expired' => 'This payment page is closed', 'refundable' => 'This payment was not needed', 'mismatched' => 'We need to check this payment'][$status] ?? 'Waiting for your payment';
    $penalty = $fee?->billable_type === \App\Models\WeeklyStanding::class;
    $left = $fee && $fee->status !== \App\Models\Fee::STATUS_WAIVED ? (float) $fee->balance : 0;
@endphp

@section('content')
<div class="page page--mid" @if($open) x-data x-init="setTimeout(() => location.reload(), 15000)" @endif>
    <section class="box paid {{ $won ? 'is-won' : ($open ? 'is-open' : '') }}" @if($won) data-cheer="pay-{{ $transaction->id }}" @endif>
        <span class="paid__k" aria-hidden="true">@include('landing.kick', ['id' => 'ret', 'full' => true])</span>
        <h1>{{ $head }}</h1>
        <p class="owe__n fig">{{ Portal::money($transaction->charged_amount) }}</p>
        <p class="muted">{{ $open || $result['synced'] || in_array($status, ['refundable', 'mismatched'], true) ? $result['message'] : ($won ? 'It is on your fee.' : 'Nothing was added to your fee. Try again when you are ready.') }}</p>
        @if($won)
            @if($left > 0)<p>You paid part of this fee. <b>{{ Portal::money($left) }}</b> is left, and you can pay it whenever you are ready.@if($penalty) The hold stays until the whole penalty is paid.@endif</p>
            @elseif($onHold)<p>Another penalty is still open. The hold is lifted when that one is paid too.</p>
            @elseif($penalty)<p>The hold is lifted: you can start and send lessons again.</p>@endif
        @elseif($open)
            <p>Approve the payment on your phone, then wait here. This page looks again every 15 seconds. You can also leave: you get a notification when it is confirmed. Do not pay a second time meanwhile.</p>
            <span class="paid__w" aria-hidden="true"><i></i></span>
        @elseif(in_array($status, ['refundable', 'mismatched'], true))<p>Keep the reference below. The team sees this payment and writes to you.</p>@endif
        <div class="acts">
            @if($transaction->feePayment)<a class="b b--main" href="{{ route('fees.receipt', $transaction->feePayment) }}" target="_blank">See the receipt</a>@endif
            @if($open && $transaction->payment_link && !$transaction->linkHasExpired())<a class="b b--main" href="{{ $transaction->payment_link }}" rel="noopener">Back to the payment page</a>@endif
            @if($fee && in_array($status, ['failed', 'expired'], true) && $fee->balance > 0)<a class="b b--main" href="{{ route('fees.show', $fee) }}">Try again</a>@endif
            @if($won && !$onHold)<a class="b" href="{{ route('dashboard') }}">Go on with my day</a>@elseif($fee)<a class="b" href="{{ route('fees.show', $fee) }}">Back to the fee</a>@endif
        </div>
    </section>
    <ul class="facts paid__f"><li><span>For</span><b>{{ $fee?->title ?? 'A fee that was removed' }}</b></li><li><span>Reference</span><b class="fig">{{ $transaction->trans_id ?? $transaction->external_id }}</b></li>@if($transaction->feePayment)<li><span>Receipt number</span><b class="fig">{{ $transaction->feePayment->receipt_number }}</b></li>@endif</ul>
</div>
@endsection
