{{-- The first time in the portal: Nova opens the door in four short scenes. Fellows who were here before the new look
     get the short version. It comes back until it was closed or finished (portal.welcomed), so nobody misses it by accident.
     @param bool $fresh somebody on their very first day; @param App\Models\Track $track --}}
@php
    $first = explode(' ', trim(auth()->user()->name))[0];
    $x = \App\Support\TrackExperience::for($track);
    $boss = $x?->hasStory() ? $x->manager() : null;
    $mentor = app(\App\Services\MentorService::class)->persona($track);
    $rooms = collect(app(\App\Support\Portal::class)->places(auth()->user()));
    $says = ['home' => 'Open this first. It tells you what to do today, and ticks it when you did it.', 'learn' => 'Your chapters and lessons, in order. Your place is always kept.', 'practice' => 'Short exercises, interviews to try, and typing. Mistakes cost nothing here.',
        'career' => 'What employers in this job ask for, and how close you are.', 'people' => 'Classmates, your AI mentor, and a person from the team when you need one.', 'me' => 'How far you have come, your weekly bar, your profile and your papers.'];
@endphp
<dialog class="win hi {{ \App\Support\Portal::tone($track->name) }}" id="hi" data-auto data-hi="{{ route('portal.welcomed') }}" aria-labelledby="hi-0">
    <div class="hi__stage" aria-hidden="true"><i></i><i></i><i></i><div class="hi__kick">@include('landing.kick', ['id' => 'hi', 'full' => true])</div></div>

    <section data-scene>
        <h2 id="hi-0" tabindex="-1">{{ $fresh ? "You're in, {$first}!" : "Welcome to the new portal, {$first}" }}</h2>
        <p>{{ $fresh ? 'Here you learn a real job, one real task at a time. I\'m Nova, and I show you the way.' : 'Everything you did is still here. It is easier to find. I\'m Nova, and I tell you what to do next.' }}</p>
        <p class="hi__ask">How do you like it best?</p>
        <div class="hi__looks" role="group" aria-label="How the portal looks">
            @foreach(['dark' => 'Dark', 'light' => 'Light'] as $k => $name)
                <button type="button" data-look-set="{{ $k }}" aria-pressed="{{ \App\Support\Portal::look(auth()->user()) === $k ? 'true' : 'false' }}"><span class="mini mini--{{ $k }}" aria-hidden="true"><u></u><b></b><em></em><s></s><s></s><s></s></span><span>@include('portal.i', ['i' => $k === 'dark' ? 'moon' : 'sun']){{ $name }}</span></button>
            @endforeach
        </div>
        <p class="faint">You can change it at any time, behind your picture at the top.</p>
    </section>

    <section data-scene hidden>
        <h2 tabindex="-1">Six places, and you know them all</h2>
        <p>Press one to look inside.</p>
        <div class="hi__rooms" role="group" aria-label="The six places">@foreach($rooms as $k => $r)<button type="button" data-room="{{ $k }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">@include('portal.i', ['i' => $r['icon'], 'ic' => 'i--l']){{ $r['name'] }}</button>@endforeach</div>
        @foreach($rooms as $k => $r)
            <div class="hi__in" data-inside="{{ $k }}" @unless($loop->first) hidden @endunless><p><b>{{ $r['name'] }}.</b> {{ $says[$k] ?? '' }}</p>@if(count($r['pages']) > 1)<p class="faint">Inside: {{ collect($r['pages'])->pluck('name')->join(', ', ' and ') }}</p>@endif</div>
        @endforeach
    </section>

    <section data-scene hidden>
        <h2 tabindex="-1">How a lesson goes in {{ trim(preg_replace('/\(.*?\)/', '', $track->name)) }}</h2>
        <ol class="hi__way">@foreach(\App\Support\Portal::way($track->name) as [$icon, $name, $text])<li><i>@include('portal.i', ['i' => $icon, 'ic' => 'i--l'])</i><div><b>{{ $name }}</b><span>{{ $text }}</span></div></li>@endforeach</ol>
        <p class="faint">Most lessons need a computer. The daily review, posts and talks also work on a phone.</p>
    </section>

    <section data-scene hidden>
        <h2 tabindex="-1">You are never stuck alone</h2>
        <ol class="hi__way">
            <li><i>@include('portal.i', ['i' => 'help', 'ic' => 'i--l'])</i><div><b>Press "Stuck?" beside a step</b><span>You get a hint, an example, or the same thing in easier words.</span></div></li>
            <li><i class="face">{{ $mentor['initials'] ?? 'AI' }}</i><div><b>Ask {{ $mentor['name'] }}</b><span>Your AI mentor knows the lesson you are in, day and night.</span></div></li>
            <li><i>@include('portal.i', ['i' => 'users', 'ic' => 'i--l'])</i><div><b>Ask a person</b><span>Somebody from the I-NNOVA team reads your question and writes back.</span></div></li>
        </ol>
        @if($fresh && $boss)<div class="hi__boss"><span class="face face--l">{{ $boss['initials'] }}</span><p><b>{{ $boss['name'] }}</b> is waiting for you. Your first day{{ $x->company() ? ' at ' . rtrim($x->company(), '.') : '' }} takes about 20 minutes.</p></div>@endif
    </section>

    <footer class="hi__low">
        <span class="hi__dots" aria-hidden="true"><i class="is-on"></i><i></i><i></i><i></i></span>
        <button type="button" class="b" data-hi-back hidden>Back</button>
        <button type="button" class="b" data-hi-end @if($fresh) hidden @endif>Go on without a tour</button>
        <button type="button" class="b b--main" data-hi-next>{{ $fresh ? 'Continue' : 'Show me around' }}</button>
        <a class="b b--main" data-hi-end href="{{ $fresh ? route('curriculum.orientation') : route('dashboard') }}" hidden>{{ $fresh ? 'Start my first day' : 'Go to my list' }} @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
    </footer>
</dialog>
