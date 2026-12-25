@extends('layouts.door')

@section('title', 'Start your tech career')
@section('description', 'Create your account and start your tech career in Software Engineering, Data Science, Cybersecurity or Cloud Engineering.')
@section('side')<span>Already have an account?</span> <a class="btn btn--s btn--soft" href="{{ route('login') }}">Sign in</a>@endsection

@section('content')
<div class="split">
    <div class="split__back paper paper--flat">@include('landing.pix')</div>
    <div class="split__say">
        <h1 class="h1 words" data-in>@foreach(['Start', 'your', 'tech', 'career'] as $i => $w)<span style="--w:{{ $i }}">{{ $w }}</span>@if($i < 3) @endif @endforeach</h1>
        <p class="lead">Software Engineering, Data Science, Cybersecurity or Cloud Engineering.</p>
    </div>
    <ol class="next">
        <li><b>Create your account</b><span>Your name, email and a password.</span></li>
        <li><b>Tell us how you join</b><span>From your school, from your company or on your own, for how long, and the track you want.</span></li>
        <li><b>Talk with us</b><span>The I-NNOVA team interviews you. Any fee is agreed after the interview.</span></li>
        <li><b>Start</b><span>Your portal opens with your first lesson.</span></li>
    </ol>
    <div class="split__form">
        <div class="perched">
            @include('door.kick')
            <form class="card" method="POST" action="{{ route('register') }}" data-send="Creating your account…">
                @csrf
                <h2 class="h4">Create your account</h2>
                @include('door.notes')
                @include('door.field', ['name' => 'name', 'label' => 'Full name', 'value' => old('name'), 'autocomplete' => 'name', 'required' => true, 'max' => 255, 'hint' => 'As it should appear on your attestation.'])
                @include('door.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => old('email'), 'autocomplete' => 'email', 'required' => true, 'max' => 255])
                @include('door.field', ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'hint' => '<span data-long="8">8 characters or more</span>'])
                <div class="field">
                    <label class="tick"><input type="checkbox" name="terms" value="1" required @checked(old('terms')) @error('terms') aria-invalid="true" @enderror><span>I agree that I-NNOVA may use the details I give to review my application and run my internship, and I will follow the programme's rules. <a class="link" href="{{ route('privacy') }}" target="_blank" rel="noopener">What we do with your details</a></span></label>
                    <p class="err" data-err="terms" role="alert" @unless($errors->has('terms')) hidden @endunless>{{ $errors->first('terms') }}</p>
                </div>
                <button type="submit" class="btn btn--main btn--wide">Create my account</button>
            </form>
        </div>
        <p class="under">School or company? <a href="mailto:{{ \App\Models\AdminSetting::get('attestation_org_email', 'contact@i-nnovacmr.com') }}?subject={{ rawurlencode('Working with I-NNOVA Kickstarter') }}">Write to us</a> to send your students or staff.</p>
    </div>
</div>
@endsection
