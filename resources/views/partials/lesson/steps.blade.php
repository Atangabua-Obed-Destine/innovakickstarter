{{--
    The work of a lesson as steps to tick. The step you are at is marked, finished ones fold to one line, and every step
    has its own help. Ticks live in the page's "lesson" component (resources/js/portal/lesson.js), which also moves the
    stages at the top and the checks at the end.
    @param \Illuminate\Support\Collection $sections  from App\Support\LessonSteps::parse(), without the reading part
    @param \App\Models\TrackCurriculumActivity $activity
    @param \Illuminate\Support\Collection $quickChecks
    @param bool $canTick
    @param bool $folded  the work is sent or approved: the steps are there to look back at
--}}
@php
    $firstSteps = $sections->search(fn ($s) => $s['kind'] === 'steps');
    $stepCount = $firstSteps !== false ? count($sections[$firstSteps]['items']) : 0;
    $placed = fn ($c) => $firstSteps !== false && $c['after_step'] && $c['after_step'] <= $stepCount;
    $placedChecks = $quickChecks->filter($placed)->groupBy('after_step');
    $endChecks = $quickChecks->reject($placed)->values();
    // "Check: 8 tests fail" at the end of a step is how the fellow sees that the step worked: it gets its own line.
    $markCheck = fn ($html) => new \Illuminate\Support\HtmlString(preg_replace('/(^|[\s>])(?:<strong>)?Check:(?:<\/strong>)?\s+(.+?)(?=<\/p>|<\/li>|<br|$)/s', '$1<span class="seen"><b>Check</b> $2</span>', (string) $html, 1));
    $number = 0;
