{{-- Work logged before the curriculum existed: a list to look back at. --}}
@extends('layouts.app')

@section('title', 'Earlier work')
@section('crumb', 'Earlier work')
@section('deep', '1')

@php $tone = ['approved' => 's-done', 'pending' => 's-wait', 'rejected' => 's-back', 'needs_revision' => 's-back']; @endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>Earlier work</h1><p>What you logged before your curriculum was here. It still counts in your score. New work goes in your lessons, and a demo or a talk goes in <a class="text-link" href="{{ route('presentations.index') }}">Presentations</a>.</p></div></header>

    @if($total === 0)
        <div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'old', 'full' => true])</div><h2>Nothing from before</h2><p>All your work is in your lessons.</p><a class="b b--main" href="{{ route('curriculum.index') }}">Open my Curriculum</a></div>
    @else
        @if($counts->count() > 1)
            <nav class="tabs-in" aria-label="Show"><a href="{{ route('activities.index') }}" class="{{ $status ? '' : 'is-on' }}">All {{ $total }}</a>@foreach($counts as $key => $n)<a href="{{ route('activities.index', ['status' => $key]) }}" class="{{ $status?->value === $key ? 'is-on' : '' }}">{{ \App\Enums\ActivityStatus::from($key)->label() }} {{ $n }}</a>@endforeach</nav>
        @endif
        <section class="box"><ul class="rows">
            @foreach($activities as $a)
                <li id="work-{{ $a->id }}"><details class="more"><summary class="rows__r"><span class="rows__i {{ $a->status->value === 'approved' ? 'is-done' : '' }}">@include('portal.i', ['i' => $a->status->value === 'approved' ? 'check' : 'folder'])</span>
                        <span class="rows__t"><b>{{ $a->title }}</b><small>{{ $a->type?->label() }}, {{ $a->created_at->format('j M Y') }}{{ $a->track ? ', ' . $a->track->name : '' }}</small></span>
                        @if($a->points_earned)<span class="rows__e only-wide"><b>+{{ $a->points_earned }}</b></span>@endif<span class="state {{ $tone[$a->status->value] ?? '' }}">{{ $a->status->label() }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                    <div class="more__in">@if($a->description)<p>{{ $a->description }}</p>@endif @if($a->admin_feedback)<p class="saying"><small>The team wrote</small>{{ $a->admin_feedback }}</p>@endif @if($a->proof_url)<p><a class="text-link" href="{{ $a->proof_url }}" target="_blank" rel="noopener">Open the link you gave</a></p>@endif</div></details></li>
            @endforeach
        </ul></section>
    @endif
</div>
@endsection
