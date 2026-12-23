{{-- Base Camp: the basics every track counts on, what of them is ready, and short lessons for the rest. --}}
@extends('layouts.app')

@section('title', 'Base Camp')

@php
    $ready = collect($status)->where('ready', true)->count();
    $total = count($status);
    // The area to open first: one that a coming lesson needs, else the first one that is not ready.
    $weak = collect($status)->filter(fn ($a) => $a['checked'] && !$a['ready']);
    $first = $weak->sortBy(fn ($a) => $upcoming[$a['key']]['chapter'] ?? 99)->first()['key'] ?? null;
@endphp

@section('content')
<div class="page">
    <header class="ph">
        <div><h1>Base Camp</h1><p>Every track counts on a few basics: typing, using a computer, everyday maths, reading instructions and spreadsheets. Ten minutes a day here make your chapters easier. It runs beside them: you never have to wait.</p></div>
        @if($checkTaken)<div class="ph__go"><a class="b" href="{{ route('base-camp.check') }}">Take the check again</a></div>@endif
    </header>

    @if(!$checkTaken)
        <section class="box asker">
            <span class="asker__k">@include('landing.kick', ['id' => 'camp'])</span>
            <div><h2>Where do you stand?</h2><p class="muted">A check of about 15 minutes. It is not an exam and does not touch your score: it shows which basics are worth a look.</p></div>
            <a class="b b--main b--l" href="{{ route('base-camp.check') }}">Take the skills check</a>
        </section>
    @else
        <div class="camp__sum"><span class="meter" style="--v: {{ round(100 * $ready / max(1, $total)) }}%"><i></i></span><p><b>{{ $ready }} of {{ $total }}</b> ready{{ $ready === $total ? '. You have a strong base.' : '' }}</p></div>
    @endif

    <section class="box camp">
        @foreach($status as $a)
            @php
                $need = $upcoming[$a['key']] ?? null;
                [$cls, $says] = !$a['checked'] ? ['s-lock', 'Not checked yet'] : ($a['ready'] ? ['s-done', 'Ready'] : ['s-go', 'Worth a look']);
                $left = collect($a['lessons'])->reject(fn ($l) => in_array($l['key'], $a['lessons_done'], true));
            @endphp
            <details @if($a['key'] === $first) open @endif>
                <summary class="rows__r"><span class="rows__i {{ $a['ready'] ? 'is-done' : '' }}">@include('portal.i', ['i' => $a['ready'] ? 'check' : \App\Support\Portal::areaIcon($a['key'])])</span>
                    <span class="rows__t"><b>{{ $a['title'] }}</b><small>{{ $a['summary'] }}</small></span>
                    @if($a['best'])<span class="rows__e only-wide"><b>{{ str_replace(' wpm · ', ' words a minute, ', $a['best']) }}</b>your best</span>@endif
                    <span class="state {{ $cls }}">{{ $says }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
                <div class="camp__in">
                    @if($need)<a class="hint" href="{{ route('curriculum.activity.show', $need['id']) }}">@include('portal.i', ['i' => 'pin'])<span class="hint__t">You need this in Chapter {{ $need['chapter'] }}: <b>{{ $need['title'] }}</b></span></a>@endif
                    <p class="faint">Ready means {{ $a['target'] }}.</p>
                    @if($a['key'] === 'typing')
                        <div class="acts"><a class="b b--main" href="{{ route('typing.index') }}">Open the typing trainer</a><a class="b" href="{{ route('typing.practice', 'test') }}">One minute test</a></div>
                    @else
                        <ul class="camp__l">
                            @foreach($a['lessons'] as $l)
                                @php $done = in_array($l['key'], $a['lessons_done'], true); @endphp
                                <li><a href="{{ route('base-camp.lesson', [$a['key'], $l['key']]) }}"><i class="lsn {{ $done ? 's-done' : 's-open' }}">@include('portal.i', ['i' => $done ? 'check' : 'book'])</i><span>{{ $l['title'] }}</span><small>{{ $l['minutes'] }} min</small></a></li>
                            @endforeach
                        </ul>
                        <div class="acts">
                            @if($left->isNotEmpty() && !$a['test_passed'])<a class="b b--main" href="{{ route('base-camp.lesson', [$a['key'], $left->first()['key']]) }}">{{ count($a['lessons_done']) ? 'Next lesson' : 'Start with the first lesson' }}</a>@endif
                            <a class="b {{ $left->isEmpty() && !$a['test_passed'] ? 'b--main' : '' }}" href="{{ route('base-camp.test', $a['key']) }}">{{ $a['test_passed'] ? 'Take the test again' : 'Take the test' }}</a>
                            @if($a['test_passed'])<span class="tells is-ok" style="margin:0">@include('portal.i', ['i' => 'award'])<span>Badge earned</span></span>@endif
                        </div>
                    @endif
                </div>
            </details>
        @endforeach
    </section>
    <p class="muted">Stuck on something basic? Everybody was once. <a class="text-link" href="{{ route('help.index') }}">Ask a person</a>, that is what the team is for.</p>
</div>
@endsection
