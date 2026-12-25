@extends('layouts.door')

@section('title', $user->hasRole('fellow') ? 'Your application' : 'Complete your profile')
@section('side') @include('door.me') @endsection

@section('content')
@php
    $fellow = $user->hasRole('fellow'); $recruiter = $user->hasRole('recruiter');
    $look = ['software-engineering' => ['se', 'code', 'Build the apps a growing business runs on.'], 'data-science' => ['ds', 'chart', 'Turn records nobody reads into decisions.'],
        'cybersecurity' => ['cy', 'shield', 'Protect banks, hospitals and mobile wallets.'], 'cloud-engineering' => ['cl', 'cloud', 'Keep real systems running in the cloud.']];
    $again = $fellow && $user->profile_completed_at; // still waiting for the team, back to change something
    $picked = old('track_id', $fellow ? $user->primaryTrack?->track_id : null);
    $saved = array_values(array_filter((array) old('skills', is_array($user->skills) ? ($user->skills['skills'] ?? []) : []), 'is_string'));
    $ideas = ['Microsoft Word', 'Excel', 'PowerPoint', 'Typing', 'Internet research', 'Teamwork', 'Writing', 'Public speaking', 'English', 'French', 'Maths', 'HTML and CSS', 'JavaScript', 'Python', 'SQL', 'Graphic design', 'Customer service'];
@endphp
<div class="apply">
    @if($fellow && !$again) @include('door.road', ['now' => 'profile']) @endif
    @include('door.notes')
    @if($errors->any())<p class="note note--warn" role="alert">{{ $errors->count() === 1 ? 'One answer needs' : $errors->count() . ' answers need' }} your attention below.</p>@endif
    <form class="step" method="POST" action="{{ route('profile.complete.store') }}" data-send="Sending…">
        @csrf
        <h1 class="h2">{{ $again ? 'Your track' : ($fellow ? 'Choose your track' : 'Complete your profile') }}</h1>
        @if($fellow)
            <fieldset class="picks picks--2"><legend class="sr">Track</legend>
                @foreach($tracks as $t)
                    @php [$tone, $icon, $line] = $look[$t->slug] ?? ['se', 'book', Str::limit((string) $t->description, 70)]; @endphp
                    <label class="pick tone-{{ $tone }}"><input type="radio" name="track_id" value="{{ $t->id }}" required @checked((string) $picked === (string) $t->id)><svg><use href="#i-{{ $icon }}"/></svg><b>{{ $t->name }}</b><span>{{ $line }}</span></label>
                @endforeach
            </fieldset>
            <p class="err" data-err="track_id" role="alert" @unless($errors->has('track_id')) hidden @endunless>{{ $errors->first('track_id') }}</p>
            <p class="under under--left">Not sure? <a href="{{ route('home') }}#tracks" target="_blank" rel="noopener">See what's inside each track</a></p>
        @endif

        <div class="card">
            <h2 class="h4">About you</h2>
            @if($fellow)
                @include('door.field', ['name' => 'headline', 'label' => 'You in one line', 'value' => old('headline', $user->headline), 'required' => true, 'max' => 150, 'hint' => 'For example: Computer science student in Bamenda'])
            @endif
            @include('door.field', ['name' => 'bio', 'label' => $fellow ? 'What do you study or do, and what do you want to learn?' : 'About you', 'area' => 3, 'value' => old('bio', $user->bio), 'required' => true, 'max' => 2000, 'hint' => '<span data-long="50">Two or three sentences: at least 50 characters</span>'])
            @include('door.field', ['name' => 'location', 'label' => 'Town and country', 'value' => old('location', $user->location), 'required' => true, 'max' => 255, 'placeholder' => 'Bamenda, Cameroon', 'autocomplete' => 'address-level2'])
            @if($fellow)
                <div class="field" data-skills data-saved="{{ json_encode($saved) }}">
                    <label for="f-skill">What can you already do?</label>
                    <p class="hint" id="f-skill-h">Choose at least 3. Small things count. You can also write your own.</p>
                    <div class="chips" data-ideas>@foreach(array_unique(array_merge($saved, $ideas)) as $idea)<label class="chip"><input type="checkbox" name="skills[]" value="{{ $idea }}" @checked(in_array($idea, $saved, true))><span>{{ $idea }}</span></label>@endforeach</div>
                    <div class="field__in"><input type="text" id="f-skill" maxlength="60" aria-describedby="f-skill-h" placeholder="Something else" autocomplete="off"><button type="button" class="field__eye" data-add>Add</button></div>
                    <p class="err" data-err="skills" role="alert" @unless($errors->has('skills') || $errors->has('skills.*')) hidden @endunless>{{ $errors->first('skills') ?: $errors->first('skills.*') }}</p>
                </div>
                <div class="pair">
                    @include('door.field', ['name' => 'linkedin_url', 'label' => 'LinkedIn', 'optional' => true, 'value' => old('linkedin_url', $user->linkedin_url), 'mode' => 'url', 'max' => 255, 'placeholder' => 'linkedin.com/in/your-name', 'hint' => 'No page yet? You can add it later.'])
                    @include('door.field', ['name' => 'github_url', 'label' => 'GitHub', 'optional' => true, 'value' => old('github_url', $user->github_url), 'mode' => 'url', 'max' => 255, 'placeholder' => 'github.com/your-name'])
                </div>
                <div class="field"><label for="f-availability">When can you start?</label>
                    <select id="f-availability" name="availability">@foreach(['immediate' => 'Now', '2_weeks' => 'In 2 weeks', '1_month' => 'In 1 month', '3_months' => 'In 3 months'] as $v => $l)<option value="{{ $v }}" @selected(old('availability', $user->availability) === $v)>{{ $l }}</option>@endforeach</select></div>
                <label class="tick"><input type="checkbox" name="open_to_opportunities" value="1" @checked($errors->any() ? old('open_to_opportunities') : (!$again || $user->is_public))><span>Show my profile to employers. Everybody with the link can open it. I can change this later in My profile.</span></label>
            @endif
            @if($recruiter)
                @include('door.field', ['name' => 'company_name', 'label' => 'Company name', 'value' => old('company_name', $user->company_name), 'required' => true, 'max' => 255])
                @include('door.field', ['name' => 'company_description', 'label' => 'What does your company do?', 'area' => 3, 'value' => old('company_description'), 'required' => true, 'max' => 2000, 'hint' => '<span data-long="50">At least 50 characters</span>'])
            @endif
        </div>
        <div class="ends">@if($again)<a class="btn btn--soft" href="{{ route('fellow.onboarding') }}">Cancel</a>@else<span></span>@endif<button type="submit" class="btn btn--main">{{ $again ? 'Save' : ($fellow ? 'Send my application' : 'Save my profile') }}</button></div>
    </form>
</div>
@endsection
