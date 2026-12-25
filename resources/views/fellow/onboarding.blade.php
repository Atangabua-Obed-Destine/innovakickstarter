@extends('layouts.door')

@section('title', 'Your application')
@section('side') @include('door.me') @endsection

@section('content')
@php
    $p = $internshipProfile; $type = $user->fellow_type?->value;
    $say = fn (array $by) => collect($by)->map(fn ($text, $for) => '<span data-for="' . $for . '"' . ($for === $type ? '' : ' hidden') . '>' . e($text) . '</span>')->implode('');
    $types = [
        'academic' => ['book', 'For my school', 'My school or university asks for an internship.'],
        'corporate' => ['building', 'For my company', 'My company or organisation is sending me.'],
        'independent' => ['growth', 'On my own', 'I want to build tech skills for myself.'],
    ];
    $goals = [
        'first_internship' => 'Do my first internship', 'first_job' => 'Get my first job', 'career_switch' => 'Move into tech', 'promotion' => 'Grow in my current job',
        'freelance' => 'Find paying clients', 'startup' => 'Build my own product', 'portfolio' => 'Have projects to show', 'network' => 'Meet people in tech',
    ];
    $skills = (array) $user->skills; $chosen = (array) ($skills['goals'] ?? []);
    $when = ['3_months' => 'In 3 months', '6_months' => 'In 6 months', '12_months' => 'In a year', 'exploring' => "I don't know yet"];
