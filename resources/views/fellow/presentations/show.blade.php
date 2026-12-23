{{-- One presentation: the answer of the team first, then what was shown. --}}
@extends('layouts.app')

@section('title', $presentation->title)
@section('deep', '1')

@php
    $names = ['slides' => ['paper', 'Slides'], 'recording' => ['play', 'Recording'], 'repository' => ['code', 'Project'], 'other' => ['link', 'Link']];
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 1), '0'), '.');
    $back = $presentation->status === \App\Models\Presentation::STATUS_CHANGES_REQUESTED;
    $won = $presentation->status === \App\Models\Presentation::STATUS_APPROVED;
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><p class="faint">{{ $presentation->kindLabel() }} at {{ $presentation->event_name }}, {{ $presentation->presented_at?->format('j F Y') }}</p><h1>{{ $presentation->title }}</h1></div>
        <div class="ph__go"><span class="state {{ $presentation->tone() }}">{{ $presentation->statusLabel() }}</span>@if($presentation->isEditableByFellow() && !$back)<a class="b" href="{{ route('presentations.edit', $presentation) }}">@include('portal.i', ['i' => 'pencil'])Edit</a>@endif</div></header>

    <div class="two">
        <div>
            @if($won || $presentation->review_feedback)
                <section class="box endcard {{ $won ? '' : 'is-plain' }}" @if($won) data-cheer="presentation-{{ $presentation->id }}" @endif>
                    <div><h2>{{ $won ? 'Approved' : ($back ? 'One thing to change' : 'The answer of the team') }}</h2>
                        @if($presentation->review_feedback)<p class="saying" style="margin-top:12px">{{ $presentation->review_feedback }}</p>@endif
                        <p class="faint small-t" style="margin-top:10px">{{ $presentation->reviewer?->name ?? 'The team' }}{{ $presentation->reviewed_at ? ', ' . $presentation->reviewed_at->format('j F Y') : '' }}</p>
                        @if($back)<div class="acts" style="margin-top:14px"><a class="b b--main" href="{{ route('presentations.edit', $presentation) }}">Make the change</a></div>@endif</div>
                    @if($won)<span class="endcard__k" aria-hidden="true">@include('landing.kick', ['id' => 'pr', 'full' => true])</span>@endif
                </section>
            @elseif($presentation->status === \App\Models\Presentation::STATUS_SUBMITTED)
                <div class="note note--info">@include('portal.i', ['i' => 'clock'])<div><p>The team has it since {{ $presentation->submitted_at?->format('j F') }}. You get a notification when they answer. You can still change it.</p></div></div>
            @endif
            <section class="box box__in lesson-md shown">
                <h2 class="h2">What you showed</h2><p>{{ $presentation->summary }}</p>
                @if($presentation->learnings)<h2 class="h2">What you learned</h2><p>{{ $presentation->learnings }}</p>@endif
            </section>
        </div>
        <aside>
            @if($won && $presentation->category_boosts)
                <section class="box box__in"><h2 class="h2">Added to your score</h2>
                    <ul class="facts">@foreach($presentation->category_boosts as $key => $n)<li><span>{{ \App\Models\Presentation::CATEGORIES[$key] ?? $key }}</span><b class="up">+{{ $num($n) }}</b></li>@endforeach</ul></section>
            @endif
            <section class="box"><div class="box__head"><h2>Proof</h2></div>
                <ul class="rows">
                    @foreach($presentation->links ?? [] as $key => $url)<li><a class="rows__r" href="{{ $url }}" target="_blank" rel="noopener"><span class="rows__i">@include('portal.i', ['i' => $names[$key][0] ?? 'link'])</span><span class="rows__t"><b>{{ $names[$key][1] ?? 'Link' }}</b><small class="cut">{{ parse_url($url, PHP_URL_HOST) }}</small></span>@include('portal.i', ['i' => 'out'])</a></li>@endforeach
                    @foreach($presentation->files ?? [] as $i => $path)<li><a class="rows__r" href="{{ route('presentations.file', [$presentation, $i]) }}"><span class="rows__i">@include('portal.i', ['i' => 'folder'])</span><span class="rows__t"><b>{{ basename($path) }}</b></span>@include('portal.i', ['i' => 'down'])</a></li>@endforeach
                </ul></section>
            @if($presentation->audience || $presentation->co_presenters)
                <section class="box box__in"><dl class="facts">@if($presentation->audience)<div><dt>Audience</dt><dd>{{ $presentation->audience }}</dd></div>@endif @if($presentation->co_presenters)<div><dt>Together with</dt><dd>{{ $presentation->co_presenters }}</dd></div>@endif</dl></section>
            @endif
        </aside>
    </div>
</div>
@endsection
