{{-- The test at the end of a Base Camp area. It says which questions to look at again, never the right answer. --}}
@extends('layouts.app')

@section('title', 'Test: ' . $area->title)
@section('crumb', 'Test: ' . $area->title)

@section('content')
<div class="page read-page" x-data="asks({{ Js::from(['kind' => 'test', 'questions' => $questions, 'url' => route('base-camp.submit', [$area->key, 'test'])]) }})" @keydown.window="keys($event)">
    <header>
        <a class="les__up" href="{{ route('base-camp.index') }}">@include('portal.i', ['i' => 'left'])Base Camp</a>
        <div class="ph"><div><h1>Test: {{ $area->title }}</h1><p>{{ count($questions) }} questions. {{ max(80, $targets['pass']) }}% earns the badge, and you can take it as often as you need.</p></div></div>
    </header>
    @if($passage)<article class="box box__in passage" x-show="!result">{{ $passage }}</article>@endif
    <section class="quizz quizz--wide" x-show="!result">@include('portal.parts.asks', ['button' => "'Hand it in'"])</section>
    <template x-if="result">
        <section class="box empty" x-ref="result">
            <div class="empty__kick">@include('landing.kick', ['id' => 'test'])</div>
            <h2 x-text="result.passed ? 'Passed. This area is ready.' : 'Not yet'"></h2>
            <p x-text="`${result.score} of ${result.total} right, ${Math.round(result.percent)}%.${result.passed ? ' The badge is yours.' : ' Look at these again, then try once more:'}`"></p>
            <ul class="again" x-show="!result.passed"><template x-for="q in questions.filter((x) => !right(x))" :key="q.key"><li x-html="$code(q.question)"></li></template></ul>
            <div class="acts acts--mid"><button type="button" class="b" x-show="!result.passed" @click="again()">Try again</button><a class="b b--main" href="{{ route('base-camp.index') }}">Back to Base Camp</a></div>
        </section>
    </template>
</div>
@endsection
