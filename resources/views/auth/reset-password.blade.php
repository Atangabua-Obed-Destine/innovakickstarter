@extends('layouts.door')

@section('title', 'Choose a new password')
{{-- The address of this page holds the private link: never pass it on to another site. --}}
@section('referrer', 'no-referrer')

@section('content')
<div class="solo">
    <h1 class="h2 words" data-in>@foreach(['Choose', 'a', 'new', 'password'] as $i => $w)<span style="--w:{{ $i }}">{{ $w }}</span>@if($i < 3) @endif @endforeach</h1>
    <div class="perched">
        @include('door.kick')
        <form class="card" method="POST" action="{{ route('password.store') }}" data-send="Saving…">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            @include('door.field', ['name' => 'email', 'label' => 'Email of your account', 'type' => 'email', 'value' => old('email', $email), 'autocomplete' => 'username', 'required' => true])
            @include('door.field', ['name' => 'password', 'label' => 'New password', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'hint' => '<span data-long="8">8 characters or more</span>'])
            <button type="submit" class="btn btn--main btn--wide">Save my new password</button>
        </form>
    </div>
    <p class="under">The link doesn't work? <a href="{{ route('password.request') }}">Ask for a new one</a></p>
</div>
@endsection
