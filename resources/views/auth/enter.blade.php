{{-- A one-time pass that does not come straight from the portal's or the admins' sign-in: somebody who was signed in at the website's
     address before the portal had its own, or a link in a message. The person says yes first, so nobody lands in an account that is
     not theirs (App\Support\PortalPass). A form and not a link: only this page can send it. --}}
@extends('layouts.door')

@section('title', $viewing ? 'Look at the portal' : 'Go on')
@section('referrer', 'same-origin')

@section('content')
<div class="solo">
    <h1 class="h2" style="overflow-wrap:anywhere">{{ $viewing ? 'Look at the portal as ' . $name . '?' : 'Go on as ' . $name . '?' }}</h1>
    <div class="perched">
        @include('door.kick')
        <div class="card">
            @if($viewing)<p>You see the portal the way this person sees it.</p>
            @else
                @if(\App\Support\Portals::isNew())<p>The portal has its own address now: <b>{{ \App\Support\Portals::name('app') }}</b>. Your work and your password are the same.</p>@endif
                <p style="overflow-wrap:anywhere">This opens the account <b>{{ $email }}</b>. Go on only if this is your own email address.</p>
                @if($now)<p style="overflow-wrap:anywhere">At the moment you are signed in here as {{ $now }}.</p>@endif
            @endif
            <form method="POST" action="{{ request()->url() }}" data-send="Opening…">@csrf<button type="submit" class="btn btn--main btn--wide">{{ $viewing ? 'Open the portal' : 'Yes, go on' }}</button></form>
            <a class="btn btn--soft btn--wide" href="{{ $viewing ? route('admin.fellows.index') : route('login') }}">{{ $viewing ? 'Back to the fellows' : ($now ? 'No, stay where I am' : 'No, sign in with my own account') }}</a>
        </div>
    </div>
</div>
@endsection
