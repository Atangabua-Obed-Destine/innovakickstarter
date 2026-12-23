{{--
    The first day ("Chapter 0"): nine short scenes at the track's company. One scene is on the page at a time; the list at
    the left (a line of dots on a phone) shows the way. Component "firstday" in resources/js/portal/first-day.js.
    Everything track-specific comes from tracks.experience.orientation, the rest from the track's real curriculum.
--}}
@extends('layouts.app')

@section('title', 'Your first day')
@section('crumb', 'Your first day')
@section('deep', '1')

@php
    $fellow = auth()->user();
    $first = explode(' ', trim($fellow->name))[0];
    $boss = $experience?->manager() ?? ['name' => 'The I-NNOVA team', 'title' => 'I-NNOVA Kickstarter', 'initials' => 'IK'];
    $company = $experience?->company();
    $at = $company ? ' at ' . rtrim($company, '.') : ''; // "Ltd." at the end of a sentence has one full stop
    $role = $experience?->role() ?? 'professional';
    $level = fn (\App\Enums\Tier $t) => $experience?->levelTitle($t) ?? $t->label();
    $names = ['welcome' => 'Your staff card', 'day' => 'A day in the job', 'myths' => 'Myth or fact', 'ladder' => 'Where it can lead', 'skills' => 'What seniors can do', 'toolkit' => 'How it works here', 'plan' => 'Your weeks', 'quiz' => 'The rules', 'commit' => 'Your promise'];
    $groups = ['work' => 'How the work goes', 'practice' => 'Where you practise', 'help' => 'Who helps you', 'after' => 'What you get'];
    $cfg = [
        'sections' => $sections, 'done' => array_values(array_intersect($record->sections_done ?? [], $sections)), 'names' => $names,
        'completed' => (bool) $record->completed_at, 'quizPassed' => (bool) $record->quiz_passed_at,
        'day' => $content['day'] ?? [], 'myths' => $content['myths'] ?? [], 'ladder' => array_reverse($content['ladder'] ?? []), 'skills' => $skills, 'skillLabels' => collect($skills)->pluck('label', 'key'),
        'plan' => $plan, 'quiz' => $quiz, 'defaults' => $defaults, 'letterCanOpen' => $letterCanOpen, 'bubbles' => count($letter), 'groups' => array_keys($groups),
        'urls' => ['section' => route('curriculum.orientation.section'), 'quiz' => route('curriculum.orientation.quiz'), 'complete' => route('curriculum.orientation.complete'), 'letter' => route('curriculum.orientation.letter')],
    ];
@endphp

