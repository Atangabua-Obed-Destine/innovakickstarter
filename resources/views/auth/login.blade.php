@extends('layouts.door')

@php $team = \App\Support\Portals::isAdmin(); $pwa = \App\Http\Controllers\PwaController::app(); @endphp
@section('title', $team ? 'Admin sign in' : 'Sign in')
@if(!$team)@section('description', 'Sign in to I-NNOVA Kickstarter.')@endif
@push('head') @include('pwa.head', ['light' => true]) @endpush
@section('side')
    @if($team)<span>Not an admin?</span> <a class="btn btn--s btn--soft" href="{{ \App\Support\Portals::link(\App\Support\Portals::APP, '/login') }}">Go to the portal</a>
    @else<span>New here?</span> <a class="btn btn--s btn--soft" href="{{ route('register') }}">Apply now</a>@endif
@endsection

@section('content')
<div class="solo">
    <h1 class="h2 words" data-in>@foreach($team ? ['Admin', 'sign', 'in'] : ['Welcome', 'back'] as $i => $w)<span style="--w:{{ $i }}">{{ $w }}</span>@if($i < ($team ? 2 : 1)) @endif @endforeach</h1>
    <div class="perched">
        @include('door.kick')
        <form class="card" method="POST" action="{{ route('login') }}" data-send="Signing in…" data-stale>
            @csrf
            @include('door.notes')
            @if(\App\Support\Portals::isNew() && !session('status') && !$errors->any())<p class="note note--info">The portal has its own address now: <b>{{ \App\Support\Portals::name('app') }}</b>. Your email and your password are the same.</p>@endif
            @include('door.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => old('email'), 'autocomplete' => 'username', 'required' => true])
            @include('door.field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true])
            <div class="between">
                <label class="tick"><input type="checkbox" name="remember" value="1" data-remember @checked(old('remember'))><span>Keep me signed in</span></label>
                <a class="link" href="{{ route('password.request') }}">Forgot password?</a>
            </div>
            <button type="submit" class="btn btn--main btn--wide">Sign in</button>
        </form>
    </div>
    @if(config('pwa.enabled'))
        {{-- Shown by the script only where the browser can install it, and hidden for 30 days after "Not now". --}}
        <section class="phone" id="install-card" hidden aria-labelledby="install-title">
            <img src="{{ \App\Http\Controllers\PwaController::icon($pwa['icons'] . '-192.png') }}" alt="" width="44" height="44">
            <div>
                <h2 id="install-title">Put {{ $pwa['short_name'] }} on your phone or computer</h2>
                <p>{{ $team ? 'It opens from its own icon, apart from the fellows\' app.' : 'It opens from its own icon and can remind you of today\'s work.' }}</p>
                <ol data-ios-steps hidden><li>Tap the Share button of your browser (the square with an arrow). If you do not see it, tap the three dots beside the address first, then "Share".</li><li>Choose "Add to Home Screen". If it is not in the list, tap "View More" first.</li><li>Tap "Add".</li></ol>
                <div class="btns"><button type="button" class="btn btn--s btn--main" data-install hidden>Install</button><button type="button" class="btn btn--s btn--soft" data-later>Not now</button></div>
            </div>
        </section>
    @endif
    @include('door.stem')
</div>
@endsection
