{{-- Search (Ctrl K or /): pages first, then the fellow's own lessons, fetched the first time it opens.
     A question goes to the track's AI mentor and is answered right here. --}}
@php
    $mentor = $myTrack ? app(\App\Services\MentorService::class)->persona($myTrack) : null;
    $go = fn ($t, $n, $i, $u) => ['t' => $t, 'n' => $n, 'i' => $i, 'u' => $u, 'g' => 'Actions'];
    $items = collect($places)->flatMap(fn ($p) => collect($p['pages'])->map(fn ($x) => ['t' => $x['name'], 'n' => $x['about'], 'i' => $x['icon'], 'u' => $x['url'], 'g' => 'Pages']))
        ->push(['t' => 'Notifications', 'n' => 'Everything the team and the site told you', 'i' => 'bell', 'u' => route('notifications.index'), 'g' => 'Pages'])
        ->push($go('Do my next task', "The next thing on today's list", 'arrow', route('today.next')), $go('Edit my profile', 'Photo, links and skills', 'pencil', route('profile.edit')))
        ->push(['t' => 'Dark look', 'n' => 'Light text on a dark page', 'i' => 'moon', 'k' => 'dark', 'g' => 'Actions'], ['t' => 'Light look', 'n' => 'Dark text on a light page', 'i' => 'sun', 'k' => 'light', 'g' => 'Actions']);
    if ($mentor) {
        $items = collect(['What should I do now?', 'What should I fix first?', 'Where do I lose the most points?'])->map(fn ($q) => ['t' => $q, 'n' => "{$mentor['name']} answers from your own work", 'i' => 'spark', 'q' => $q, 'g' => "Ask {$mentor['short']}"])->concat($items);
    }
    $findData = ['lessons' => route('portal.lessons'), 'pages' => $items->values(), 'ask' => $mentor ? ['url' => route('ai-mentor.ask'), 'name' => $mentor['short'], 'chat' => route('ai-mentor.index')] : null];
@endphp
<dialog class="win find" id="find" aria-label="Search or ask">
    <div class="find__box">@include('portal.i', ['i' => 'search', 'ic' => 'i--l'])<input type="text" autocomplete="off" spellcheck="false" placeholder="{{ $mentor ? 'Search, or ask a question' : 'Search pages and lessons' }}" aria-label="Search pages and lessons, or ask a question" role="combobox" aria-expanded="true" aria-controls="find-list" maxlength="500"><button type="button" data-close aria-label="Close"><kbd>Esc</kbd></button></div>
    <div class="find__list" id="find-list" role="listbox" aria-label="Results"></div>
    @if($mentor)
        <div class="find__talk" hidden>
            <p class="find__q"></p>
            <div class="msg"><span class="face" aria-hidden="true">{{ $mentor['initials'] }}</span><div style="min-width:0"><small>{{ $mentor['name'] }}, AI mentor</small><div class="find__a lesson-md" aria-live="polite"></div></div></div>
            <p class="find__more"><button type="button" class="b" data-back>@include('portal.i', ['i' => 'left']) Search</button> <a class="b" href="{{ route('ai-mentor.index') }}">Go on in the chat</a> <a class="b" href="{{ route('help.index') }}">Ask a person</a></p>
        </div>
    @endif
    <div class="find__foot"><span><kbd>↑</kbd><kbd>↓</kbd> move</span><span><kbd>Enter</kbd> open</span>@if($mentor)<span class="only-wide">Type a question and {{ $mentor['short'] }} answers here</span>@endif</div>
</dialog>
<script type="application/json" id="find-data">{!! json_encode($findData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