@endphp
<{{ $folded ? 'details' : 'section' }} class="box steps" id="steps">
    <{{ $folded ? 'summary' : 'div' }} class="box__head">
        <h2>Your lesson, step by step</h2>
        @if($folded)<span class="end">Read it again</span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])@else<span class="end" x-text="count + ' of ' + cfg.keys.length"></span>@endif
    </{{ $folded ? 'summary' : 'div' }}>
    <span class="steps__bar" role="progressbar" aria-label="Steps done" :aria-valuenow="pct" aria-valuemin="0" aria-valuemax="100"><i :style="'width:' + pct + '%'"></i></span>
    @unless($canTick)
        <p class="steps__say">Read the steps first if you like. Press <b>Start</b> when you begin: then you can tick them, and the page remembers where you are.</p>
    @endunless
    <p class="steps__say weak" x-show="error" x-text="error" x-cloak role="alert"></p>

    @foreach($sections as $si => $section)
        <div class="part part--{{ $section['kind'] }}" id="ls-{{ $section['key'] }}">
            @if($section['title'])
                <h3>{{ $section['title'] }}@if($section['kind'] !== 'text')<span x-text="countIn({{ Js::from(array_column($section['items'], 'key')) }}) + ' of {{ count($section['items']) }}'"></span>@endif</h3>
            @endif
            @if(trim((string) $section['intro']) !== '')<div class="lesson-md read">{{ $section['intro'] }}</div>@endif

            @if($section['kind'] !== 'text')
                <ol class="{{ $section['kind'] === 'steps' ? 'stepper' : 'selfs' }}">
                    @foreach($section['items'] as $item)
                        @php $key = $item['key']; $isStep = $section['kind'] === 'steps'; @endphp
                        @if(!empty($item['lead']))<li class="stepper__lead lesson-md">{{ $item['lead'] }}</li>@endif
                        <li class="{{ $isStep ? 'step' : 'self' }}" id="step-{{ str_replace(':', '-', $key) }}" data-key="{{ $key }}"
                            :class="{ 'is-done': isOn('{{ $key }}'), 'is-now': at === '{{ $key }}', 'is-open': opened.includes('{{ $key }}') }">
                            <button type="button" class="step__b" @click="toggle('{{ $key }}', $el)" :disabled="!cfg.canTick" :aria-pressed="isOn('{{ $key }}') ? 'true' : 'false'" aria-label="{{ $isStep ? 'Step' : 'Point' }} {{ $item['n'] }} is done">
                                @if($isStep)<span aria-hidden="true">{{ $item['n'] }}</span>@endif
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>
                            </button>
                            @if($isStep)
                                <button type="button" class="step__fold" x-show="isOn('{{ $key }}')" x-cloak @click="fold('{{ $key }}')" :aria-expanded="opened.includes('{{ $key }}') ? 'true' : 'false'"><span>{{ Str::limit(trim((string) preg_replace('/\s*\bCheck:.*$/s', '', $item['plain'])), 140) }}</span>@include('portal.i', ['i' => 'down'])</button>
                            @endif
                            <div class="step__in">
                                <div class="lesson-md read">{{ $isStep ? $markCheck($item['html']) : $item['html'] }}</div>
                                @if($isStep)
                                    @php $plain = Str::limit($item['plain'], 300); $n = $item['n']; @endphp
                                    <div class="step__low" x-data="{ open: false }">
                                        <button type="button" class="b b--s step__done" x-show="cfg.canTick && !isOn('{{ $key }}')" @click="toggle('{{ $key }}', $el.closest('.step').querySelector('.step__b'))">@include('portal.i', ['i' => 'check'])Done, next step</button>
                                        <button type="button" class="step__help" @click="open = !open" :aria-expanded="open ? 'true' : 'false'">@include('portal.i', ['i' => 'help'])Stuck?</button>
                                        <div class="chips" x-show="open" x-cloak>
                                            <button type="button" class="chip" @click="$dispatch('mentor-ask', { message: {{ Js::from("I'm on step {$n} of this lesson: \"{$plain}\". Can you explain this step more simply, with a small example?") }} }); open = false">Explain it more simply</button>
                                            <button type="button" class="chip" @click="$dispatch('mentor-ask', { message: {{ Js::from("I'm stuck on step {$n}: \"{$plain}\". Give me a hint for the next small thing to try, not the full answer.") }} }); open = false">Give me a hint</button>
                                            <button type="button" class="chip" @click="$dispatch('mentor-ask', { message: {{ Js::from("For step {$n} (\"{$plain}\"), show me a similar example on different data so I can see the idea, without solving my exercise.") }} }); open = false">Show an example</button>
                                            <button type="button" class="chip" @click="$dispatch('ask-human', { question: {{ Js::from("About step {$n} of \"{$activity->title}\" (\"" . Str::limit($item['plain'], 120) . '"): ') }}, activity_id: '{{ $activity->id }}', step_key: '{{ $key }}' }); open = false">Ask a person</button>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </li>
                        @if($si === $firstSteps && $placedChecks->has($item['n']))
                            @foreach($placedChecks[$item['n']] as $check)<li class="stepper__lead">@include('partials.lesson.quick-check', ['check' => $check, 'after' => $key])</li>@endforeach
                        @endif
                    @endforeach
                </ol>
            @endif

            @if(trim((string) $section['outro']) !== '')<div class="lesson-md read mt-3">{{ $section['outro'] }}</div>@endif
            @if($si === $firstSteps)@foreach($endChecks as $check)@include('partials.lesson.quick-check', ['check' => $check, 'after' => null])@endforeach @endif
        </div>
    @endforeach
    @if($firstSteps === false)<div class="part">@foreach($endChecks as $check)@include('partials.lesson.quick-check', ['check' => $check, 'after' => null])@endforeach</div>@endif

    <div class="steps__end" x-show="cfg.canTick && cfg.working && cfg.keys.length && count === cfg.keys.length" x-cloak>
        <b>Every step is done.</b> <span class="muted">Look at your work once more, then send it.</span> <a class="text-link" href="#submit" @click="visit($event, '#submit')">Go to the end</a>
    </div>
</{{ $folded ? 'details' : 'section' }}>
