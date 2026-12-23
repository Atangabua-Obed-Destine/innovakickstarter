{{-- Telling the team about a payment: how much, how, when, and the picture (component "receipt" in resources/js/portal/me.js). --}}
@extends('layouts.app')

@section('title', 'Send a receipt')
@section('crumb', 'Send a receipt')
@section('deep', '1')

@php
    use App\Support\Portal;
    $parts = $fee->plan_type === \App\Models\Fee::PLAN_INSTALLMENTS ? $fee->installments->filter(fn ($p) => $p->balance > 0) : collect();
    $part = $parts->firstWhere('id', old('installment_id', $preselectedInstallment));
    $cfg = ['amount' => (int) old('amount', ceil(($part ?? $parts->first())?->balance ?? $fee->balance)), 'method' => old('method', ''), 'day' => old('payment_date', today()->toDateString()), 'part' => (string) ($part?->id ?? ''), 'balance' => (int) ceil($fee->balance)];
@endphp

@section('content')
<form action="{{ route('fees.upload.store', $fee) }}" method="POST" enctype="multipart/form-data" class="page page--form" x-data="receipt({{ Js::from($cfg) }})" @submit="sending = true" @paste.window="paste($event)">
    @csrf
    <header class="ph"><div><h1>Send a receipt</h1><p>For {{ $fee->title }}. You owe {{ Portal::money($fee->balance) }}.</p></div></header>
    @if($errors->any())<div class="note note--bad" role="alert">@include('portal.i', ['i' => 'alert'])<div>@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div></div>@endif

    <section class="box ask-for">
        <h2>Your receipt</h2>
        <p class="muted">A screenshot of the message is fine. The amount and the reference must be easy to read.</p>
        <label class="dropbox" :class="over && 'is-over'" x-show="!files.length" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; one($event.dataTransfer.files)">
            <input type="file" name="receipt_file" x-ref="files" class="sr" accept=".jpg,.jpeg,.png,.pdf" @change="one($event.target.files)">
            @include('portal.i', ['i' => 'camera', 'ic' => 'i--l'])<span><b>Choose the picture</b><span class="only-mouse"> or drop it here</span><small>JPG, PNG or PDF, 5 MB at most</small></span></label>
        <template x-for="x in files" :key="x.name"><figure class="slip"><template x-if="x.see"><img :src="x.see" alt="Your receipt"></template><figcaption><b x-text="x.name"></b><small x-text="x.size"></small><button type="button" class="b b--s" @click="drop(0)">Choose another one</button></figcaption></figure></template>
        <p class="tells is-no" x-show="note" x-cloak x-text="note"></p>
    </section>

    <section class="box ask-for">
        <h2>What you paid</h2>
        @if($parts->isNotEmpty())
            <fieldset class="kinds"><legend class="lab-l">For which part?</legend>
                <label class="chip chip--in"><input type="radio" name="installment_id" value="" x-model="part" @change="amount = {{ (int) ceil($parts->first()->balance) }}">The next open one</label>
                @foreach($parts as $p)<label class="chip chip--in"><input type="radio" name="installment_id" value="{{ $p->id }}" x-model="part" @change="amount = {{ (int) ceil($p->balance) }}">Part {{ $p->sequence }}: {{ number_format($p->balance) }}</label>@endforeach</fieldset>
        @endif
        <div class="pair"><div><label class="lab-l" for="rc-n">Amount</label><span class="payin__f"><input id="rc-n" class="field fig" type="number" name="amount" min="1" step="1" inputmode="numeric" required x-model="amount"><i>FCFA</i></span></div>
            <div><label class="lab-l" for="rc-d">Day of the payment</label><input id="rc-d" class="field" type="date" name="payment_date" max="{{ today()->toDateString() }}" required x-model="day"></div></div>
        <fieldset class="kinds"><legend class="lab-l">How did you pay?</legend>
            @foreach(\App\Models\FeePayment::paymentMethods() as $value => $label)<label class="chip chip--in"><input type="radio" name="method" value="{{ $value }}" required x-model="method">{{ $value === 'cash' ? 'Cash at the office' : $label }}</label>@endforeach</fieldset>
        <div class="pair"><div x-show="method !== 'cash'"><label class="lab-l" for="rc-r">Reference of the payment</label><input id="rc-r" class="field" name="reference" maxlength="100" value="{{ old('reference') }}" placeholder="In the message of the payment"></div>
            <div><label class="lab-l" for="rc-t">Anything the team should know?</label><input id="rc-t" class="field" name="notes" maxlength="500" value="{{ old('notes') }}" placeholder="You can leave this empty"></div></div>
    </section>

    <div class="saver"><p x-text="missing || 'You sent ' + fcfa(amount) + '. Ready to go to the team.'">Add the picture and the amount.</p><a class="b" href="{{ route('fees.show', $fee) }}">Cancel</a><button class="b b--main" :disabled="!!missing || sending" x-text="sending ? 'Sending…' : 'Send it to the team'">Send it to the team</button></div>
</form>
@endsection