@endphp
<div class="apply" data-apply data-type="{{ $type }}" data-step="{{ $step }}" @if($editing) data-editing @endif data-home="{{ route('fellow.onboarding') }}">
    @include('door.road', ['now' => $step])
    @include('door.notes')
    @if($p?->status === \App\Models\InternshipProfile::STATUS_NEEDS_REVISION)
        <div class="note note--warn"><b>The team asks you to change something:</b><p class="pre">{{ $p->review_notes ?: 'Please check your details and send them again.' }}</p></div>
    @endif
    <p class="note note--warn" data-problem role="alert" hidden></p>
    <noscript><p class="note note--warn">Please switch on JavaScript in your browser to continue.</p></noscript>

    {{-- 1. How are you joining --}}
    <form class="step" method="POST" data-key="type" action="{{ route('fellow.onboarding.save-type') }}" @if($step !== 'type') hidden @endif novalidate>
        @csrf
        <h1 class="h2">How are you joining us?</h1>
        <fieldset class="picks picks--3"><legend class="sr">How are you joining us?</legend>
            @foreach($types as $key => [$icon, $name, $text])
                <label class="pick"><input type="radio" name="fellow_type" value="{{ $key }}" @checked($type === $key)><svg><use href="#i-{{ $icon }}"/></svg><b>{{ $name }}</b><span>{{ $text }}</span></label>
            @endforeach
        </fieldset>
        <p class="err" data-err="fellow_type" role="alert" hidden></p>
        <div class="ends"><span></span><button type="submit" class="btn btn--main">Continue</button></div>
    </form>

    {{-- 2. The internship --}}
    <form class="step" method="POST" data-key="details" action="{{ route('fellow.onboarding.save-internship') }}" @if($step !== 'details') hidden @endif novalidate>
        @csrf
        <h1 class="h2">{!! $say(['academic' => 'Your school and internship', 'corporate' => 'Your company and internship', 'independent' => 'What you want to work on']) !!}</h1>
        <div class="card">
            <div class="pair">
                <div class="field"><label for="f-institution_name">{!! $say(['academic' => 'School or university', 'corporate' => 'Company or organisation', 'independent' => 'Your project or focus']) !!}<small data-for="independent" @if($type !== 'independent') hidden @endif> optional</small></label>
                    <div class="field__in"><input type="text" id="f-institution_name" name="institution_name" maxlength="255" value="{{ $p?->institution_name }}" autocomplete="organization"></div><p class="err" data-err="institution_name" role="alert" hidden></p></div>
                <div class="field"><label for="f-department">{!! $say(['academic' => 'Faculty or department', 'corporate' => 'Department', 'independent' => 'Field']) !!}<small> optional</small></label>
                    <div class="field__in"><input type="text" id="f-department" name="department" maxlength="255" value="{{ $p?->department }}"></div><p class="err" data-err="department" role="alert" hidden></p></div>
                <div class="field" data-for="academic" @if($type !== 'academic') hidden @endif><label for="f-academic_level">Your level</label>
                    <select id="f-academic_level" name="academic_level"><option value="">Choose</option>@foreach($academicLevels as $value => $name)<option value="{{ $value }}" @selected($p?->academic_level === $value)>{{ $name }}</option>@endforeach</select><p class="err" data-err="academic_level" role="alert" hidden></p></div>
                <div data-for="academic" @if($type !== 'academic') hidden @endif>@include('door.field', ['name' => 'student_id', 'label' => 'Student number', 'optional' => true, 'value' => $p?->student_id, 'max' => 100])</div>
            </div>

            <h2 class="h5">{!! $say(['academic' => 'Who follows your internship at school?', 'corporate' => 'Who follows your internship at work?', 'independent' => 'Do you have a mentor already?']) !!}</h2>
            <p class="hint">{!! $say(['academic' => "Your school supervisor. If you don't know yet, write your head of department.", 'corporate' => 'Your manager or the person who sends you.', 'independent' => 'If not, leave this empty: the I-NNOVA team follows you.']) !!}</p>
            <div class="pair">
                <div class="field"><label for="f-supervisor_name">Name<small data-for="independent" @if($type !== 'independent') hidden @endif> optional</small></label>
                    <div class="field__in"><input type="text" id="f-supervisor_name" name="supervisor_name" maxlength="255" value="{{ $p?->supervisor_name }}" autocomplete="off"></div><p class="err" data-err="supervisor_name" role="alert" hidden></p></div>
                @include('door.field', ['name' => 'supervisor_phone', 'label' => 'Phone', 'optional' => true, 'type' => 'tel', 'value' => $p?->supervisor_phone, 'max' => 50, 'autocomplete' => 'off'])
                @include('door.field', ['name' => 'supervisor_email', 'label' => 'Email', 'optional' => true, 'type' => 'email', 'value' => $p?->supervisor_email, 'max' => 255, 'autocomplete' => 'off'])
            </div>

            <h2 class="h5">How long does it last?</h2>
            <fieldset class="chips" data-lengths><legend class="sr">How long does it last?</legend>
                @foreach($predefinedDurations as $m)<label class="chip"><input type="radio" name="length" value="{{ $m }}" @checked($p && $p->duration_type === 'predefined' && (int) $p->predefined_duration_months === $m)><span>{{ $m === 12 ? '1 year' : $m . ' ' . Str::plural('month', $m) }}</span></label>@endforeach
                <label class="chip"><input type="radio" name="length" value="custom" @checked($p?->duration_type === 'custom')><span>I have exact dates</span></label>
            </fieldset>
            <div class="pair" data-dates hidden>
                <div class="field"><label for="f-start_date">First day</label><input type="date" id="f-start_date" name="start_date" min="{{ now()->toDateString() }}" value="{{ $p?->start_date?->format('Y-m-d') }}"><p class="err" data-err="start_date" role="alert" hidden></p></div>
                <div class="field"><label for="f-end_date">Last day</label><input type="date" id="f-end_date" name="end_date" min="{{ now()->addDay()->toDateString() }}" value="{{ $p?->end_date?->format('Y-m-d') }}"><p class="err" data-err="end_date" role="alert" hidden></p></div>
            </div>
            <p class="err" data-err="predefined_duration_months" role="alert" hidden></p>

            <h2 class="h5">{!! $say(['academic' => 'Internship letter', 'corporate' => 'Internship letter', 'independent' => 'A plan or outline']) !!} <small>optional</small></h2>
            <p class="hint">{!! $say(['academic' => "The letter from your school. No letter yet? You can bring it to your interview.", 'corporate' => 'The letter or agreement from your company.', 'independent' => 'If you already wrote down what you want to build.']) !!}</p>
            <label class="drop" data-drop><input type="file" name="internship_letter" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><svg><use href="#i-upload"/></svg><span data-file data-empty="Choose a file or take a photo">{{ $p?->internship_letter_path ? 'You already sent a file. Choose another one to replace it.' : 'Choose a file or take a photo' }}</span><small>PDF, Word, JPG or PNG, up to 5 MB</small></label>
            <p class="err" data-err="internship_letter" role="alert" hidden></p>

            @include('door.field', ['name' => 'notes', 'label' => 'Anything else we should know?', 'optional' => true, 'area' => 2, 'value' => $p?->notes, 'max' => 1000])
        </div>
        <div class="ends">@if($editing)<a class="btn btn--soft" href="{{ route('fellow.onboarding') }}">Cancel</a>@else<button type="button" class="btn btn--soft" data-back>Back</button>@endif<button type="submit" class="btn btn--main">{{ $editing ? 'Send my changes' : 'Continue' }}</button></div>
    </form>

    {{-- 3. How to reach you --}}
    <form class="step" method="POST" data-key="contact" action="{{ route('fellow.onboarding.save-profile') }}" @if($step !== 'contact') hidden @endif novalidate>
        @csrf
        <h1 class="h2">How can we reach you?</h1>
        <div class="card">
            @include('door.field', ['name' => 'phone', 'label' => 'Phone or WhatsApp', 'type' => 'tel', 'value' => $user->phone, 'autocomplete' => 'tel', 'max' => 20, 'placeholder' => '+237 6', 'hint' => 'We use it to plan your interview.'])
            @if(\App\Services\WhatsApp\Notices::offered())
                <div class="field"><label class="tick"><input type="checkbox" name="whatsapp" value="1" @checked(\App\Models\WhatsAppContact::where('user_id', $user->id)->first()?->agrees())><span>I-NNOVA may send me WhatsApp messages about my application, my work, my interviews, my fees, and messages from the team. I can stop them at any time by writing STOP. <a class="link" href="{{ route('privacy') }}" target="_blank" rel="noopener">How we use your number</a></span></label></div>
            @endif
            @include('door.field', ['name' => 'name', 'label' => 'Full name', 'value' => $user->name, 'autocomplete' => 'name', 'max' => 255, 'hint' => 'This is how it will appear on your attestation.'])
        </div>
        <div class="ends"><button type="button" class="btn btn--soft" data-back>Back</button><button type="submit" class="btn btn--main">Continue</button></div>
    </form>

    {{-- 4. Goals --}}
    <form class="step" method="POST" data-key="goals" action="{{ route('fellow.onboarding.save-goals') }}" @if($step !== 'goals') hidden @endif novalidate>
        @csrf
        <h1 class="h2">What do you want from this?</h1>
        <div class="card">
            <fieldset class="chips"><legend class="h5">Choose everything that fits</legend>
                @foreach($goals as $key => $name)<label class="chip"><input type="checkbox" name="goals[]" value="{{ $key }}" @checked(in_array($key, $chosen, true))><span>{{ $name }}</span></label>@endforeach
                <label class="chip"><input type="checkbox" name="exploring" value="1" @checked(!$chosen && ($skills['goal_timeline'] ?? null) === 'exploring')><span>I'm still exploring</span></label>
            </fieldset>
            <p class="err" data-err="goals" role="alert" hidden></p>
            <fieldset class="chips" data-first hidden><legend class="h5">Which one matters most?</legend>
                @foreach($goals as $key => $name)<label class="chip" hidden><input type="radio" name="primary_goal" value="{{ $key }}" @checked(($skills['primary_goal'] ?? null) === $key)><span>{{ $name }}</span></label>@endforeach
            </fieldset>
            <fieldset class="chips"><legend class="h5">When do you want to be ready?</legend>
                @foreach($when as $key => $name)<label class="chip"><input type="radio" name="goal_timeline" value="{{ $key }}" @checked(($skills['goal_timeline'] ?? null) === $key)><span>{{ $name }}</span></label>@endforeach
            </fieldset>
            @include('door.field', ['name' => 'goal_success_vision', 'label' => 'In one sentence: what would make you proud at the end?', 'optional' => true, 'area' => 2, 'value' => $skills['goal_success_vision'] ?? '', 'max' => 250])
        </div>
        <div class="ends"><button type="button" class="btn btn--soft" data-back>Back</button><button type="submit" class="btn btn--main" data-finish="{{ route('fellow.onboarding.complete') }}">Continue</button></div>
    </form>
    <p class="under">Each step is saved. You can stop here and sign in later to continue.</p>
</div>
@endsection
