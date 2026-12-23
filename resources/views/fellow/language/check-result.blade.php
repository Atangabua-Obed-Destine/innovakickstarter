{{-- The result of a key-word check: the words that were missed first, each with its reason. --}}
@extends('layouts.app')

@section('title', "Chapter {$label} key-word check")
@section('crumb', "Chapter {$label} key-word check")
@section('deep', '1')

@php
    $labels = ['meaning' => 'What it means', 'context' => 'Use it right', 'pick' => 'Pick the right word', 'confuse' => "Don't mix them up", 'polish' => 'Say it like a pro'];
    [$right, $missed] = $questions->partition(fn ($q) => $q['given'] === $q['answer']);
    $need = (int) ceil($check->total * $settings['pass_percent'] / 100);
@endphp

@section('content')
<div class="page read-page">
    <header class="ph"><div><a class="les__up" href="{{ route('language.index') }}">@include('portal.i', ['i' => 'left'])Speak like a pro</a><h1>Chapter {{ $label }} key-word check</h1></div></header>

    <section class="box result">
        <div class="result__d {{ $check->passed ? 'is-ok' : '' }}" data-seen style="--v: {{ $check->percent() / 100 }}; --p: {{ $settings['pass_percent'] / 100 }}" role="img" aria-label="{{ $check->score }} of {{ $check->total }}, {{ $settings['pass_percent'] }}% passes"><svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52"/><circle class="result__v" cx="60" cy="60" r="52" pathLength="100"/><circle class="result__p" cx="60" cy="60" r="52" pathLength="100"/></svg><p><b>{{ $check->score }}</b><small>of {{ $check->total }}</small></p></div>
        <div class="result__t"><h2>{{ $check->passed ? 'Passed' : 'Not yet' }}</h2>
            <p class="muted">{{ $check->passed ? ($missed->isEmpty() ? 'Every one right. They stay alive in your daily words.' : 'These words are becoming yours. Read the ones you missed.') : ($need - $check->score === 1 ? 'One more right answer passes.' : ($need - $check->score) . ' more right answers pass.') . ' Read why below. The next check asks about the same words with other questions.' }}</p>
            <div class="acts">@unless($check->passed)<a href="{{ route('language.check', $check->chapter) }}" class="b b--main">Try again</a>@endunless<a href="{{ route('language.words', ['chapter' => $check->chapter]) }}" class="b">The words of this chapter</a></div></div>
        <span class="verdict__k only-wide">@include('landing.kick', ['id' => 'chk', 'full' => true])</span>
    </section>

    @foreach([[$missed, 'What you missed', true], [$right, 'What you got right', false]] as [$set, $head, $open])
        @if($set->isNotEmpty())
            <section class="box"><div class="box__head"><h2>{{ $head }}</h2><span class="faint end">{{ $set->count() }}</span></div>
                <ol class="qa">@foreach($set as $q)<li><details {{ $open ? 'open' : '' }}><summary><i>@include('portal.i', ['i' => $open ? 'arrow' : 'check'])</i><span><b>{{ $q['term'] }}</b></span><small>{{ $labels[$q['type']] ?? '' }}</small>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                    <div class="qa__in"><div class="lesson-md">{!! $q['question_html'] !!}</div>
                        <div class="quizz__o quizz__o--one" style="margin-top:4px">@foreach($q['options_html'] as $i => $opt)@if($i === $q['answer'] || $i === $q['given'])<div class="opt {{ $i === $q['answer'] ? 'is-right' : 'is-wrong' }}"><i>{{ chr(65 + $i) }}</i><span class="lesson-md">{!! $opt !!}</span></div>@endif @endforeach</div>
                        @if($q['explanation_html'])<div class="lesson-md muted">{!! $q['explanation_html'] !!}</div>@endif</div></details></li>@endforeach</ol>
            </section>
        @endif
    @endforeach
    @include('portal.parts.onward', ['not' => null])
</div>
@endsection
