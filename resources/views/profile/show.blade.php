{{-- My page: exactly what an employer sees, with what is still missing on top (component "mypage" in resources/js/portal/me.js). --}}
@extends('layouts.app')

@section('title', 'My profile')

@php $todo = $ready['missing'][0] ?? null; @endphp

@section('content')
<div class="profile" x-data="mypage({{ Js::from(['open' => (bool) $fellow->is_public, 'address' => $address, 'urls' => ['open' => route('profile.toggle-visibility'), 'pin' => route('profile.pin', '__')]]) }})">
    <aside class="who">@include('profile._who')</aside>
    <div class="deeds">
        @if($todo)
            <section class="box wanted" aria-labelledby="wanted-t"><span class="wanted__k" aria-hidden="true">@include('landing.kick', ['id' => 'rd'])</span>
                <div><h2 id="wanted-t">{{ $todo['name'] }}</h2><p>{{ $todo['why'] }}</p>
                    <div class="wanted__m"><span class="meter" style="--v: {{ round(100 * $ready['done'] / $ready['total']) }}%"><i></i></span><small>{{ $ready['done'] }} of {{ $ready['total'] }} things an employer looks for</small></div></div>
                <div class="acts">@if($todo['key'] === 'is_public')<button type="button" class="b b--main" @click="flip()" x-show="!open">Open it</button>@else<a class="b b--main" href="{{ $todo['url'] }}">Do it now</a>@endif</div>
                @if(count($ready['missing']) > 1)<ul class="wanted__l">@foreach(array_slice($ready['missing'], 1) as $m)<li><a href="{{ $m['url'] }}">@include('portal.i', ['i' => $m['icon']]){{ $m['name'] }}</a></li>@endforeach</ul>@endif
            </section>
        @endif
        @include('profile._work')
        @if($projects->isEmpty() && !$next)<div class="box empty"><h2>Your approved work appears here</h2><p>Every project the team approves goes on this page by itself.</p><a class="b b--main" href="{{ route('curriculum.index') }}">Open my Curriculum</a></div>@endif
    </div>
</div>
@endsection
