{{-- The activity bubble (App\Services\Bubble): a round button on every page, and the panel it opens. resources/js/bubble.js fills it.
     @param string $side  fellow | admin --}}
@php
    $me = auth()->user(); $first = explode(' ', trim($me->name))[0]; $hour = now('Africa/Douala')->hour;
    $about = (string) request()->attributes->get('mentorHere'); // "activity:<id>" on the page of a lesson
    $conf = [
        'side' => $side, 'me' => $me->id, 'token' => csrf_token(), 'hello' => ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening')) . ", {$first}",
        'activity' => str_starts_with($about, 'activity:') ? substr($about, 9) : null,
        'urls' => $side === 'admin'
            ? ['news' => route('admin.bubble.index'), 'away' => route('admin.bubble.away'), 'people' => route('admin.bubble.find'), 'many' => route('admin.follow-up.index'), 'support' => route('admin.support.index')]
            : ['news' => route('bubble.index'), 'away' => route('bubble.away'), 'seen' => route('bubble.seen'), 'cards' => route('bubble.cards'), 'help' => route('help.store'), 'bell' => route('notifications.index')],
    ];
@endphp
@if($side === 'admin')<div class="kb-icons" aria-hidden="true">@include('portal.icons')</div>@endif
<div class="kb" id="kb" data-side="{{ $side }}" hidden>
    <button type="button" class="kb__btn" aria-expanded="false" aria-controls="kb-panel" aria-label="{{ $side === 'admin' ? 'What waits for you' : 'What needs you' }}">
        <span class="kb__ring" aria-hidden="true"></span><span class="kb__face" aria-hidden="true">@include('landing.kick', ['id' => 'kb-a', 'full' => false])</span><span class="kb__num" hidden></span>
    </button>
    <button type="button" class="kb__peek" hidden><b></b><span></span></button>
    <p class="sr" role="status"></p>
</div>
<dialog class="kb-panel" id="kb-panel" data-side="{{ $side }}" aria-labelledby="kb-title">
    <div class="kb-head">
        <button type="button" class="kb-i" data-kb-back hidden aria-label="Back to the list">@include('portal.i', ['i' => 'left'])</button>
        <span class="kb-head__face" aria-hidden="true">@include('landing.kick', ['id' => 'kb-b', 'full' => false])</span>
        <div class="kb-head__t"><h2 class="kb-title" id="kb-title" tabindex="-1"></h2><p class="kb-line"></p></div>
        <button type="button" class="kb-i kb-i--sound" data-kb-sound>@include('portal.i', ['i' => 'sound'])</button>
        <button type="button" class="kb-i" data-kb-shut aria-label="Close">@include('portal.i', ['i' => 'x'])</button>
    </div>
    <div class="kb-body"></div>
    <div class="kb-foot"></div>
</dialog>
<script type="application/json" id="kb-conf">@json($conf, JSON_HEX_TAG | JSON_HEX_AMP)</script>
@vite(['resources/css/bubble.css', 'resources/js/bubble.js'])
