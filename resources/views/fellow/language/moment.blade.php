{{-- A workplace moment: read the scene, speak with the structure walking along, then see what was strong and what to change (component "moment" in resources/js/portal/speak.js). --}}
@extends('layouts.app')

@section('title', $moment['title'])
@section('crumb', $moment['title'])
@section('deep', '1')

@php
    $labels = $content['rating_labels'] ?? [];
    [$minS, $maxS] = $moment['seconds'] ?? [45, 120];
    $structure = $moment['structure'] ?? [];
    $cfg = ['transcribeUrl' => route('language.transcribe', $moment['chapter']), 'rateUrl' => route('language.rate', $moment['chapter']), 'canTranscribe' => $canTranscribe, 'maxSeconds' => min(300, $maxS + 60),
        'from' => $minS, 'to' => $maxS, 'steps' => count($structure), 'labels' => $labels, 'terms' => $terms->pluck('term'),
        'past' => $past->map(fn ($s) => \App\Http\Controllers\Fellow\LanguageController::speechJson($s, $track))->values()];
    $after = !empty($here) && !$here['check_passed'] && $here['words'] > 0
        ? ['icon' => 'target', 'small' => "Chapter {$label}", 'title' => 'Check the words of this chapter', 'note' => 'Ten questions. You need it before the chapter project.', 'url' => route('language.check', $moment['chapter']), 'cta' => 'Take the check'] : null;
@endphp

