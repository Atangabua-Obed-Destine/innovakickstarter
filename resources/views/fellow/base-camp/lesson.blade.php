{{-- One short lesson of Base Camp, and its practice: questions one at a time, checked together, each with the reason. --}}
@extends('layouts.app')

@section('title', $lesson['title'])
@section('crumb', $lesson['title'])

@section('content')
<div class="page read-page" @if($practice) x-data="asks({{ Js::from(['kind' => 'lesson', 'questions' => $practice, 'url' => route('base-camp.submit', [$area->key, 'lesson', $lesson['key']])]) }})" @keydown.window="keys($event)" @endif>
    <header>
        <a class="les__up" href="{{ route('base-camp.index') }}">@include('portal.i', ['i' => 'left'])Base Camp<span>{{ $area->title }}, lesson {{ $position }} of {{ $count }}, about {{ $lesson['minutes'] ?? 8 }} minutes</span></a>
        <div class="ph"><div><h1>{{ $lesson['title'] }}</h1></div></div>
    </header>
    <article class="box box__in read-page__t"><div class="lesson-md read">{{ \App\Support\LessonMarkdown::render($lesson['body'] ?? '') }}</div></article>

    @if($practice)
        <section class="quizz quizz--wide" x-show="!result"><h2 class="h2 quizz__h">Try it</h2>@include('portal.parts.asks', ['button' => "'Check my answers'"])</section>
        <section class="box" x-ref="result" x-show="result" x-cloak>
            <div class="box__head"><h2 x-text="result ? `${result.score} of ${result.total} right` : ''"></h2><button type="button" class="text-link end" @click="again()">Try again</button></div>
            <ul class="checks"><template x-for="q in questions" :key="q.key"><li :class="right(q) ? 'is-ok' : 'is-must'"><i><svg class="i" aria-hidden="true"><use :href="right(q) ? '#i-check' : '#i-back'"/></svg></i><span><b x-html="$code(q.question)"></b><small x-html="$code(result ? q.options[result.results[q.key]?.answer] : '')"></small><small x-html="$code(result?.results[q.key]?.explain)"></small></span></li></template></ul>
        </section>
    @endif

    @php
        $go = $next ? ['icon' => 'book', 'small' => 'Next lesson, about ' . ($next['minutes'] ?? 8) . ' minutes', 'title' => $next['title'], 'note' => $area->title, 'url' => route('base-camp.lesson', [$area->key, $next['key']]), 'cta' => 'Go on']
            : ['icon' => 'award', 'small' => 'That was the last lesson', 'title' => 'Take the test', 'note' => 'Pass it and "' . $area->title . '" is ready.', 'url' => route('base-camp.test', $area->key), 'cta' => 'Start'];
    @endphp
    @include('portal.parts.onward', ['go' => $go])
</div>
@endsection
