@extends('layouts.app')
@section('title', ($content['guide']['title'] ?? 'How professionals talk'))
@section('content')
@include('fellow.language._styles')
@php $guide = $content['guide'] ?? []; @endphp
<div class="max-w-3xl mx-auto space-y-5">
    <div>
        <a href="{{ route('language.index') }}" class="text-primary-400 text-sm">← Speak like a pro</a>
        <h1 class="text-2xl font-bold text-white mt-2">📖 {{ $guide['title'] ?? 'How professionals talk' }}</h1>
        <p class="text-dark-400 mt-1">{{ $content['intro'] ?? '' }}</p>
    </div>

    @foreach($guide['sections'] ?? [] as $s)
        <div class="sp-card">
            <h2 class="text-white font-semibold text-lg">{{ $s['heading'] }}</h2>
            <p class="text-dark-300 mt-1">{{ $s['body'] }}</p>
            <div class="grid gap-3 mt-3" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));">
                <div><p class="sp-label" style="color: #fca5a5;">✗ Beginner</p><p class="sp-quote sp-quote-weak mt-1">“{{ $s['weak'] }}”</p></div>
                <div><p class="sp-label" style="color: #6ee7b7;">✓ Professional</p><p class="sp-quote sp-quote-strong mt-1">“{{ $s['strong'] }}”</p></div>
            </div>
        </div>
    @endforeach

    @if(!empty($guide['habits']))
        <div class="sp-card">
            <h2 class="text-white font-semibold text-lg">Small habits that make a big difference</h2>
            <ul class="sp-list mt-2">@foreach($guide['habits'] as $h)<li>{{ $h }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="sp-card sp-card-accent">
        <h2 class="text-white font-semibold text-lg">The standard you will be rated on</h2>
        <p class="sp-muted mt-1">Every time you speak, your coach rates these six parts from 1 ({{ $content['rating_labels']['1'] ?? 'Not yet' }}) to 4 ({{ $content['rating_labels']['4'] ?? 'Strong' }}). Reviewers use the same standard for the Communication score on your chapter projects.</p>
        <div class="grid gap-3 mt-3" style="grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));">
            @foreach($content['standard'] ?? [] as $d)
                <div class="sp-word">
                    <p class="text-white font-semibold">{{ $d['label'] }}</p>
                    <p class="text-primary-300 text-sm">{{ $d['question'] }}</p>
                    <p class="sp-muted mt-1">{{ $d['what_it_means'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
    <p class="sp-muted">{{ $content['example_note'] ?? '' }}</p>
</div>
@endsection
