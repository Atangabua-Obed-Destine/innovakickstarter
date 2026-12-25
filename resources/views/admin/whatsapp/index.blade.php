{{-- Admin → WhatsApp: connect it step by step, the texts and what is switched on, and what was sent. Answers to people are on the Support page. --}}
@extends('layouts.app')

@section('title', 'WhatsApp')

@section('content')
@php
    $say = ['off' => ['Off', 'bg-dark-700 text-dark-200', 'Nothing is sent.'], 'test' => ['Test', 'bg-amber-500/15 text-amber-300', 'Only people of the team get messages.'], 'on' => ['On', 'bg-green-500/15 text-green-400', 'Fellows who said yes get their news.']][$mode];
    // Which step is open: the one with a mistake in it, then the one that was just worked on and is not done, then the next one.
    $box = collect(['whatsapp_phone_number_id' => 'ids', 'whatsapp_account_id' => 'ids', 'whatsapp_token' => 'token', 'whatsapp_app_secret' => 'webhook'])->first(fn ($s, $k) => $errors->has("values.{$k}"));
    $wrong = $box ?? ($errors->has('pin') ? 'register' : ($errors->has('phone') ? 'try' : null));
    $last = session('wa_at');
    $open = $wrong ?? (isset($steps[$last]) && (!$steps[$last] || session('error')) ? $last : $next);
@endphp
<div class="space-y-6 max-w-4xl">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 flex-1 basis-72">
            <h1 class="text-2xl font-bold text-white">WhatsApp</h1>
            <p class="text-dark-400 mt-1">Important news on the phone of fellows who agree. Their answers arrive on the <a class="text-primary-400 hover:underline" href="{{ route('admin.support.index', ['tab' => 'whatsapp']) }}">Support page</a>.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <span class="px-3 py-1.5 rounded-full text-sm font-semibold {{ $say[1] }}">{{ $say[0] }}</span>
            <span class="text-dark-400 text-sm">{{ $say[2] }}</span>
            @if($mode !== 'off')<form method="POST" action="{{ route('admin.whatsapp.mode') }}">@csrf<input type="hidden" name="tab" value="{{ $tab }}"><button class="btn btn-secondary text-sm" name="mode" value="off">Switch off</button></form>@endif
        </div>
    </header>

    @if($paused)
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-200" role="alert"><b>Messages are waiting.</b> {{ $paused['why'] ?? '' }} They go out by themselves when it works again within a day.
            <form method="POST" action="{{ route('admin.whatsapp.check') }}" class="mt-2">@csrf<input type="hidden" name="tab" value="{{ $tab }}"><button class="btn btn-secondary text-sm">Try again now</button></form></div>
    @endif

    <nav class="flex flex-wrap gap-2" aria-label="WhatsApp">
        @foreach(['setup' => $next ? 'Connect (' . count(array_filter($steps)) . ' of ' . count($steps) . ')' : 'Connection', 'texts' => 'Messages', 'log' => 'What was sent'] as $k => $label)
            <a href="{{ route('admin.whatsapp.index', ['tab' => $k]) }}" @if($tab === $k) aria-current="page" @endif class="px-4 py-2 rounded-lg font-medium {{ $tab === $k ? 'bg-primary-600 text-white' : 'bg-dark-700 text-dark-300 hover:bg-dark-600' }}">{{ $label }}</a>
        @endforeach
    </nav>

    @include("admin.whatsapp.{$tab}")
</div>
@endsection