@section('content')
<div class="page" x-data="moment({{ Js::from($cfg) }})">
    <header class="ph"><div><a class="les__up" href="{{ route('language.index') }}">@include('portal.i', ['i' => 'left'])Speak like a pro</a><h1>{{ $moment['title'] }}</h1><p>{{ $moment['situation'] }}</p></div></header>

    <div class="two">
        <div>
            {{-- What came back --}}
            <template x-if="result">
                <section class="box said" x-ref="result">
                    <div class="said__top"><div class="dial dial--l is-seen" :style="{ '--v': result.overall / 4 }" role="img" :aria-label="`${result.overall.toFixed(1)} of 4`"><svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="18"/><circle class="dial__v" cx="22" cy="22" r="18"/></svg><b x-text="result.overall.toFixed(1)"></b></div>
                        <div><h2 x-text="say(result.overall)"></h2><p class="muted" x-text="result.feedback.summary"></p><p class="tells is-ok" x-show="before && delta > 0">@include('portal.i', ['i' => 'growth'])<span x-text="`${delta.toFixed(1)} better than last time`"></span></p></div></div>
                    @include('portal.parts.rateds', ['of' => 'result.scores', 'say' => 'labels[String(s.score)]'])
                    <template x-if="result.feedback.better_line"><div class="sayings">
                        <p class="saying is-weak" x-show="result.feedback.better_line.you_said"><small>You said</small><span x-text="result.feedback.better_line.you_said"></span></p>
                        <p class="saying is-strong"><small>Stronger</small><span x-text="result.feedback.better_line.stronger"></span></p></div></template>
                    <div class="said__two">
                        <div x-show="result.feedback.strengths?.length"><h3>What worked</h3><ul class="points"><template x-for="s in (result.feedback.strengths || [])" :key="s"><li class="is-ok">@include('portal.i', ['i' => 'check'])<span x-text="s"></span></li></template></ul></div>
                        <div x-show="result.feedback.fixes?.length"><h3>What to change</h3><ul class="points"><template x-for="f in (result.feedback.fixes || [])" :key="f.advice"><li>@include('portal.i', ['i' => 'arrow'])<span><b x-show="f.part" x-text="`${f.part}: `"></b><span x-text="f.advice"></span></span></li></template></ul></div>
                    </div>
                    <p x-show="result.terms_used.length" class="wordsaid"><span class="faint">Used well:</span><template x-for="t in result.terms_used" :key="t"><span class="state s-done">@include('portal.i', ['i' => 'check'])<span x-text="t"></span></span></template></p>
                    <ul class="dots-in" x-show="result.feedback.misused?.length"><template x-for="m in (result.feedback.misused || [])" :key="m.term"><li><b x-text="`${m.term}:`"></b> <span x-text="m.why"></span></li></template></ul>
                    <p class="muted small-t" x-show="result.mode === 'voice' && result.wpm" x-text="`${result.wpm} words a minute (120 to 160 is easy to follow), ${result.fillers} filler ${result.fillers === 1 ? 'word' : 'words'}.`"></p>
                    <div class="acts"><button type="button" class="b b--main" @click="again()">Say it once more</button></div>
                </section>
            </template>
            <div x-show="result" x-cloak>@include('portal.parts.onward', ['not' => 'talk', 'go' => $after])</div>

            {{-- Speaking --}}
            <section class="box box__in speakbox" x-show="!result" x-ref="speak" :class="recording && 'is-on'">
                <div class="speakbox__q"><div><small>Who is listening</small><p>{{ $moment['audience'] }}</p></div><div><small>Your task</small><p>{{ $moment['task'] }}</p></div></div>
                @if($structure)<ol class="cue" aria-label="A structure that works">@foreach($structure as $n => $s)<li :class="{ 'is-now': step === {{ $n }}, 'is-past': step > {{ $n }} }"><i></i><span>{{ $s }}</span></li>@endforeach</ol>@endif
                @include('portal.parts.speak', ['go' => 'rate()', 'button' => "'Get my rating'", 'live' => 'pace', 'hint' => "{$minS} to {$maxS} seconds. The steps above walk along with you. Only the text is kept, never your voice."])
            </section>
        </div>

        <aside>
            <section class="box box__in">
                <h2 class="h2">Words to use well</h2>
                <p class="muted small-t" style="margin-top:4px">Use the ones that fit. A word you use well counts towards making it yours.</p>
                <div class="wordsaid">@foreach($terms as $t)<button type="button" class="chip" :class="{ 'is-said': used.includes({{ Js::from($t['term']) }}), 'is-open': word === {{ Js::from($t['key']) }} }" :aria-expanded="word === {{ Js::from($t['key']) }}" @click="word = word === {{ Js::from($t['key']) }} ? null : {{ Js::from($t['key']) }}">{{ $t['term'] }}</button>@endforeach</div>
                @foreach($terms as $t)<div class="wordin" x-show="word === {{ Js::from($t['key']) }}" x-cloak><p>{{ $t['definition'] }}</p>@if($t['pro_says'])<p class="saying is-strong"><small>How a professional says it</small>{{ $t['pro_says'] }}</p>@endif</div>@endforeach
            </section>
            <section class="box box__in">
                <h2 class="h2">Good to know</h2>
                <ul class="dots-in" style="margin-top:8px">@foreach($moment['tips'] ?? [] as $tip)<li>{{ $tip }}</li>@endforeach</ul>
                <button type="button" class="text-link" style="margin-top:12px" x-show="!shown" @click="shown = true">Show me how others say it</button>
                <p class="faint small-t" x-show="!shown">Try it yourself first if you can. Comparing afterwards teaches more.</p>
                <div class="sayings" x-show="shown" x-cloak><p class="saying is-weak"><small>A beginner</small>{{ $moment['weak'] }}</p><p class="saying is-strong"><small>A professional</small>{{ $moment['strong'] }}</p>@if(!empty($content['example_note']))<p class="faint small-t">{{ $content['example_note'] }}</p>@endif</div>
            </section>
            <section class="box box__in" x-show="past.length" x-cloak>
                <h2 class="h2">Your tries</h2>
                <ul class="tries"><template x-for="p in past" :key="p.id"><li><details><summary><b x-text="p.overall.toFixed(1)"></b><span><span x-text="say(p.overall)"></span><small x-text="`${p.at}${p.mode === 'typed' ? ', typed' : ''}`"></small></span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><p class="saying" x-text="p.transcript"></p></details></li></template></ul>
            </section>
        </aside>
    </div>
</div>
@endsection
