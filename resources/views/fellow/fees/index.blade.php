{{-- What the fellow owes, when, and how to pay it. --}}
@extends('layouts.app')

@section('title', 'Fees')

@php
    use App\Models\Fee;
    use App\Support\Portal;
    $owed = $fees->filter(fn ($f) => $f->balance > 0 && !in_array($f->status, [Fee::STATUS_WAIVED, Fee::STATUS_PAID], true))->sortBy('final_due_date')->values();
    $over = $fees->diff($owed)->values();
    $due = fn ($f) => \App\Services\CurriculumPageService::dueIn($f->final_due_date->copy()->endOfDay()) ?? 'Was due on ' . $f->final_due_date->format('j F');
    $all = (float) $owed->sum('amount_total'); $paid = (float) $owed->sum('amount_paid');
@endphp

@section('content')
<div class="page page--mid">
    <header class="ph"><div><h1>Fees</h1><p>What is open, and what is settled. You can pay in parts.</p></div></header>

    @if($locked)
        @php $sent = $fees->flatMap->payments->where('status', \App\Models\FeePayment::STATUS_SUBMITTED)->isNotEmpty(); @endphp
        <div class="note note--bad">@include('portal.i', ['i' => 'lock'])<div><p><b>Your lessons are closed for now</b></p><p>{{ $sent ? 'A fee is past its date. The team has your receipt: when they have checked it, everything opens again and nothing is lost.' : 'A fee is past its date. Pay it, or send your receipt, and everything opens again. Nothing you did is lost.' }} <a class="text-link" href="{{ route('help.index') }}">You cannot pay now? Write to the team</a></p></div></div>
    @endif

    @if($owed->isNotEmpty())
        <section class="box owe">
            <div><p class="faint">{{ $owed->count() === 1 ? $owed[0]->title : $owed->count() . ' open fees together' }}</p><p class="owe__n fig">{{ Portal::money($summary['outstanding']) }}</p>
                <p class="muted">{{ $paid > 0 ? Portal::money($paid) . ' of ' . Portal::money($all) . ' is paid.' : 'Nothing is paid yet.' }} {{ $due($owed[0]) }}{{ $owed->count() > 1 ? ' for the first one.' : '.' }}</p>
                @if($all > 0)<span class="meter" style="--v:{{ round(100 * $paid / $all) }}%"><i></i></span>@endif</div>
            @if($owed->count() === 1)<div class="acts"><a class="b b--main b--l" href="{{ $payOnline ? route('fees.show', $owed[0]) : route('fees.upload', $owed[0]) }}">{{ $payOnline ? 'Pay with Mobile Money' : 'Send my receipt' }}</a><a class="b b--l" href="{{ route('fees.show', $owed[0]) }}">Details</a></div>@endif
        </section>
        @if($owed->count() > 1)
            <section class="box"><ul class="rows">@foreach($owed as $f)
                <li><div class="rows__r rows__r--pay"><span class="rows__i">@include('portal.i', ['i' => 'wallet'])</span><a class="rows__t" href="{{ route('fees.show', $f) }}"><b>{{ $f->title }}</b><small @class(['is-late' => $f->is_overdue])>{{ $due($f) }}</small></a><span class="rows__e"><b class="fig">{{ Portal::money($f->balance) }}</b></span><a class="b b--s" href="{{ $payOnline ? route('fees.show', $f) : route('fees.upload', $f) }}">{{ $payOnline ? 'Pay' : 'Send a receipt' }}</a></div></li>
            @endforeach</ul></section>
        @endif
    @else
        <div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'fee', 'full' => true])</div><h2>{{ $fees->isEmpty() ? 'No fees' : 'You owe nothing' }}</h2><p>{{ $fees->isEmpty() ? 'When there is something to pay, it stands here and you get a notification.' : 'Everything is settled. Your receipts are below.' }}</p></div>
    @endif

    @if($over->isNotEmpty())
        <section class="box"><div class="box__head"><h2>Settled</h2></div><ul class="rows">@foreach($over as $f)
            <li><a class="rows__r" href="{{ route('fees.show', $f) }}"><span class="rows__i is-done">@include('portal.i', ['i' => 'check'])</span><span class="rows__t"><b>{{ $f->title }}</b><small>{{ $f->status === Fee::STATUS_WAIVED ? 'You do not have to pay this one' : 'Paid: ' . Portal::money($f->amount_paid) }}</small></span><span class="state s-done">{{ $f->status === Fee::STATUS_WAIVED ? 'Waived' : 'Paid' }}</span>@include('portal.i', ['i' => 'arrow'])</a></li>
        @endforeach</ul></section>
    @endif
</div>
@endsection
