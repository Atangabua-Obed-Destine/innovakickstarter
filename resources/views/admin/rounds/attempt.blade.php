@extends('layouts.app')

@section('title', 'Attempt · ' . $round->title)

@section('content')
@php
    $verdict = ['correct' => ['✓ Correct', 'text-green-400'], 'wrong' => ['✗ Not correct', 'text-red-400'], 'expired' => ['⌛ Timer ran out', 'text-dark-400'], 'open' => ['… Open', 'text-amber-300']][$attempt->status] ?? [$attempt->status, 'text-dark-300'];
    $hiddenFromFellow = $attempt->testSet->isLarge() && !$attempt->is_practice && !$round->hasEnded();
@endphp
<div class="max-w-6xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.rounds.show', $round) }}" class="text-dark-400 text-sm hover:text-white">← {{ $round->title }}</a>
        <h1 class="text-2xl font-bold text-white mt-1">{{ $problem->letter }}. {{ $problem->title }} · {{ $attempt->testSet->label() }} input #{{ $input?->variant ?? '?' }}</h1>
        <p class="text-dark-400 text-sm mt-1">
            <a href="{{ route('admin.fellows.show', $attempt->entry->fellow_id) }}" class="text-white hover:text-primary-400">{{ $attempt->entry->fellow?->name }}</a>
            · {{ $attempt->entry->divisionLabel() }}{{ $attempt->is_practice ? ' · practice' : '' }}
            · downloaded {{ $attempt->downloaded_at->timezone(\App\Models\KickstartRound::TIMEZONE)->format('H:i:s') }}
            · {{ $attempt->submitted_at ? 'uploaded ' . $attempt->submitted_at->timezone(\App\Models\KickstartRound::TIMEZONE)->format('H:i:s') . ' (' . \App\Services\KickstartService::clock((int) $attempt->downloaded_at->diffInSeconds($attempt->submitted_at)) . ' after download)' : 'no upload' }}
            · <span class="{{ $verdict[1] }} font-semibold">{{ $verdict[0] }}</span>{{ $hiddenFromFellow ? ' (the fellow sees “?” until the round ends)' : '' }}
        </p>
    </div>

    @if($attempt->output !== null)
        <div class="card p-5 {{ $diff ? 'border border-red-500/30' : 'border border-green-500/30' }}">
            @if($diff)
                <p class="text-red-300 font-semibold">First difference: line {{ $diff['line'] }}</p>
                <p class="text-dark-300 text-sm">{{ $diff['reason'] }}</p>
                <p class="font-mono text-sm mt-2 text-dark-200">Answer: {{ $diff['expected'] ?? '(nothing)' }}<br>Output: {{ $diff['got'] ?? '(nothing)' }}</p>
            @else
                <p class="text-green-300 font-semibold">The output matches the answer.</p>
            @endif
        </div>
    @endif

    <div class="grid lg:grid-cols-2 gap-6">
        <div class="card p-5">
            <div class="flex items-center justify-between"><h2 class="text-white font-semibold">Their output</h2>
                @if($input)<a href="{{ route('admin.rounds.input', [$input, 'input']) }}" class="text-xs text-primary-400 hover:underline">Download the input they got</a>@endif</div>
            <pre class="text-xs bg-dark-950 p-3 rounded-lg overflow-auto mt-2 text-dark-200 max-h-96">{{ \Illuminate\Support\Str::limit((string) $attempt->output, 20000) ?: '(no output uploaded)' }}</pre>
        </div>
        <div class="card p-5">
            <div class="flex items-center justify-between"><h2 class="text-white font-semibold">Correct answer</h2>
                @if($input)<a href="{{ route('admin.rounds.input', [$input, 'answer']) }}" class="text-xs text-primary-400 hover:underline">Download</a>@endif</div>
            <pre class="text-xs bg-dark-950 p-3 rounded-lg overflow-auto mt-2 text-dark-200 max-h-96">{{ \Illuminate\Support\Str::limit($expected, 20000) }}</pre>
        </div>
    </div>

    <div class="card p-5">
        <div class="flex items-center justify-between"><h2 class="text-white font-semibold">Their code {{ $attempt->source_name ? '(' . $attempt->source_name . ')' : '' }}</h2>
            @if($attempt->similarity !== null)<span class="text-sm {{ $attempt->similarity >= 80 ? 'text-red-400' : 'text-dark-400' }}">{{ (int) $attempt->similarity }}% similar to another fellow's code</span>@endif</div>
        <pre class="text-xs bg-dark-950 p-3 rounded-lg overflow-auto mt-2 text-dark-200 max-h-[32rem]">{{ $code ?? '(no code uploaded)' }}</pre>
    </div>

    @if($problem->solution)
        <details class="card p-5">
            <summary class="cursor-pointer text-white font-semibold">🔑 Reference solution ({{ $problem->solution_file }})</summary>
            <pre class="text-xs bg-dark-950 p-3 rounded-lg overflow-auto mt-3 text-dark-200 max-h-96">{{ $problem->solution }}</pre>
        </details>
    @endif
</div>
@endsection
