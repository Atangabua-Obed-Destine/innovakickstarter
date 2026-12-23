{{-- Every day the fellow clocked in: one square per session, and the hours when a month is opened. --}}
@extends('layouts.app')

@section('title', 'Attendance')

@php
    $says = ['present' => ['On time', 's-done'], 'late' => ['Late', 's-go'], 'absent' => ['Not there', 's-back']];
    $of = fn ($s) => $says[$s] ?? ['Excused', 's-wait'];
    $there = ($counts['present'] ?? 0) + ($counts['late'] ?? 0);
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>Attendance</h1><p>The days you clocked in with the QR code. When a session is open, the button to scan stands on your home page.</p></div></header>

    @if(!$total)
        <div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'att', 'full' => true])</div><h2>No days here yet</h2><p>When the team opens a session, you scan the code on their screen and the day stands here.</p><a class="b b--main" href="{{ route('dashboard') }}">Back to my day</a></div>
    @else
        <section class="box came"><div class="dial dial--l" style="--v:{{ round($there / $total, 3) }}" data-seen><svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="18"/><circle class="dial__v" cx="22" cy="22" r="18"/></svg><b>{{ (int) round(100 * $there / $total) }}%</b></div>
            <div><h2>You were there on {{ $there }} of {{ $total }} {{ Str::plural('day', $total) }}</h2>
                <p class="came__l">@foreach($counts->sortKeysDesc() as $status => $n)<span><i class="{{ $of($status)[1] }}"></i>{{ $n }} {{ Str::lower($of($status)[0]) }}</span>@endforeach</p></div></section>

        @foreach($months as $month => $list)
            <details class="box more came__m">
                <summary><b>{{ \Carbon\Carbon::parse($month . '-01')->format('F Y') }}</b><span class="came__s" aria-label="{{ $list->count() }} days">@foreach($list->reverse() as $r)<i class="{{ $of($r->status)[1] }}" data-tip="{{ $r->session->date->format('D j M') }}: {{ Str::lower($of($r->status)[0]) }}"></i>@endforeach</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                <ul class="rows">@foreach($list as $r)
                    <li><div class="rows__r"><span class="rows__t"><b>{{ $r->session->date->format('l j') }}</b><small>@if($r->clock_in_time){{ $r->clock_in_time->format('H:i') }}{{ $r->clock_out_time ? ' to ' . $r->clock_out_time->format('H:i') : ', and no scan when leaving' }}@else No scan @endif @if($r->admin_notes)<br>{{ $r->admin_notes }}@endif</small></span><span class="state {{ $of($r->status)[1] }}">{{ $of($r->status)[0] }}</span></div></li>
                @endforeach</ul>
            </details>
        @endforeach
    @endif
</div>
@endsection
