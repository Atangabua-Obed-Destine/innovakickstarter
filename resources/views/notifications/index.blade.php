{{-- Everything the portal told the fellow: messages of the team first, then the rest by day. The team itself sees notifications.staff. --}}
@extends('layouts.app')

@section('title', 'Notifications')

@php
    use App\Support\Portal;
    $day = fn ($d) => $d->isToday() ? 'Today' : ($d->isYesterday() ? 'Yesterday' : ($d->gt(now()->subDays(6)->startOfDay()) ? $d->format('l') : $d->format($d->isSameYear(now()) ? 'j F' : 'j F Y')));
    $plain = fn ($t) => trim(preg_replace('/^[\p{Extended_Pictographic}\x{FE0F}\x{200D}\s]+/u', '', (string) $t)) ?: $t;
    $days = $notifications->getCollection()->groupBy(fn ($n) => $n->created_at->toDateString());
    $team = $messages->filter(fn ($r) => $r->announcement);
@endphp

@section('content')
<div class="page page--mid">
    <header class="ph"><div><h1>Notifications</h1></div></header>

    @if($team->isNotEmpty())
        <section class="box" aria-labelledby="nt-team"><div class="box__head"><h2 id="nt-team">Messages from the team</h2></div>
            <ul class="rows">@foreach($team as $r)
                @php $a = $r->announcement; $serious = $a->kind !== 'message'; @endphp
                <li><details class="more" @if(!$r->acknowledged_at) open @endif><summary class="rows__r"><span class="rows__i {{ $serious ? 'is-hot' : '' }}">@include('portal.i', ['i' => $serious ? 'alert' : 'mail'])</span><span class="rows__t"><b>{{ $a->title }}</b><small>{{ $a->sender?->name ?? 'The team' }}, {{ $a->created_at->format('j M Y') }}</small></span>@if(!$r->acknowledged_at)<span class="state s-go">Not confirmed</span>@endif @include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                    <div class="more__in"><p>{{ $a->body }}</p>@if($a->action_url)<p><a class="b b--s" href="{{ $a->action_url }}">{{ $a->action_label ?: 'Open' }}</a></p>@endif</div></details></li>
            @endforeach</ul></section>
    @endif

    @forelse($days as $date => $list)
        <section class="feedday"><h2 class="h2">{{ $day(\Carbon\Carbon::parse($date)) }}</h2>
            <ul class="box rows">@foreach($list as $n)
                <li class="{{ $n->is_read ? '' : 'is-new' }}">@if($n->action_url)<a class="rows__r" href="{{ $n->action_url }}">@else<div class="rows__r">@endif
                    <span class="rows__i">@include('portal.i', ['i' => Portal::noteIcon($n->icon)])</span><span class="rows__t"><b>{{ $plain($n->title) }}</b>@if($n->message)<small>{{ $n->message }}</small>@endif<small class="faint">{{ $n->created_at->isToday() ? $n->created_at->diffForHumans() : $n->created_at->format('H:i') }}</small></span>@if($n->action_url)@include('portal.i', ['i' => 'arrow'])@endif
                    @if($n->action_url)</a>@else</div>@endif</li>
            @endforeach</ul></section>
    @empty
        @if($team->isEmpty())<div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'nt', 'full' => true])</div><h2>All quiet</h2><p>When your work is reviewed or somebody answers you, it stands here.</p><a class="b b--main" href="{{ route('dashboard') }}">Back to my day</a></div>@endif
    @endforelse
    @if($notifications->hasPages())<nav class="acts" aria-label="More pages">@if($notifications->previousPageUrl())<a class="b" href="{{ $notifications->previousPageUrl() }}">Newer</a>@endif @if($notifications->nextPageUrl())<a class="b" href="{{ $notifications->nextPageUrl() }}">Older</a>@endif</nav>@endif
</div>
@endsection
