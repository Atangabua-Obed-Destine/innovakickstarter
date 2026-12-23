{{-- One fee: pay it (component "paying" in resources/js/portal/me.js) or send a receipt, the plan, and every payment. --}}
@extends('layouts.app')

@section('title', $fee->title)
@section('crumb', $fee->title)
@section('deep', '1')

@php
    use App\Models\Fee;
    use App\Models\FeePayment;
    use App\Support\Portal;
    $waived = $fee->status === Fee::STATUS_WAIVED;
    $owes = $fee->balance > 0 && !$waived;
    $online = $online ?? [];
    $can = $online['available'] ?? false;
    $penalty = $fee->billable_type === \App\Models\WeeklyStanding::class;
    $dues = \App\Services\CurriculumPageService::dueIn($fee->final_due_date->copy()->endOfDay()) ?? 'Was due on ' . $fee->final_due_date->format('j F');
    $checking = $fee->payments->where('status', FeePayment::STATUS_SUBMITTED);
    $pay = [FeePayment::STATUS_VERIFIED => ['s-done', 'Received', 'check'], FeePayment::STATUS_REJECTED => ['s-back', 'Not accepted', 'back'], FeePayment::STATUS_SUBMITTED => ['s-wait', 'Being checked', 'clock']];
    $half = $can ? (int) (floor($online['balance'] / 2 / 100) * 100) : 0;
@endphp

