{{--
    Ask a person from the team. In the page, or as a window opened from anywhere with
    $dispatch('ask-human', { question: '...', activity_id: '...', step_key: '...' })
    @param bool $inline
    @param array|null $about  id and title of the lesson the question may be about (only in the page)
--}}
@php
    $inline = $inline ?? false; $id = $inline ? 'ask-in' : 'ask-win';
    $eg = ['tone-ds' => 'group my sales by branch', 'tone-cy' => 'find the failed logins in the log file', 'tone-cl' => 'connect to my server with SSH', 'tone-se' => 'put my page online'][\App\Support\Portal::tone((request()->attributes->get('activeTrack') ?? auth()->user()->primaryTrack)?->track?->name)];
@endphp
<div x-data="askperson({{ Js::from(['url' => route('help.store'), 'csrf' => csrf_token(), 'inline' => $inline, 'about' => $inline ? ($about ?? null) : null]) }})" @unless($inline) @ask-human.window="show($event.detail)" @endunless>
    @unless($inline)<dialog class="win askwin" x-ref="win" aria-labelledby="{{ $id }}-t" @click="if ($event.target === $el) $el.close()">
        <div class="box__head"><h2 id="{{ $id }}-t">Ask a person</h2><button type="button" class="end" @click="$refs.win.close()" aria-label="Close">@include('portal.i', ['i' => 'x'])</button></div>@endunless
    <div class="askin" x-show="!sent">
        @unless($inline)<p class="muted">Somebody from the team answers, usually within a day. You get a message.</p>@endunless
        @if($inline && ($about ?? null))<label class="tick"><input type="checkbox" x-model="on"><span>It is about my lesson "{{ $about['title'] }}"</span></label>@endif
        <label><b>What do you want to do?</b><textarea class="field" rows="2" x-ref="want" x-model="want" maxlength="1200" placeholder="For example: {{ $eg }}"></textarea></label>
        <label><b>What did you try?</b><textarea class="field" rows="2" x-model="tried" maxlength="600" placeholder="The steps, or the part of the lesson"></textarea></label>
        <label><b>What do you see?</b><textarea class="field" rows="2" x-model="saw" maxlength="600" placeholder="The error message, copied exactly"></textarea></label>
        <p class="tells is-no" x-show="error" x-cloak role="alert">@include('portal.i', ['i' => 'alert'])<span x-text="error"></span></p>
        <div class="acts"><button type="button" class="b b--main" @click="send()" :disabled="busy || text.length < 15" x-text="busy ? 'Sending…' : 'Send to the team'"></button>
            @unless($inline)<a class="text-link" href="{{ route('help.index') }}">My questions and answers</a>@endunless</div>
    </div>
    <div class="empty" x-show="sent" x-cloak role="status"><span class="empty__kick">@include('landing.kick', ['id' => $id])</span><h3>It is with the team</h3><p x-text="sent"></p>@unless($inline)<div class="acts acts--mid"><button type="button" class="b" @click="$refs.win.close()">Go on</button></div>@endunless</div>
    @unless($inline)</dialog>@endunless
</div>
