@extends('layouts.app')
@section('title', 'Sign-off · ' . $programme->name)
@section('content')
@php $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500'; @endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'signoff'])

    <div class="card p-6">
        <h2 class="text-white font-semibold text-lg">Results to sign</h2>
        <p class="text-dark-400 text-sm">Both parties sign before commercial operations start. Each signature stores a frozen copy of these results.</p>
        <div class="mt-3 space-y-2">
            @foreach($d['criteria'] as $c)
                <p class="text-sm {{ $c['met'] ? 'text-dark-200' : 'text-amber-300' }}">{{ $c['met'] ? '✅' : '❌' }} {{ $c['label'] }} <span class="text-dark-500">— {{ $c['detail'] }}</span></p>
            @endforeach
        </div>
        <a href="{{ route('readiness.results', $programme) }}" class="btn btn-secondary text-sm inline-block mt-4">⬇️ Download the full results (PDF)</a>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        @foreach(\App\Models\Readiness\Signoff::PARTIES as $key => $label)
            @php $s = $signoffs->get($key); @endphp
            <div class="card p-5">
                <p class="text-dark-400 text-xs uppercase tracking-wider">{{ $key === 'client' ? $programme->client_name : 'I-NNOVA' }}</p>
                @if($s)
                    <p class="text-green-400 font-semibold mt-1">✅ Signed</p>
                    <p class="text-white text-sm mt-1">{{ $s->signer_name }}, {{ $s->signer_title }}</p>
                    <p class="text-dark-400 text-xs">{{ $s->organisation }} · {{ $s->signed_at->format('D j M Y, H:i') }}</p>
                    <p class="text-dark-300 text-sm mt-2">{{ $s->statement }}</p>
                    @if($s->exceptions)<p class="text-amber-300 text-sm mt-2" style="white-space: pre-line">Exceptions: {{ $s->exceptions }}</p>@endif
                @elseif($party === $key)
                    <form method="POST" action="{{ route('readiness.sign', $programme) }}" class="space-y-2 mt-2">
                        @csrf
                        <input name="signer_name" class="{{ $input }}" required maxlength="120" value="{{ old('signer_name', auth()->user()->name) }}" placeholder="Full name">
                        <input name="signer_title" class="{{ $input }}" required maxlength="120" value="{{ old('signer_title') }}" placeholder="Position (e.g. General Manager)">
                        <input name="organisation" class="{{ $input }}" required maxlength="160" value="{{ old('organisation', $key === 'client' ? $programme->client_name : 'I-NNOVA') }}">
                        @unless($d['met'])
                            <textarea name="exceptions" rows="3" class="{{ $input }}" required maxlength="5000" placeholder="Not every criterion is met. Write the exceptions you accept and the agreed follow-up.">{{ old('exceptions') }}</textarea>
                        @endunless
                        <label class="flex items-start gap-2 text-dark-300 text-sm"><input type="checkbox" name="agree" value="1" required class="mt-1"> I have reviewed the results and I am authorised to sign for {{ $key === 'client' ? $programme->client_name : 'I-NNOVA' }}.</label>
                        <button class="btn btn-primary text-sm">Sign</button>
                    </form>
                @else
                    <p class="text-dark-400 text-sm mt-1">Waiting for the {{ strtolower($label) }}'s signatory.</p>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endsection
