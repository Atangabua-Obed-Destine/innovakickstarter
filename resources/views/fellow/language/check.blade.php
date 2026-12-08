@extends('layouts.app')
@section('title', "Chapter {$chapter} key-word check")
@section('content')
@include('fellow.language._styles')
@php
    $typeLabels = ['meaning' => 'What it means', 'context' => 'Use it right', 'pick' => 'Pick the right word', 'confuse' => "Don't mix them up", 'polish' => 'Say it like a pro'];
    $need = (int) ceil($check->total * $settings['pass_percent'] / 100);
@endphp
<div class="max-w-2xl mx-auto space-y-5" x-data="{ picks: {}, get done() { return Object.keys(this.picks).length } }">
    <div>
        <a href="{{ route('language.index') }}" class="text-primary-400 text-sm">← Speak like a pro</a>
        <h1 class="text-2xl font-bold text-white mt-1">✅ Chapter {{ $chapter }} key-word check</h1>
        <p class="text-dark-400 mt-1">{{ $check->total }} questions on this chapter's words: what they mean, how to use them, when to choose them, and how to say things professionally. You need {{ $need }} right ({{ $settings['pass_percent'] }}%). You can retake it as often as you like, with different questions each time.</p>
        @if($best)
            <p class="mt-2"><span class="sp-pill {{ $best->passed ? 'sp-pill-ok' : 'sp-pill-todo' }}">Your best so far: {{ $best->percent() }}%{{ $best->passed ? ' · passed' : '' }}</span></p>
        @endif
    </div>

    <form method="POST" action="{{ route('language.check.submit', $check) }}" class="space-y-4">
        @csrf
        @foreach($questions as $n => $q)
            <div class="sp-card">
                <p class="sp-type">{{ $n + 1 }} of {{ $check->total }} · {{ $typeLabels[$q['type']] ?? '' }}</p>
                <div class="lesson-md text-white mt-2">{!! $q['question_html'] !!}</div>
                <input type="hidden" name="answers[{{ $q['id'] }}]" :value="picks['{{ $q['id'] }}'] ?? ''" :disabled="picks['{{ $q['id'] }}'] === undefined">
                <div class="space-y-2 mt-3">
                    @foreach($q['options_html'] as $i => $opt)
                        <button type="button" class="sp-opt" :class="picks['{{ $q['id'] }}'] === {{ $i }} && 'is-picked'" @click="picks['{{ $q['id'] }}'] = {{ $i }}">
                            <span class="text-dark-400 text-sm">{{ chr(65 + $i) }}.</span><span class="lesson-md text-sm">{!! $opt !!}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endforeach
        <div class="sp-card sp-card-accent flex flex-wrap items-center justify-between gap-3">
            <p class="sp-muted" x-text="done + ' of {{ $check->total }} answered'"></p>
            <button class="btn btn-primary" :disabled="done < {{ $check->total }}" :style="done < {{ $check->total }} ? 'opacity:.5' : ''">See my result</button>
        </div>
    </form>
</div>
@endsection