@section('content')
<div class="page">
    <header class="ph"><div>@if($penalty)<p class="faint">From the weekly bar</p>@endif<h1>{{ $fee->title }}</h1></div>
        <div class="ph__go"><span class="state {{ $owes ? ($fee->is_overdue ? 's-back' : 's-go') : 's-done' }}">{{ $waived ? 'Waived' : ($owes ? $dues : 'Paid') }}</span></div></header>

    <div class="two">
        <div>
            @if($waived)
                <div class="note note--info">@include('portal.i', ['i' => 'check'])<div><p><b>You do not have to pay this fee.</b></p><p>The team waived it.</p></div></div>
            @elseif(!$owes)
                <section class="box endcard"><div><h2>All paid</h2><p class="muted">{{ Portal::money($fee->amount_paid) }}. Your receipts are below.</p></div><span class="endcard__k" aria-hidden="true">@include('landing.kick', ['id' => 'fp', 'full' => true])</span></section>
            @endif

            @if($checking->isNotEmpty() && $owes)
                <div class="note note--info">@include('portal.i', ['i' => 'clock'])<div><p><b>{{ Portal::money($checking->sum('amount')) }} is being checked</b></p><p>The team compares your receipt with the money that came in. The balance changes when they are done.</p></div></div>
            @endif

            @if($can)
                <section class="box ask-for payin" x-data="paying({{ Js::from(['amount' => (int) old('amount', $online['balance']), 'balance' => $online['balance'], 'minimum' => $online['minimum'], 'percent' => (float) $online['surcharge_percent']]) }})">
                    <h2>Pay now with Mobile Money</h2>
                    <p class="muted">MTN Mobile Money or Orange Money. Pay everything, or only part of it now and the rest later. It is confirmed by itself, usually within a minute.@if($penalty) The hold is lifted when the whole penalty is paid.@endif</p>
                    @if($online['sandbox'])<p class="tells is-no">Test mode: no real money moves.</p>@endif
                    <form method="POST" action="{{ route('fees.online.pay', $fee) }}" @submit="if (problem) { $event.preventDefault(); return } busy = true">
                        @csrf
                        <label class="lab-l" for="pay-amount">How much do you want to pay now?</label>
                        <div class="payin__a"><span class="payin__f"><input id="pay-amount" class="field fig" type="number" name="amount" x-model="amount" min="{{ $online['minimum'] }}" max="{{ $online['balance'] }}" step="1" inputmode="numeric" required aria-describedby="pay-help"><i>FCFA</i></span>
                            <div class="chips"><button type="button" class="chip" :aria-pressed="n === {{ $online['balance'] }}" @click="amount = {{ $online['balance'] }}">All: {{ number_format($online['balance']) }}</button>@if($half >= $online['minimum'] && $half <= $online['largest_part'])<button type="button" class="chip" :aria-pressed="n === {{ $half }}" @click="amount = {{ $half }}">Half: {{ number_format($half) }}</button>@endif</div></div>
                        @error('amount')<p class="tells is-no" role="alert">{{ $message }}</p>@enderror
                        <p id="pay-help" class="tells" :class="problem ? 'is-no' : ''" x-text="problem || says">@if($online['surcharge'] > 0)You will pay {{ number_format($online['charge']) }} FCFA ({{ number_format($online['fee_amount']) }} FCFA + {{ number_format($online['surcharge']) }} FCFA payment commission).@endif</p>
                        <button class="b b--main b--l" :disabled="busy || !!problem" x-text="busy ? 'Opening the payment page…' : 'Pay ' + fcfa(charge)">Pay {{ number_format($online['charge']) }} FCFA</button>
                    </form>
                    @if($openLink)<p class="muted small-t">You started a payment {{ $openLink->created_at->diffForHumans() }}. <a class="text-link" href="{{ route('fees.online.return', $openLink) }}">See if it went through</a> before you pay again.</p>@endif
                </section>
            @endif

            @if($owes)
                <section class="box callout"><span class="rows__i">@include('portal.i', ['i' => 'paper'])</span><div><h2>{{ $checking->isNotEmpty() ? 'Paid more since then?' : ($can ? 'Paid another way?' : 'Did you pay already?') }}</h2><p>@if(!$can && ($online['gateway_on'] ?? false))Mobile Money is not available for this fee: {{ $online['blocker'] }} @endif Send a picture of your receipt, and the team takes it off what you owe.</p></div><a class="b {{ $can ? '' : 'b--main' }}" href="{{ route('fees.upload', $fee) }}">Send my receipt</a></section>
            @endif

            @if($fee->plan_type === Fee::PLAN_INSTALLMENTS && $fee->installments->isNotEmpty())
                <section class="box"><div class="box__head"><h2>In {{ $fee->installments->count() }} parts</h2></div>
                    <ul class="rows">@foreach($fee->installments as $p)
                        @php $ok = $p->balance <= 0; @endphp
                        <li><div class="rows__r rows__r--pay"><span class="rows__i {{ $ok ? 'is-done' : '' }}">@if($ok)@include('portal.i', ['i' => 'check'])@else<b>{{ $p->sequence }}</b>@endif</span>
                            <span class="rows__t"><b class="fig">{{ Portal::money($p->amount_due) }}</b><small @class(['is-late' => $p->is_overdue && !$waived])>{{ $ok ? 'Paid' : (($p->is_overdue ? 'Was due on ' : 'Before ') . $p->due_date->format('j F') . ($p->amount_paid > 0 ? ', ' . Portal::money($p->balance) . ' is left' : '')) }}</small></span>
                            @if(!$ok && !$waived)<a class="b b--s" href="{{ route('fees.upload', ['fee' => $fee, 'installment' => $p->id]) }}">Send a receipt</a>@endif</div></li>
                    @endforeach</ul></section>
            @endif

            @if($fee->payments->isNotEmpty())
                <section class="box"><div class="box__head"><h2>Your payments</h2></div>
                    <ul class="rows">@foreach($fee->payments as $p)
                        @php [$tone, $word, $icon] = $pay[$p->status] ?? ['', $p->status_label, 'clock']; @endphp
                        <li><div class="rows__r rows__r--pay"><span class="rows__i {{ $p->is_verified ? 'is-done' : '' }}">@include('portal.i', ['i' => $icon])</span>
                            <span class="rows__t"><b class="fig">{{ Portal::money($p->amount) }}</b><small>{{ $p->payment_date->format('j F Y') }}, {{ $p->method_label }}{{ $p->reference ? ', reference ' . $p->reference : '' }}</small>@if($p->is_rejected && $p->rejection_reason)<small class="is-late">{{ $p->rejection_reason }}</small>@endif</span>
                            @if($p->is_verified)<a class="b b--s" href="{{ route('fees.receipt', $p) }}" target="_blank">Receipt</a>@endif<span class="state {{ $tone }}">{{ $word }}</span></div></li>
                    @endforeach</ul></section>
            @endif
        </div>

        <aside>
            <section class="box box__in"><p class="faint small-t">{{ $owes ? 'Left to pay' : 'Paid' }}</p><p class="owe__n fig">{{ Portal::money($owes ? $fee->balance : $fee->amount_paid) }}</p>
                @if((float) $fee->amount_total > 0 && !$waived)<span class="meter" style="--v:{{ round(100 * min(1, $fee->amount_paid / $fee->amount_total)) }}%"><i></i></span>@endif
                <ul class="facts" style="margin-top:14px"><li><span>The whole fee</span><b class="fig">{{ Portal::money($fee->amount_total) }}</b></li><li><span>Paid so far</span><b class="fig">{{ Portal::money($fee->amount_paid) }}</b></li>@if(!$waived)<li><span>Pay before</span><b>{{ $fee->final_due_date->format('j F Y') }}</b></li>@endif</ul></section>
            @if($fee->description)<section class="box box__in"><h2 class="h2">What it is for</h2><p class="muted">{{ $fee->description }}</p></section>@endif
            @if($penalty)<section class="box"><ul class="rows"><li><a class="rows__r" href="{{ route('standing.show') }}"><span class="rows__i">@include('portal.i', ['i' => 'ruler'])</span><span class="rows__t"><b>Weekly bar</b><small>See how it was counted</small></span>@include('portal.i', ['i' => 'arrow'])</a></li></ul></section>
            @elseif($owes)<section class="box"><ul class="rows"><li><a class="rows__r" href="{{ route('help.index') }}"><span class="rows__i">@include('portal.i', ['i' => 'help'])</span><span class="rows__t"><b>Hard to pay in time?</b><small>{{ $locked || $fee->is_overdue ? 'Write to the team today' : 'Write to the team before the date' }}</small></span>@include('portal.i', ['i' => 'arrow'])</a></li></ul></section>@endif
        </aside>
    </div>
</div>
@endsection
