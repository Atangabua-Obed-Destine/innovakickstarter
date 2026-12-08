@extends('layouts.app')
@section('title', "Chapter {$check->chapter} key-word check")
@section('content')
@include('fellow.language._styles')
@php
    $typeLabels = ['meaning' => 'What it means', 'context' => 'Use it right', 'pick' => 'Pick the right word', 'confuse' => "Don't mix them up", 'polish' => 'Say it like a pro'];
    $wrong = $questions->filter(fn ($q) => $q['given'] !== $q['answer']);
@endphp
<div class="max-w-2xl mx-auto space-y-5">
    <div>
        <a href="{{ route('language.index') }}" class="text-primary-400 text-sm">← Speak like a pro</a>
        <h1 class="text-2xl font-bold text-white mt-1">Chapter {{ $check->chapter }} key-word check</h1>
    </div>

    <div class="sp-card {{ $check->passed ? 'sp-card-accent' : '' }} text-center space-y-2">
        <p class="text-4xl">{{ $check->passed ? '🎉' : '💪' }}</p>
        <p class="sp-kpi">{{ $check->score }} <small>of {{ $check->total }} · {{ $check->percent() }}%</small></p>
        @if($check->passed)
            <p class="text-green-400 font-semibold">Passed. These words are becoming yours.</p>
            <p class="sp-muted">Read the ones you missed below, then keep them alive in your daily words.</p>
        @else
            <p class="text-amber-300 font-semibold">Not yet: you need {{ $settings['pass_percent'] }}%.</p>
            <p class="sp-muted">Read every explanation below. The next check has different questions on the same words, so learn the words, not the answers.</p>
        @endif
        <div class="flex flex-wrap justify-center gap-2 pt-2">
            @unless($check->passed)<a href="{{ route('language.check', $check->chapter) }}" class="btn btn-primary">Try again</a>@endunless
            <a href="{{ route('language.words') }}" class="btn btn-secondary">Word bank</a>
            <a href="{{ route('language.index') }}" class="btn btn-secondary">Back to my growth</a>
        </div>
    </div>

    @foreach($wrong->concat($questions->reject(fn ($q) => $q['given'] !== $q['answer'])) as $q)
        @php $ok = $q['given'] === $q['answer']; @endphp
        <div class="sp-card">
            <div class="flex items-center justify-between gap-2">
                <p class="sp-type">{{ $typeLabels[$q['type']] ?? '' }} · {{ $q['term'] }}</p>
                <span class="sp-pill {{ $ok ? 'sp-pill-ok' : 'sp-pill-todo' }}">{{ $ok ? '✓ right' : '✗ missed' }}</span>
            </div>
            <div class="lesson-md text-white mt-2">{!! $q['question_html'] !!}</div>
            <div class="space-y-2 mt-3">
                @foreach($q['options_html'] as $i => $opt)
                    <div class="sp-opt {{ $i === $q['answer'] ? 'is-right' : ($i === $q['given'] ? 'is-wrong' : '') }}">
                        <span class="text-dark-400 text-sm">{{ chr(65 + $i) }}.</span><span class="lesson-md text-sm">{!! $opt !!}</span>
                    </div>
                @endforeach
            </div>
            @if($q['explanation_html'])<div class="lesson-md text-dark-200 text-sm mt-3">{!! $q['explanation_html'] !!}</div>@endif
        </div>
    @endforeach
</div>
@endsection
