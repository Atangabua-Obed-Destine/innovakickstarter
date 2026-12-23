{{--
    Choosing a pathway. The answers to the questions move the pathways at once; one pathway is open at a time,
    and what you choose is said again in one line before you save it (component "fork" in resources/js/portal/fork.js).
    @param array $forks from PathwayController::fork()
--}}
@extends('layouts.app')

@section('title', $major ? 'Your pathway' : 'Choose your pathway')

@php
    // A track may bring its own words; without them it is at least named for what it is.
    $words = (array) ($track->experience['pathway_words'] ?? []) + (\App\Support\Portal::tone($track->name) === 'tone-cy' ? [
        'intro' => 'Security is a family of jobs.', 'tools_label' => 'You work with:', 'stack_title' => 'Which tools will you work with?',
        'stack_help' => 'The recommended tools have starter files, reviewer guides and full mentor support. Other tools are allowed: your work is checked on what it shows.',
    ] : []) + [
        'intro' => ['tone-ds' => 'Data work is a family of jobs.', 'tone-cl' => 'Cloud work is a family of jobs.'][\App\Support\Portal::tone($track->name)] ?? 'Software is a family of jobs.',
        'tools_label' => 'You build with:',
        'stack_title' => 'Which stack will you build in?',
        'stack_help' => 'The recommended stack has starter files, reviewer guides and full mentor support. Another stack is allowed: your projects are checked on what they do, and lessons show the equivalent code.',
    ];
    $own = $chapters->filter(fn ($c) => !empty($c->pathways));
    $after = $chapters->filter(fn ($c) => empty($c->pathways) && $c->sequence_order > ($own->min('sequence_order') ?? PHP_INT_MAX));
    $names = collect($forks)->pluck('title', 'key');
    $cfg = ['quiz' => array_values($quiz), 'names' => $names, 'major' => $major, 'minors' => $minors, 'stacks' => (object) $stacks, 'first' => $forks[0]['key'] ?? null];
@endphp

