@extends('layouts.door')

@section('title', 'Your application')
@section('side') @include('door.me') @endsection

@section('content')
@php
    use App\Models\InternshipProfile as P;
    $day = fn ($d) => $d?->format('j F Y');
    $first = explode(' ', trim($user->name))[0];
    $open = in_array($profile->status, [P::STATUS_APPROVED, P::STATUS_ACTIVE], true);
    [$title, $text] = match ($profile->status) {
        P::STATUS_PENDING => ["We've got your application", "Thank you, {$first}. There is nothing more to do here for now."],
        P::STATUS_NEEDS_REVISION => ['One thing to change', $profile->review_notes ?: 'Please check your details and send them again.'],
        P::STATUS_APPROVED => ["You're in!", 'Your internship starts on ' . $day($profile->approved_start_date) . '. You can already look around your portal.'],
        P::STATUS_ACTIVE => ["You're in!", 'Your internship runs until ' . $day($profile->approved_end_date) . '.'],
        P::STATUS_COMPLETED => ['Your internship is complete', "Well done, {$first}. " . ($profile->approved_end_date ? 'It ended on ' . $day($profile->approved_end_date) . '. ' : '') . 'Your attestation is on its own page as soon as the team issues it.'],
        P::STATUS_REJECTED => ["We can't take this application", $profile->review_notes ?: 'Write to the I-NNOVA team to talk about it.'],
        default => ['This internship is closed', 'Write to the I-NNOVA team if you want to start again.'],
    };
    $message = null;
    if (!session()->has('impersonate_original_id')) {
        $box = app(\App\Services\AnnouncementService::class);
        if ($message = $box->pendingFor($user)) { $box->markSeen($message); }
    }
@endphp
<div class="solo solo--wide">
    @include('door.notes')
    @if($message?->announcement)
        <form class="note note--info" method="POST" action="{{ route('announcements.acknowledge', $message) }}">
            @csrf @if($message->announcement->action_url)<input type="hidden" name="open" value="1">@endif
            <b>{{ $message->announcement->title }}</b>
            <p class="pre">{{ $message->announcement->body }}</p>
            <small>{{ $message->announcement->sender?->name ? $message->announcement->sender->name . ', ' : 'I-NNOVA team, ' }}{{ $message->announcement->created_at->format('j M Y') }}</small>
            <button type="submit" class="btn btn--s btn--main">{{ $message->announcement->action_url ? ($message->announcement->action_label ?: 'Open') : "I've read this" }}</button>
        </form>
    @endif
    <div class="perched">
        @include('door.kick')
        <div class="card">
            <h1 class="h2--s">{{ $title }}</h1>
            <p class="lead pre">{{ $text }}</p>
            @if($profile->status === P::STATUS_PENDING)
                <ol class="track">
                    <li class="is-done"><b>Application sent</b><span>{{ $day($user->onboarding_completed_at ?? $profile->created_at) }}</span></li>
                    <li class="is-now"><b>We talk with you</b><span>The I-NNOVA team contacts you to plan your interview{{ $user->phone ? ', on ' . $user->phone : '' }} or at {{ $user->email }}. Any fee is agreed after it.</span></li>
                    <li><b>Your portal opens</b><span>Your first lesson{{ $track ? ' in ' . $track->name : '' }} is ready when you sign in.</span></li>
                </ol>
            @endif
            <div class="btns">
                @if($open)<a class="btn btn--main" href="{{ route('dashboard') }}">Open my portal</a>@endif
                @if($profile->status === P::STATUS_NEEDS_REVISION)<a class="btn btn--main" href="{{ route('fellow.onboarding', ['edit' => 1]) }}">Change my details</a>@endif
                @if($profile->status === P::STATUS_COMPLETED)<a class="btn btn--main" href="{{ route('fellow.attestation.show') }}">View my attestation</a><a class="btn btn--soft" href="{{ route('fees.index') }}">My fees</a>@endif
                @if(!$open)<a class="btn btn--soft" href="mailto:{{ $orgEmail }}?subject={{ rawurlencode('My IKS application: ' . $user->name) }}">Write to the team</a>@endif
            </div>
        </div>
    </div>
    <dl class="facts">
        <div><dt>{{ $profile->type === 'independent' ? 'Focus' : ($profile->type === 'corporate' ? 'Company' : 'School') }}</dt><dd>{{ $profile->institution_name }}</dd></div>
        <div><dt>{{ $profile->type === 'independent' ? 'Mentor' : 'Supervisor' }}</dt><dd>{{ $profile->supervisor_name }}</dd></div>
        <div><dt>Length</dt><dd>{{ $profile->approved_start_date && $profile->approved_end_date ? $day($profile->approved_start_date) . ' to ' . $day($profile->approved_end_date) : ($profile->start_date && $profile->end_date ? $day($profile->start_date) . ' to ' . $day($profile->end_date) : $profile->duration_label) }}</dd></div>
        @if($track)<div><dt>Track</dt><dd>{{ $track->name }}</dd></div>@endif
        <div><dt>Letter</dt><dd>{{ $profile->internship_letter_path ? 'Sent' : 'Not sent' }}</dd></div>
    </dl>
    @if($canEdit)<p class="under">Something wrong? <a href="{{ route('fellow.onboarding', ['edit' => 1]) }}">Change my details</a> or <a href="{{ route('profile.complete') }}">change my track</a></p>@endif
</div>
@endsection
