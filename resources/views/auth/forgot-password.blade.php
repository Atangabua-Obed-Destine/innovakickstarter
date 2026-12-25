@extends('layouts.door')

@section('title', 'Forgot your password')
@section('side')<a class="btn btn--s btn--soft" href="{{ route('login') }}">Back to sign in</a>@endsection

@section('content')
@php $orgEmail = (string) \App\Models\AdminSetting::get('attestation_org_email', 'contact@i-nnovacmr.com'); @endphp
<div class="solo">
    <h1 class="h2 words" data-in>@foreach(['Forgot', 'your', 'password?'] as $i => $w)<span style="--w:{{ $i }}">{{ $w }}</span>@if($i < 2) @endif @endforeach</h1>
    <div class="perched">
        @include('door.kick')
        @if($canEmail)
            <form class="card" method="POST" action="{{ route('password.email') }}" data-send="Sending…">
                @csrf
                @if(session('sent'))
                    <p class="note note--good" role="status">If there is an account with this email, a link is on its way. It works for 24 hours. Look in your spam folder too.</p>
                @endif
                <p>We'll send you a private link to choose a new one.</p>
                @include('door.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => old('email'), 'autocomplete' => 'username', 'required' => true])
                <button type="submit" class="btn btn--main btn--wide">Send me the link</button>
            </form>
        @else
            <div class="card">
                @if(\App\Support\Portals::isAdmin())
                    <p>A link for a new password can only be made for fellows. If you are an admin, ask the person who runs the platform to help you.</p>
                    <a class="btn btn--soft btn--wide" href="{{ \App\Support\Portals::link('app', '/forgot-password') }}">I am a fellow</a>
                @else
                <p>The I-NNOVA team sends you a private link, and you choose a new password yourself.</p>
                <ol class="dots">
                    <li>Write to <b>{{ $orgEmail }}</b> from the email you signed up with.</li>
                    <li>We check that it's you and send you the link.</li>
                    <li>Open it within 24 hours and choose your new password.</li>
                </ol>
                <a class="btn btn--main btn--wide" href="mailto:{{ $orgEmail }}?subject={{ rawurlencode('New password for my IKS account') }}&body={{ rawurlencode("Hello,\n\nI forgot my IKS password. Please send me a link to choose a new one.\n\nMy full name: \nMy WhatsApp number: \n") }}">Write the email</a>
                <button type="button" class="btn btn--soft btn--wide" data-copy="{{ $orgEmail }}">Copy the address</button>
                @endif
            </div>
        @endif
    </div>
</div>
@endsection