@section('content')
<div class="fday" x-data="firstday({{ Js::from($cfg) }})" @keydown.window="keys($event)">
    <aside class="fday__way" :class="step === sections[0] && 'is-first'">
        <p class="fday__say"><b>Your first day{{ $at }}</b><span class="faint" x-text="completed ? 'Finished. Look at it again any time.' : `${doneCount()} of ${sections.length} done`">{{ count($cfg['done']) }} of {{ count($sections) }} done</span></p>
        <nav aria-label="The scenes of your first day">
            @foreach($sections as $n => $s)
                <button type="button" class="fday__s" :class="{ 'is-done': isDone('{{ $s }}'), 'is-now': step === '{{ $s }}' }" :disabled="!canVisit('{{ $s }}')" :aria-current="step === '{{ $s }}' ? 'step' : null" @click="go('{{ $s }}')" aria-label="{{ $n + 1 }}. {{ $names[$s] }}">
                    <i><span x-show="!isDone('{{ $s }}')">{{ $n + 1 }}</span><span x-show="isDone('{{ $s }}')" x-cloak>@include('portal.i', ['i' => 'check'])</span></i><b>{{ $names[$s] }}</b></button>
            @endforeach
        </nav>
        @if($required)<p class="faint fday__why">Chapter 1 opens when you finish. You can stop and come back: your place is kept.</p>@endif
    </aside>

    <div class="fday__stage" x-ref="stage">
        @if(session('warning'))<div class="note note--warn">@include('portal.i', ['i' => 'info'])<div><p>{{ session('warning') }}</p></div></div>@endif

        {{-- 1. The manager's letter, as messages, and the staff card --}}
        <section x-show="step === 'welcome'" class="scene">
            <h1 tabindex="-1">Welcome{{ $experience?->team() ? ' to the ' . $experience->team() : '' }}, {{ $first }}</h1>
            <div class="scene__two">
                <div class="chatty">
                    <div class="chatty__who"><span class="face face--l">{{ $boss['initials'] }}</span><span><b>{{ $boss['name'] }}</b><small>{{ $boss['title'] }}</small></span></div>
                    @foreach($letter as $n => $part)<div class="chatty__b lesson-md" x-show="read > {{ $n }}" @if($n) x-cloak @endif>{{ \App\Support\LessonMarkdown::render($part) }}</div>@endforeach
                    <div class="chatty__b chatty__dots" x-show="writing" x-cloak><span class="dots"><i></i><i></i><i></i></span></div>
                    <div class="chatty__do" x-show="read < bubbles && !writing"><button type="button" class="b" @click="more()">Go on</button><button type="button" class="text-link" @click="read = bubbles">Show the whole letter</button></div>
                </div>
                <div class="card-in">
                    <div class="idc" :class="completed && 'is-ok'">
                        <div class="idc__top"><b>{{ $company ?? 'I-NNOVA Kickstarter' }}</b><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="#fff" d="M13 2 5 13.500h5L9 22l8-11.500h-5z"/></svg></div>
                        <div class="idc__in">
                            <span class="face idc__pic">@if($fellow->avatar ?? null)<img src="{{ $fellow->avatar }}" alt="">@else{{ $fellow->initials ?? mb_substr($first, 0, 1) }}@endif</span>
                            <p class="idc__n">{{ $fellow->name }}</p><p class="idc__r">{{ $level(\App\Enums\Tier::ROOKIE) }}</p>
                            <dl><div><dt>Team</dt><dd>{{ $experience?->team() ?? $track->name }}</dd></div><div><dt>Staff number</dt><dd>{{ $staffNumber }}</dd></div><div><dt>First day</dt><dd>{{ $startedOn->format('j M Y') }}</dd></div><div><dt>Next level</dt><dd>{{ $level(\App\Enums\Tier::INTERN) }}</dd></div></dl>
                        </div>
                        <span class="idc__stamp" x-text="completed ? 'ON THE TEAM' : 'ORIENTATION PENDING'">ORIENTATION PENDING</span>
                    </div>
                    @if($classmates->isNotEmpty())<p class="faint">{{ $classmates->take(3)->join(', ', ' and ') }}{{ $classmates->count() > 3 ? ' and others' : '' }} already {{ $classmates->count() === 1 ? 'has' : 'have' }} theirs.</p>@endif
                    <button type="button" class="b b--main b--l" @click="next()">Take my staff card</button>
                </div>
            </div>
        </section>

        {{-- 2. A day in the job --}}
        @if(in_array('day', $sections, true))
        <section x-show="step === 'day'" x-cloak class="scene">
            <h2 tabindex="-1">What does a {{ $role }} do all day?</h2>
            <p class="lead">Walk through one real working day{{ $at }}. You practise all of it in this track.</p>
            <div class="sched">
                <div class="sched__l" role="group" aria-label="The day">
                    <template x-for="(m, i) in day" :key="i"><button type="button" :class="{ 'is-on': at.day === i, 'is-seen': seen.day.includes(i) }" :aria-pressed="at.day === i" @click="look('day', i)"><time x-text="m.time"></time><span x-text="m.title"></span></button></template>
                </div>
                <template x-for="i in [at.day]" :key="i">
                    <article class="story">
                        <p class="story__e" aria-hidden="true" x-text="day[i].icon"></p>
                        <p class="faint" x-text="day[i].time"></p><h3 x-text="day[i].title"></h3><p x-text="day[i].story"></p>
                        <p class="story__l" x-show="day[i].lesson" x-text="day[i].lesson"></p>
                        <p class="tells" x-show="day[i].chapter">@include('portal.i', ['i' => 'book'])<span x-text="`You learn this in Chapter ${day[i].chapter}${chapterName(day[i].chapter)}`"></span></p>
                        <button type="button" class="b" x-show="i + 1 < day.length" @click="look('day', i + 1)"><span x-text="`Next: ${day[i + 1]?.time}`"></span> @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</button>
                    </article>
                </template>
            </div>
            @include('fellow.curriculum._first-day-ends', ['can' => "seen.day.length >= day.length || isDone('day')", 'step' => 'day', 'why' => '`${seen.day.length} of ${day.length} moments`'])
        </section>
        @endif

        {{-- 3. Myth or fact --}}
        @if(in_array('myths', $sections, true))
        <section x-show="step === 'myths'" x-cloak class="scene">
            <h2 tabindex="-1">Myth or fact?</h2>
            <p class="lead">People say many things about this job. What do you think?</p>
            <div class="quizz">
                <div class="quizz__dots" aria-hidden="true"><template x-for="(m, i) in myths" :key="i"><i :class="{ 'is-ok': mythLog[i] === true, 'is-no': mythLog[i] === false, 'is-now': i === mythIndex }"></i></template></div>
                <template x-if="mythIndex < myths.length">
                    <div>
                        <template x-for="i in [mythIndex]" :key="i"><p class="quizz__q" x-text="myths[i].claim"></p></template>
                        <div class="quizz__two" x-show="mythAnswer === null"><button type="button" class="b b--l" @click="answerMyth(false)">@include('portal.i', ['i' => 'x'])Myth</button><button type="button" class="b b--l" @click="answerMyth(true)">@include('portal.i', ['i' => 'check'])Fact</button></div>
                        <div x-show="mythAnswer !== null" class="quizz__a" :class="mythAnswer === myths[mythIndex].truth ? 'is-ok' : 'is-no'" role="status">
                            <b x-text="(mythAnswer === myths[mythIndex].truth ? 'Right. ' : 'Not quite. ') + (myths[mythIndex].truth ? 'It is a fact.' : 'It is a myth.')"></b><p x-text="myths[mythIndex].explain"></p>
                            <button type="button" class="b b--main" @click="nextMyth()" x-text="mythIndex + 1 < myths.length ? 'Next' : 'See how I did'"></button></div>
                    </div>
                </template>
                <template x-if="mythIndex >= myths.length">
                    <div class="quizz__end"><span class="empty__kick">@include('landing.kick', ['id' => 'myth'])</span><p class="quizz__q" x-text="`${mythLog.filter(Boolean).length} of ${myths.length} right`"></p>
                        <p class="muted" x-text="mythLog.filter(Boolean).length >= myths.length - 1 ? 'You already do what professionals do: you question what everybody believes.' : 'That is why we start here. Now you know more than most people who apply for this job.'"></p>
                        <button type="button" class="text-link" @click="mythIndex = 0; mythLog = []; mythAnswer = null">Play again</button></div>
                </template>
            </div>
            @include('fellow.curriculum._first-day-ends', ['can' => "mythIndex >= myths.length || isDone('myths')", 'why' => '`${Math.min(mythIndex, myths.length)} of ${myths.length}`'])
        </section>
        @endif

        {{-- 4. The career ladder --}}
        @if(in_array('ladder', $sections, true))
        <section x-show="step === 'ladder'" x-cloak class="scene">
            <h2 tabindex="-1">From your first day to the top</h2>
            <p class="lead">Every senior climbed these steps. Press one to see what people there do all day.</p>
            <div class="stairs-in">
                <div class="stairs" role="group" aria-label="The levels">
                    <template x-for="(r, i) in ladder" :key="i"><button type="button" :style="`--n:${ladder.length - 1 - i}`" :class="{ 'is-on': at.ladder === i, 'is-seen': seen.ladder.includes(i), 'is-beyond': isBeyond(i) }" :aria-pressed="at.ladder === i" @click="look('ladder', i)">
                        <span aria-hidden="true" x-text="r.icon"></span><span><b x-text="r.title"></b><small x-text="r.years"></small></span>
                        <em x-show="r.marker === 'you'">You, today</em><em class="is-goal" x-show="r.marker === 'finish'">The end of this program</em></button></template>
                </div>
                <template x-for="i in [at.ladder]" :key="i">
                    <article class="story">
                        <h3 x-text="ladder[i].title"></h3><p class="faint" x-text="ladder[i].years"></p>
                        <h4>What they do</h4><p x-text="ladder[i].does"></p><h4>What people trust them with</h4><p x-text="ladder[i].trusted"></p>
                        <div class="story__box" x-show="ladder[i].program"><b x-text="isBeyond(i) ? 'What you plant here' : 'In this program'"></b><p x-text="ladder[i].program"></p></div>
                    </article>
                </template>
            </div>
            @if(!empty($content['ladder_note']))<p class="faint">{{ $content['ladder_note'] }}</p>@endif
            @include('fellow.curriculum._first-day-ends', ['can' => "seen.ladder.length >= Math.min(3, ladder.length) || isDone('ladder')", 'step' => 'ladder', 'why' => "seen.ladder.length < 3 ? `Look at \${3 - seen.ladder.length} more` : ''"])
        </section>
        @endif

        {{-- 5. What seniors can do --}}
        @if(in_array('skills', $sections, true))
        <section x-show="step === 'skills'" x-cloak class="scene">
            <h2 tabindex="-1">What a senior can do, and where you learn it</h2>
            <p class="lead">These {{ count($skills) }} skills make a senior {{ $role }}. Press the ones you are curious about.</p>
            <div class="skills" role="group" aria-label="The skills">
                @foreach($skills as $i => $s)<button type="button" :class="{ 'is-on': at.skills === {{ $i }}, 'is-seen': seen.skills.includes({{ $i }}) }" :aria-pressed="at.skills === {{ $i }}" @click="look('skills', {{ $i }})">{{ $s['label'] }}</button>@endforeach
            </div>
            <template x-for="i in [at.skills]" :key="i">
                <article class="story">
                    <h3 x-text="skills[i].label"></h3><p class="muted" x-text="skills[i].description"></p>
                    <template x-if="skills[i].senior"><div><h4>A senior can</h4><p x-text="skills[i].senior"></p></div></template>
                    <h4>Where you train it</h4>
                    <div class="heat"><template x-for="c in plan.chapters" :key="c.number"><span :class="'l' + heat(i, c.number)" :data-tip="heatSays(i, c)" tabindex="0" x-text="c.number"></span></template></div>
                    <ul class="story__ul"><template x-for="(a, j) in skills[i].activities.slice(0, 4)" :key="j"><li><span class="faint" x-text="'Chapter ' + a.chapter"></span><span x-text="a.title"></span></li></template></ul>
                    <p class="faint" x-show="skills[i].activities.length > 4" x-text="`and ${skills[i].activities.length - 4} more lessons`"></p>
                    <p class="faint" x-show="!skills[i].activities.length">This one grows in the whole track.</p>
                </article>
            </template>
            @include('fellow.curriculum._first-day-ends', ['can' => "seen.skills.length >= Math.min(3, skills.length) || isDone('skills')", 'step' => 'skills', 'why' => "seen.skills.length < 3 ? `Look at \${3 - seen.skills.length} more` : ''"])
        </section>
        @endif

        {{-- 6. How it works here --}}
        <section x-show="step === 'toolkit'" x-cloak class="scene">
            <h2 tabindex="-1">How it works here</h2>
            <p class="lead">Four things to know. Press a line to read more.</p>
            <div class="tabs-in tabs-in--l" role="group" aria-label="What to look at">@foreach($groups as $k => $g)<button type="button" :class="{ 'is-on': group === '{{ $k }}' }" :aria-pressed="group === '{{ $k }}'" @click="group = '{{ $k }}'; look('groups', '{{ $k }}')">{{ $g }}<span x-show="seen.groups.includes('{{ $k }}') && group !== '{{ $k }}'">@include('portal.i', ['i' => 'check'])</span></button>@endforeach</div>
            @foreach($groups as $k => $g)
                <div class="tools" x-show="group === '{{ $k }}'" @unless($loop->first) x-cloak @endunless>
                    @foreach(collect($toolkit)->where('group', $k) as $t)<details @if($loop->first) open @endif><summary><i>@include('portal.i', ['i' => $t['icon']])</i><b>{{ $t['name'] }}</b>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><p>{{ $t['what'] }}</p><p class="tells">@include('portal.i', ['i' => 'arrow'])<span>{{ $t['gives'] }}</span></p></details>@endforeach
                    @if($k === 'work')<div class="habits"><div><h3>What works</h3><ul>@foreach($habits['do'] as $h)<li>@include('portal.i', ['i' => 'check']){{ $h['text'] }}</li>@endforeach</ul></div><div class="is-no"><h3>What makes people fall behind</h3><ul>@foreach($habits['avoid'] as $h)<li>@include('portal.i', ['i' => 'x']){{ $h['text'] }}</li>@endforeach</ul></div></div>@endif
                </div>
            @endforeach
            @include('fellow.curriculum._first-day-ends', ['can' => "seen.groups.length >= groups.length || isDone('toolkit')", 'why' => '`${seen.groups.length} of ${groups.length}`', 'step' => 'groups'])
        </section>

        {{-- 7. The weeks --}}
        <section x-show="step === 'plan'" x-cloak class="scene">
            <h2 tabindex="-1">How much time can you give this?</h2>
            <p class="lead">{{ count($plan['chapters']) }} chapters, planned over about {{ $plan['weeks'] }} weeks. The required work is about {{ $plan['total_hours'] }} hours.</p>
            <div class="weeks">
                <div>
                    <label for="fd-hours"><b>Hours a week</b><output x-text="form.weekly_hours"></output></label>
                    <input id="fd-hours" type="range" min="2" max="30" step="1" :style="`--h:${form.weekly_hours}`" x-model.number="form.weekly_hours">
                    <p><b>My study days</b></p>
                    <div class="weeks__d" role="group" aria-label="My study days"><template x-for="d in days" :key="d.k"><button type="button" :class="form.study_days.includes(d.k) && 'is-on'" :aria-pressed="form.study_days.includes(d.k)" @click="toggleDay(d.k)"><i :style="`height:${form.study_days.includes(d.k) ? Math.min(100, 18 + 14 * form.weekly_hours / form.study_days.length) : 6}%`"></i><span x-text="d.l"></span></button></template></div>
                    <p class="faint" x-show="form.study_days.length" x-text="`About ${perDay()} on each day.`"></p>
                </div>
                <div class="weeks__r" :class="paceOk() ? 'is-ok' : 'is-no'" role="status">
                    <p class="weeks__n"><b x-text="weeksNeeded()"></b> weeks</p><p x-text="`to finish the required work, so around ${endMonth()}.`"></p>
                    <p class="tells"><span x-show="paceOk()">@include('portal.i', ['i' => 'check'])</span><span x-show="!paceOk()">@include('portal.i', ['i' => 'alert'])</span><span x-text="paceOk() ? 'You keep up with the dates, with some time left to practise.' : `The dates are planned for ${plan.pace} hours a week. With less, lessons go past their date.`"></span></p>
                </div>
            </div>
            <div class="road-seg" aria-hidden="true"><template x-for="c in plan.chapters" :key="c.number"><i :style="'flex:' + Math.max(1, c.days)" :data-tip="`Chapter ${c.number}: ${c.title}, about ${c.hours} hours`" x-text="c.number"></i></template></div>
            <p class="faint">Each block is a chapter, as long as its planned days. These are rough numbers: what counts most is coming back regularly.</p>
            @include('fellow.curriculum._first-day-ends', ['can' => 'form.study_days.length', 'why' => "form.study_days.length ? '' : 'Choose at least one day'", 'say' => 'This is my plan'])
        </section>

        {{-- 8. The rules, one question at a time --}}
        <section x-show="step === 'quiz'" x-cloak class="scene">
            <h2 tabindex="-1">The rules, so nothing surprises you later</h2>
            <p class="lead" x-show="!quizPassed">{{ count($quiz) }} short questions. A wrong answer comes back until it is right.</p>
            <div class="quizz" x-show="!quizPassed">
                <div class="quizz__dots" aria-hidden="true"><template x-for="q in quiz" :key="q.key"><i :class="{ 'is-ok': results[q.key]?.correct, 'is-now': asked?.key === q.key, 'is-set': answers[q.key] !== undefined && !results[q.key] }"></i></template></div>
                <template x-for="q in [asked].filter(Boolean)" :key="q.key">
                    <div><p class="quizz__q" x-text="q.question"></p><p class="quizz__again" x-show="results[q.key] && !results[q.key].correct && answers[q.key] === undefined">Not quite last time. Read them again.</p>
                        <div class="quizz__o"><template x-for="(o, i) in q.options" :key="i"><button type="button" class="opt" :disabled="busy" @click="choose(q, i)"><i x-text="'ABCDE'[i]"></i><span x-text="o"></span></button></template></div></div>
                </template>
                <p class="muted" x-show="busy" role="status">Checking your answers...</p><p class="quizz__again" x-show="quizError" x-text="quizError" role="alert"></p>
            </div>
            <div class="quizz quizz__end" x-show="quizPassed" x-cloak><span class="empty__kick">@include('landing.kick', ['id' => 'rules'])</span><p class="quizz__q">All correct</p><p class="muted">You know the rules better than most people on their first day.</p>
                <ul class="quizz__why"><template x-for="q in quiz.filter((x) => results[x.key]?.explain)" :key="q.key"><li>@include('portal.i', ['i' => 'check'])<span x-text="results[q.key].explain"></span></li></template></ul></div>
            @include('fellow.curriculum._first-day-ends', ['can' => 'quizPassed', 'why' => "quizPassed ? '' : `\${Object.keys(answers).length} of \${quiz.length} answered`"])
        </section>

        {{-- 9. The promise --}}
        <section x-show="step === 'commit'" x-cloak class="scene">
            <h2 tabindex="-1">A promise to yourself</h2>
            <p class="lead">Write down what you want. Your letter is closed until you finish the track; then you open it and see how far you came.</p>
            <div class="scene__two scene__two--even">
                <form class="promise" @submit.prevent="commit()">
                    <label>The job I am working towards<input class="field" x-model="form.goal_role" maxlength="120" required></label>
                    <label>By<input type="month" class="field" x-model="form.goal_month" :min="minMonth" required></label>
                    <label>A letter to myself: why I do this, and what I want to be true at the end<textarea class="field" rows="6" x-model="form.why" maxlength="2000" placeholder="Dear me," required></textarea><small x-text="form.why.trim().length < 40 ? `A little more: ${40 - form.why.trim().length} letters` : 'It stays closed until you finish the track.'"></small></label>
                    <label>Sign with your full name<input class="field" x-model="form.signature" maxlength="120" placeholder="{{ $fellow->name }}" autocomplete="name" required></label>
                    <p class="quizz__again" x-show="commitError" x-text="commitError" role="alert"></p>
                    <p class="tells" x-show="saved" x-cloak role="status">@include('portal.i', ['i' => 'check'])<span>Your promise is saved.</span></p>
                    <div class="fday__ends"><button type="button" class="b" @click="back()">Back</button><span class="faint" x-show="!quizPassed">The rules come first.</span><button type="submit" class="b b--main b--l" :disabled="busy || !quizPassed || form.why.trim().length < 40 || !form.signature.trim()" x-text="busy ? 'Saving...' : (completed ? 'Save my changes' : 'Sign it')">Sign it</button></div>
                </form>
                <div class="promise__side">
                    <div class="paper"><p class="paper__s">{{ $track->name }}</p>
                        <p class="paper__t">I, <b x-text="form.signature.trim() || {{ Js::from($fellow->name) }}"></b>, become a <b x-text="form.goal_role || '...'"></b> by <b x-text="monthLabel()"></b>.</p>
                        <p>I study <b x-text="form.weekly_hours"></b> hours a week, on <span x-text="dayList()"></span>. When I am stuck, I ask. When I learn something, I explain it.</p>
                        <p class="paper__sig" x-text="form.signature" aria-hidden="true"></p><p class="paper__s">{{ now()->format('j F Y') }}</p></div>
                    <button type="button" class="text-link" @click="go('plan')">Change my hours or days</button>
                    <div class="env" x-show="completed" x-cloak><span>@include('portal.i', ['i' => 'mail', 'ic' => 'i--l'])</span><div><b x-text="letterText ? 'Your letter' : 'Your letter is closed'"></b><p x-show="!letterText" x-text="letterCanOpen ? 'You finished the track. You can open it now.' : 'It opens when you finish every required lesson.'"></p><p class="whitespace-pre-line" x-show="letterText" x-text="letterText"></p></div><button type="button" class="b b--main" x-show="letterCanOpen && !letterText" @click="openLetter()">Open it</button></div>
                </div>
            </div>
        </section>
    </div>

    <dialog class="win guide fday__won" x-ref="won" aria-labelledby="won-t">
        <div class="empty__kick" style="width:112px">@include('landing.kick', ['id' => 'won', 'full' => true])</div>
        <h2 id="won-t">You are on the team, {{ $first }}!</h2><p class="muted">Your staff card is stamped and Chapter 1 is open. {{ $boss['name'] }} has your first task ready.</p>
        <footer><a class="b" href="{{ route('dashboard') }}">Home</a><a class="b b--main" href="{{ route('today.next') }}">Open my first lesson @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a></footer>
    </dialog>
</div>
@include('partials.mentor.chat', ['track' => $track, 'contextType' => 'general', 'contextId' => null])
@endsection
