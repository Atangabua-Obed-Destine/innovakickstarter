@extends('layouts.door')

@section('title', 'Confirm your email')
@section('side')<form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="btn btn--s btn--soft">Sign out</button></form>@endsection

@section('content')
<div class="solo">
    <h1 class="h2 words" data-in>@foreach(['Check', 'your', 'email'] as $i => $w)<span style="--w:{{ $i }}">{{ $w }}</span>@if($i < 2) @endif @endforeach</h1>
    <div class="perched">
        @include('door.kick')
        <form class="card" method="POST" action="{{ route('verification.send') }}" data-send="Sending…">
            @csrf
            @include('door.notes')
            <p>We sent a link to <b>{{ auth()->user()->email }}</b>. Open it to confirm that this address is yours, then your application continues.</p>
            <button type="submit" class="btn btn--main btn--wide">Send the link again</button>
        </form>
    </div>
</div>
@endsection
