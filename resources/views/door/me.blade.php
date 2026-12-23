{{-- Top right for somebody who is signed in but whose portal is not open (yet). --}}
@php $me = auth()->user(); @endphp
<details class="me">
    <summary><span class="me__dot" aria-hidden="true">{{ Str::upper(collect(explode(' ', trim($me->name)))->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) }}</span><span class="me__name">{{ $me->name }}</span><svg><use href="#i-caret"/></svg></summary>
    <div class="me__box">
        <p>{{ $me->email }}</p>
        @if($me->hasRole('fellow') && $me->internshipProfile)
            @if($me->profile_completed_at)<a href="{{ route('fellow.onboarding') }}">My application</a>@endif
            <a href="{{ route('fees.index') }}">My fees</a>
            @if($me->internshipProfile->status === \App\Models\InternshipProfile::STATUS_COMPLETED)<a href="{{ route('fellow.attestation.show') }}">My attestation</a>@endif
        @endif
        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
    </div>
</details>