@section('content')
<form method="POST" action="{{ route('curriculum.pathway.store') }}" class="page" x-data="fork({{ Js::from($cfg) }})">
    @csrf
    <header class="ph">
        <div>
            <h1>{{ $major ? 'Your pathway: ' . ($names[$major] ?? $major) : 'Choose your pathway' }}</h1>
            <p>{{ $words['intro'] }} After the shared chapters you go deep in one pathway, because that is what employers hire juniors for. You can change your mind later: finished work is always kept.</p>
            @unless($coreComplete)<p class="tells">@include('portal.i', ['i' => 'clock'])<span>You can choose now. Your pathway chapters open when you finish the shared core.</span></p>@endunless
        </div>
    </header>

    @if($quiz)
        <section class="box asker" x-show="!asking && !over" @if($major) hidden @endif>
            <span class="asker__k">@include('landing.kick', ['id' => 'ask'])</span>
            <div><h2>Not sure which one?</h2><p class="muted">Answer {{ count($quiz) }} short questions. The pathways move while you answer.</p></div>
            <button type="button" class="b b--main" @click="begin()">Find my fit</button>
        </section>
        <section class="quizz quizz--wide" x-show="asking" x-cloak aria-live="polite">
            <div class="quizz__dots" aria-hidden="true"><template x-for="(q, i) in quiz" :key="i"><i :class="{ 'is-now': i === n, 'is-set': answers[i] !== null }"></i></template></div>
            <template x-for="(q, i) in quiz" :key="i"><div x-show="i === n">
                <h2 class="quizz__q" x-text="q.question"></h2>
                <div class="quizz__o"><template x-for="(o, k) in q.options" :key="k"><button type="button" class="opt" :class="answers[i] === k && 'is-on'" @click="say(k)"><i x-text="'ABCDEF'[k]"></i><span x-text="o.text"></span></button></template></div>
            </div></template>
            <div class="quizz__low"><button type="button" class="text-link" x-show="n > 0" @click="n--">Back one question</button><button type="button" class="faint" @click="asking = false">Stop the questions</button></div>
        </section>
        <section class="box asker is-found" id="fits" x-show="over && !asking" x-cloak>
            <span class="asker__k">@include('landing.kick', ['id' => 'fit'])</span>
            <div>
                <h2><span x-text="best.length > 1 ? 'Two or more are equally close: ' : 'Your answers point to '"></span><b x-text="list(best)"></b></h2>
                <ul class="asker__why"><template x-for="t in fit.why.slice(0, 3)" :key="t"><li>@include('portal.i', ['i' => 'check'])<span>You said: "<span x-text="t"></span>"</span></li></template></ul>
                <p class="faint">It is a suggestion, not a test. Read it, compare it, and take what excites you.</p>
            </div>
            <button type="button" class="text-link" @click="begin()">Answer again</button>
        </section>
    @endif

    <div class="forks">
        <div class="forks__l" role="tablist" aria-label="Pathways">
            @foreach($forks as $f)
                <button type="button" role="tab" class="fork" id="tab-{{ $f['key'] }}" aria-controls="fork-{{ $f['key'] }}" :aria-selected="at === '{{ $f['key'] }}'" :class="{ 'is-at': at === '{{ $f['key'] }}', 'is-mine': choice === '{{ $f['key'] }}' }" @click="open('{{ $f['key'] }}')">
                    <span class="fork__i">@include('portal.i', ['i' => \App\Support\Portal::forkIcon($f['key']), 'ic' => 'i--l'])</span>
                    <span class="fork__t"><b>{{ $f['title'] }}</b>
                        <small x-show="!said">{{ $f['share'] ? $f['share']['n'] . ' of ' . $f['share']['of'] . ' adverts' : count($f['chapters']) . ' ' . Str::plural('chapter', count($f['chapters'])) }}</small>
                        <span class="fork__fit" x-show="said" x-cloak><span class="meter is-seen" :style="`--v: ${100 * score('{{ $f['key'] }}') / quiz.length}%`"><i></i></span><small x-text="`${score('{{ $f['key'] }}')} of ${said}`"></small></span>
                    </span>
                    <span class="state s-done" x-show="choice === '{{ $f['key'] }}'" @if($major !== $f['key']) x-cloak @endif>{{ $major === $f['key'] ? 'Yours' : 'Chosen' }}</span>
                    <span class="state s-here" x-show="choice !== '{{ $f['key'] }}' && best.includes('{{ $f['key'] }}')" x-cloak>Fits you</span>
                </button>
            @endforeach
        </div>

        <div class="forks__r">
            @foreach($forks as $f)
                @php $all = array_merge([$f['stack']], (array) $f['alternatives']); @endphp
                <section class="box forkin" id="fork-{{ $f['key'] }}" role="tabpanel" aria-labelledby="tab-{{ $f['key'] }}" x-show="at === '{{ $f['key'] }}'" @if(($major ?? $forks[0]['key']) !== $f['key']) x-cloak @endif>
                    <div class="forkin__top"><h2>{{ $f['title'] }}</h2><p>{{ $f['summary'] }}</p></div>

                    @if($f['demand'])
                        <div class="forkin__ask">
                            <h3>What employers say</h3>
                            @if($f['share'])<span class="ticks" aria-hidden="true">@for($i = 0; $i < $f['share']['of']; $i++)<i @if($i < $f['share']['n']) class="on" @endif></i>@endfor</span>@endif
                            <p>{{ $f['demand'] }}</p>
                            @if($f['why'])<details><summary class="text-link">Why these tools</summary><p>{{ $f['why'] }}</p></details>@endif
                        </div>
                    @endif

                    <div class="forkin__two">
                        <div>
                            <h3>Your chapters</h3>
                            <ol class="forkin__c">@foreach($f['chapters'] as $c)<li><span>{{ $c['title'] }}</span>@if($c['lessons'])<small>{{ $c['lessons'] }} lessons</small>@endif</li>@endforeach</ol>
                            @if($after->isNotEmpty())<p class="faint">Then everyone comes back together: {{ $after->map(fn ($c) => \App\Services\RoadService::name($c))->implode(', ') }}.</p>@endif
                        </div>
                        <div>
                            @if($f['builds'])<h3>What you build</h3><ul class="dots-in">@foreach($f['builds'] as $b)<li>{{ $b }}</li>@endforeach</ul>@endif
                            @if($f['roles'])<h3>Jobs it leads to</h3><ul class="dots-in">@foreach($f['roles'] as $r)<li>{{ $r }}</li>@endforeach</ul>@endif
                        </div>
                    </div>

                    <div class="forkin__tools">
                        @if($f['alternatives'])
                            <h3>{{ $words['stack_title'] }}</h3>
                            <div class="chips" role="radiogroup" aria-label="{{ $words['stack_title'] }}">
                                @foreach($all as $s)
                                    <label class="chip" :class="(choice === '{{ $f['key'] }}' && stack ? stack : {{ Js::from($f['stack']) }}) === {{ Js::from($s) }} && 'is-on'"><input type="radio" class="sr" value="{{ $s }}" :name="choice === '{{ $f['key'] }}' ? 'stack' : ''" :checked="choice === '{{ $f['key'] }}' && (stack || {{ Js::from($f['stack']) }}) === {{ Js::from($s) }}" @change="pick('{{ $f['key'] }}'); $nextTick(() => stack = {{ Js::from($s) }})">{{ $s }}@if($loop->first) (recommended)@endif</label>
                                @endforeach
                            </div>
                            <p class="faint">{{ $words['stack_help'] }}</p>
                        @elseif($f['stack'])
                            <h3>{{ rtrim($words['tools_label'], ':') }}</h3><p>{{ $f['stack'] }}</p>
                        @endif
                        @if($f['requirements'])<p class="tells">@include('portal.i', ['i' => 'alert'])<span>{{ $f['requirements'] }}</span></p>@endif
                        @if($f['certification'])<p class="tells">@include('portal.i', ['i' => 'award'])<span>{{ $f['certification'] }}</span></p>@endif
                    </div>

                    <div class="forkin__go">
                        <label class="b b--main b--l" x-show="choice !== '{{ $f['key'] }}'"><input type="radio" name="pathway" value="{{ $f['key'] }}" class="sr" x-model="choice">Choose {{ $f['title'] }}</label>
                        <p x-show="choice === '{{ $f['key'] }}'" @if($major !== $f['key']) x-cloak @endif class="tells is-ok">@include('portal.i', ['i' => 'check'])<span>{{ $f['title'] }} is your choice. {{ $major === $f['key'] ? '' : 'Save it in the bar below.' }}</span></p>
                    </div>
                </section>
            @endforeach
        </div>
    </div>

    @if($own->isNotEmpty())
        <section class="box extras" x-show="choice" @unless($major) x-cloak @endunless>
            <div class="box__head"><h2>Add a chapter from another pathway</h2><span class="end">Optional</span></div>
            <p class="box__in muted">It counts for your points and your job readiness, and it never holds up your own pathway. You can add one later too.</p>
            <ul class="extras__l">
                @foreach($own as $c)
                    <li x-show="choice && !{{ Js::from(array_values((array) $c->pathways)) }}.includes(choice)"><label><input type="checkbox" name="minors[]" value="{{ $c->id }}" x-model="extras"><span><b>{{ \App\Services\RoadService::name($c) }}</b><small>{{ $names->only((array) $c->pathways)->implode(', ') }} · {{ $c->curriculumActivities->count() }} lessons</small></span></label></li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="saver" x-show="choice" @unless($major) x-cloak @endunless>
        <p><b x-text="names[choice]"></b><span x-show="extras.length" x-text="` and ${extras.length} extra ${extras.length === 1 ? 'chapter' : 'chapters'}`"></span></p>
        <a class="b" href="{{ route('curriculum.index') }}">{{ $major ? 'Leave it as it is' : 'Not now' }}</a>
        <button type="submit" class="b b--main">{{ $major ? 'Save changes' : 'Choose this pathway' }}</button>
    </div>
</form>
@endsection
