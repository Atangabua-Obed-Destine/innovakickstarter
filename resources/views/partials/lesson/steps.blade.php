{{--
    The work of a lesson as steps to tick. The step you are at is marked, finished ones fold to one line, and every step
    has its own help. Ticks live in the page's "lesson" component (resources/js/portal/lesson.js), which also moves the
    stages at the top and the checks at the end.
    @param \Illuminate\Support\Collection $sections  from App\Support\LessonSteps::parse(), without the reading part
    @param \App\Models\TrackCurriculumActivity $activity
    @param \Illuminate\Support\Collection $quickChecks
    @param bool $canTick
    @param array $tools  the pages of the portal each step sends the fellow to (App\Services\LessonToolService::forSteps)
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
                @php $dunno = $section['alone'] || preg_match("/don['’]t know/iu", html_entity_decode(strip_tags((string) $section['intro']), ENT_QUOTES)); @endphp
                <ol class="{{ $section['kind'] === 'steps' ? 'stepper' : 'selfs' }}">
                    @foreach($section['items'] as $item)
                        @php
                            $key = $item['key']; $isStep = $section['kind'] === 'steps';
                            $pages = $isStep ? ($tools[$key] ?? []) : [];
                            $waits = collect($pages)->contains(fn ($t) => $t['asks'] && !($t['result']['whole'] ?? false)); // the step is done on another page
                        @endphp
                        @if(!empty($item['lead']))<li class="stepper__lead lesson-md">{{ $item['lead'] }}</li>@endif
                        <li class="{{ $isStep ? 'step' : 'self' }}{{ $waits ? ' step--away' : '' }}" id="step-{{ str_replace(':', '-', $key) }}" data-key="{{ $key }}"
                            @if($item['asks']) {{-- open and answered: only the tick shows, so nothing moves while somebody types --}} :class="{ 'is-done': isOn('{{ $key }}') && !opened.includes('{{ $key }}'), 'is-ticked': isOn('{{ $key }}'), 'is-now': at === '{{ $key }}' }"
                            @else :class="{ 'is-done': isOn('{{ $key }}'), 'is-now': at === '{{ $key }}', 'is-open': opened.includes('{{ $key }}') }" @endif>
                            <button type="button" class="step__b" @click="toggle('{{ $key }}', $el)" :disabled="!cfg.canTick" :aria-pressed="isOn('{{ $key }}') ? 'true' : 'false'" aria-label="{{ Str::ucfirst($item['name']) }}{{ $item['asks'] ? ': write your answer' : ' is done' }}">
                                @if($isStep)<span aria-hidden="true">{{ $item['n'] }}</span>@endif
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>
                            </button>
                            @if($isStep)
                                <button type="button" class="step__fold" x-show="isOn('{{ $key }}'){{ $item['asks'] ? " && !opened.includes('{$key}')" : '' }}" x-cloak @click="fold('{{ $key }}')" :aria-expanded="opened.includes('{{ $key }}') ? 'true' : 'false'"><span class="when-shut">{{ Str::limit(trim((string) preg_replace(['/\s*\bCheck:.*$/s', '~\s*\(/[a-z-]+\)~'], '', $item['plain'])), 140) }}@if($item['asks'])<small x-text="brief('{{ $key }}')"></small>@endif</span><span class="when-open">{{ Str::ucfirst($item['name']) }}, {{ $item['asks'] ? 'answered' : 'done' }}</span>@include('portal.i', ['i' => 'down'])</button>
                            @endif
                            <div class="step__in">
                                <div class="lesson-md read">{{ $isStep ? $markCheck(\App\Services\LessonToolService::dress($item['html'], $pages !== [])) : $item['html'] }}</div>
                                @if($pages)
                                    <div class="step__away">
                                        @foreach($pages as $t)
                                            @if($t['result'])<div class="step__known {{ $t['result']['whole'] ? 'is-ok' : '' }}">@include('portal.i', ['i' => $t['result']['whole'] ? 'check' : 'clock'])<span>@include('portal.parts.known', ['result' => $t['result'], 'small' => $t['name'] . ', ' . ($t['result']['at']->isToday() ? 'today' : ($t['result']['at']->isYesterday() ? 'yesterday' : $t['result']['at']->format('j F'))) . '. ' . ($t['result']['whole'] ? 'It goes with your work by itself.' : 'Some parts are still open.')])</span></div>@endif
                                            @if($t['tells'])<p class="step__known">@include('portal.i', ['i' => 'info'])<span>{{ $t['tells'] }}</span></p>@endif
                                            <a class="b {{ $t['asks'] && !($t['result']['whole'] ?? false) ? 'b--main' : '' }}" href="{{ $t['url'] }}">@include('portal.i', ['i' => $t['icon']]){{ $t['cta'] }}@include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>
                                            @if($t['asks'] && !$t['result'])<p class="faint">Your result comes back to this step by itself. You need no screenshot.@if($t['key'] === 'typing-test')<span class="on-touch"> This one needs a real keyboard.</span>@endif</p>@endif
                                        @endforeach
                                    </div>
                                @endif
                                @if($item['asks'])@include('partials.lesson.answer', ['asks' => $item['asks'], 'name' => $item['name'], 'dunno' => $dunno, 'alone' => $section['alone'], 'next' => true])@endif
                                @if($isStep && !$section['alone'] && $item['asks'] !== 'rating')
                                    @php $plain = Str::limit($item['plain'], 300); $n = $item['name']; @endphp
                                    <div class="step__low" x-data="{ open: false }">
                                        @unless($item['asks'])<button type="button" class="b b--s step__done" x-show="cfg.canTick && !isOn('{{ $key }}')" @click="toggle('{{ $key }}', $el.closest('.step').querySelector('.step__b'))">@include('portal.i', ['i' => 'check'])Done, next step</button>@endunless
                                        <button type="button" class="step__help" @click="open = !open" :aria-expanded="open ? 'true' : 'false'">@include('portal.i', ['i' => 'help'])Stuck?</button>
                                        <div class="chips" x-show="open" x-cloak>
                                            <button type="button" class="chip" @click="$dispatch('mentor-ask', { message: {{ Js::from("I'm on {$n} of this lesson: \"{$plain}\". Can you explain this step more simply, with a small example?") }} }); open = false">Explain it more simply</button>
                                            <button type="button" class="chip" @click="$dispatch('mentor-ask', { message: {{ Js::from("I'm stuck on {$n}: \"{$plain}\". Give me a hint for the next small thing to try, not the full answer.") }} }); open = false">Give me a hint</button>
                                            <button type="button" class="chip" @click="$dispatch('mentor-ask', { message: {{ Js::from("For {$n} (\"{$plain}\"), show me a similar example on different data so I can see the idea, without solving my exercise.") }} }); open = false">Show an example</button>
                                            <button type="button" class="chip" @click="$dispatch('ask-human', { question: {{ Js::from("About {$n} of \"{$activity->title}\" (\"" . Str::limit($item['plain'], 120) . '"): ') }}, activity_id: '{{ $activity->id }}', step_key: '{{ $key }}' }); open = false">Ask a person</button>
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
