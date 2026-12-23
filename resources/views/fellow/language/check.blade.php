{{-- A chapter's key-word check, one question at a time (component "paper" in resources/js/portal/speak.js). --}}
@extends('layouts.app')

@section('title', "Chapter {$label} key-word check")
@section('crumb', "Chapter {$label} key-word check")
@section('deep', '1')

@php
    $labels = ['meaning' => 'What it means', 'context' => 'Use it right', 'pick' => 'Pick the right word', 'confuse' => "Don't mix them up", 'polish' => 'Say it like a pro'];
    $need = (int) ceil($check->total * $settings['pass_percent'] / 100);
    $cfg = ['questions' => $questions->map(fn ($q) => ['key' => (string) $q['id'], 'label' => $labels[$q['type']] ?? '', 'question' => $q['question_html'], 'options' => $q['options_html']])->values()];
@endphp

@section('content')
<div class="page read-page" x-data="paper({{ Js::from($cfg) }})" @keydown.window="keys($event)">
    <header class="ph"><div><a class="les__up" href="{{ route('language.index') }}">@include('portal.i', ['i' => 'left'])Speak like a pro</a><h1>Chapter {{ $label }} key-word check</h1>
        <p>{{ $check->total }} questions, {{ $need }} right to pass. You can take it as often as you like, and the questions change every time.@if($best) Your best so far: {{ $best->percent() }}%{{ $best->passed ? ', passed' : '' }}.@endif</p></div></header>
    <section class="quizz quizz--wide">@include('portal.parts.asks', ['button' => "'See my result'", 'html' => true])</section>
    <form method="POST" action="{{ route('language.check.submit', $check) }}" x-ref="paper" hidden>@csrf<template x-for="q in questions" :key="q.key"><input type="hidden" :name="`answers[${q.key}]`" :value="answers[q.key]" :disabled="answers[q.key] === undefined"></template></form>
</div>
@endsection
