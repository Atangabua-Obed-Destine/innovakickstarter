{{-- Tasks from employers: the open ones first, then what the fellow answered before. --}}
@extends('layouts.app')

@section('title', 'Employer briefs')

@php
    $tone = ['submitted' => 's-wait', 'shortlisted' => 's-done', 'winner' => 's-done', 'not_selected' => ''];
    $open = $briefs->filter->acceptsSubmissions()->sortBy(fn ($b) => [$mine->has($b->id) ? 1 : 0, $b->deadline_on])->values();
    $over = $briefs->reject->acceptsSubmissions()->sortByDesc('deadline_on')->values();
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>Employer briefs</h1><p>A company has a small, real problem. You solve it, and the best answers go to the company and on your profile.</p></div></header>

    @if($open->isNotEmpty())
        <div class="tcards {{ $open->count() === 1 ? 'is-mine' : '' }}">
            @foreach($open as $b)
                @php $sent = $mine->get($b->id); $left = (int) now()->startOfDay()->diffInDays($b->deadline_on, false); @endphp
                <a class="box tcard tcard--go" href="{{ route('briefs.show', $b) }}">
                    <div class="tcard__top"><span class="tcard__i">@include('portal.i', ['i' => 'bag'])</span><div><p class="faint small-t">{{ $b->company_name }}{{ $b->track ? '' : ', for every track' }}</p><h2>{{ $b->title }}</h2></div></div>
                    <p class="muted">{{ \App\Support\LessonMarkdown::plain($b->summary, 190) }}</p>
                    <p class="tcard__b"><span class="state {{ $sent ? 's-wait' : ($left <= 3 ? 's-go' : 's-open') }}">{{ $sent ? 'Your answer is in' : ($left === 0 ? 'Last day today' : $left . ' ' . Str::plural('day', $left) . ' left') }}</span>@if($b->reward)<span>@include('portal.i', ['i' => 'award']){{ $b->reward }}</span>@endif</p>
                </a>
            @endforeach
        </div>
    @else
        <div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'br', 'full' => true])</div><h2>No open task right now</h2><p>When a company has one for {{ auth()->user()->primaryTrack?->track?->name ?? 'your track' }}, you get a notification. Until then, the adverts show what companies ask for.</p><a class="b b--main" href="{{ route('career.index') }}">Open the Job Market</a></div>
    @endif

    @if($over->isNotEmpty())
        <section class="box"><div class="box__head"><h2>Earlier</h2></div>
            <ul class="rows">@foreach($over as $b)
                @php $sent = $mine->get($b->id); @endphp
                <li><a class="rows__r" href="{{ route('briefs.show', $b) }}"><span class="rows__i {{ in_array($sent?->status, ['winner', 'shortlisted']) ? 'is-done' : '' }}">@include('portal.i', ['i' => 'bag'])</span><span class="rows__t"><b>{{ $b->title }}</b><small>{{ $b->company_name }}, closed on {{ $b->deadline_on->format('j F') }}</small></span>@if($sent)<span class="state {{ $tone[$sent->status] ?? '' }}">{{ $sent->status === 'submitted' ? 'Being read' : \App\Models\BriefSubmission::STATUSES[$sent->status] }}</span>@endif @include('portal.i', ['i' => 'arrow'])</a></li>
            @endforeach</ul></section>
    @endif
</div>
@endsection
