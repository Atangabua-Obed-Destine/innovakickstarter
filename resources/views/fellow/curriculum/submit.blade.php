{{--
    Send a lesson for review, send it again, or send a better version of approved work. Only what this lesson asks
    for is on the page (App\Support\SendForm); the list at the side fills itself while the fellow works, and what is
    typed stays on the device until it is sent (resources/js/portal/send.js).
--}}
@extends('layouts.app')

@php
    use App\Enums\CurriculumStatus;
    use App\Support\LessonShape;

    $activity = $progress->curriculumActivity;
    $kind = LessonShape::kind($activity);
    $form = \App\Support\SendForm::for($activity);
    $back = $progress->status === CurriculumStatus::REJECTED;
    $url = route('curriculum.activity.show', $activity);
    $unity = app(\App\Services\UnityProjectCheckService::class)->isUnity($activity->build_check);
    $itch = $unity && !empty($activity->build_check['itch']);
    $contract = $activity->api_contract['checks'] ?? [];
    $oldFiles = array_values((array) $current?->evidence_files);
    $labNeeded = ($lab['required'] ?? false) && $lab['summary'] && $lab['summary']['found'] < $lab['summary']['total'];

    // Questions answered inside the lesson: they are the written work, or a part of it.
    $questions = \App\Support\LessonAnswers::parts($activity);
    $allWriting = $questions && \App\Support\LessonAnswers::areAll($activity);
    $own = isset($current?->evidence['answers']) ? ($current->evidence['own_text'] ?? '') : $current?->evidence_text;
    $before = $questions && filled($own) && !isset($current?->evidence['answers']) && \App\Support\LessonAnswers::count($activity, $progress->answers)[0] === 0; // sent before the lesson had boxes

    $measured = collect($asked)->every(fn ($t) => $t['result']['whole'] ?? false);
    $asks = array_values(array_filter([
        $asked ? ['key' => 'portal', 'name' => implode(' and ', array_column($asked, 'name')), 'must' => false] : null,
        $labNeeded || ($lab['summary']['total'] ?? 0) ? ['key' => 'lab', 'name' => 'Lab questions', 'must' => (bool) ($lab['required'] ?? false)] : null,
        $form['link'] ? ['key' => 'link', 'name' => $form['link']['name'], 'must' => $unity] : null,
        $form['live'] ? ['key' => 'live', 'name' => $form['live']['name'], 'must' => false] : null,
        $itch ? ['key' => 'itch', 'name' => 'Your itch.io page', 'must' => true] : null,
        $contract ? ['key' => 'api', 'name' => 'Address of your API', 'must' => true] : null,
        $questions && !$before ? ['key' => 'answers', 'name' => 'Your answers', 'must' => false] : null,
        $form['text'] && (!$allWriting || $before) ? ['key' => 'text', 'name' => 'Written answer', 'must' => false] : null,
        $form['files'] ? ['key' => 'files', 'name' => $form['files']['name'], 'must' => false] : null,
        $activity->requires_video ? ['key' => 'video', 'name' => 'Show & Tell video', 'must' => true] : null,
        ['key' => 'ai', 'name' => 'AI tools: yes or no', 'must' => true],
    ]));
    // A lesson that asks for nothing in particular: nothing is "missing" when only one of the fields is used.
    if (($activity->evidence_requirements ?? []) === []) {
        $asks = array_values(array_filter($asks, fn ($a) => $a['must'] || in_array($a['key'], ['text', 'answers'], true)));
    }

    $start = [
        'evidence_url' => (string) old('evidence_url', $current?->evidence_url), 'live_url' => (string) old('live_url', $current?->evidence['live_url'] ?? ''),
        'evidence_text' => (string) old('evidence_text', $own), 'reflection' => (string) old('reflection', $current?->submission_notes),
        'video_url' => (string) old('video_url', $current?->show_tell_video['watch'] ?? ''), 'video_public' => (bool) old('video_public'),
        'itch_url' => (string) old('itch_url', $current?->evidence['unity']['itch'] ?? ''), 'api_base_url' => (string) old('api_base_url', $current?->evidence['contract']['base'] ?? ''),
        'ai_used' => (string) old('ai_used'), 'ai_used_how' => (string) old('ai_used_how'), 'keep_files' => $oldFiles !== [] && (bool) old('keep_files', '1'),
    ];
    $config = [
        'key' => 'iks-send-' . $progress->id, 'start' => $start, 'returned' => $errors->any() || session()->has('error'), 'asks' => $asks, 'want' => $form['link']['want'] ?? 'any', 'oldFiles' => count($oldFiles),
        'measured' => $measured, 'lab' => ['found' => (int) ($lab['summary']['found'] ?? 0), 'total' => (int) ($lab['summary']['total'] ?? 0)], 'terminal' => $lab['terminalKey'] ?? null, 'attach' => (bool) old('attach_terminal'),
        'answers' => ['id' => $progress->id, 'was' => $activity->id, 'url' => route('curriculum.activity.answer', $activity), 'open' => true,
            'asks' => (object) ($keys = \App\Support\LessonAnswers::asks($activity)), 'values' => (object) array_intersect_key((array) $progress->answers, $keys)],
        'urls' => ['check' => route('curriculum.precheck', $progress), 'video' => route('curriculum.video-check', $progress)],
    ];
    $lost = collect($marking)->filter(fn ($m) => $m['score'] !== null)->sortBy('score')->first();
    $title = $isUpdate ? 'Improve approved work' : ($back ? 'Fix and send again' : 'Send your work');
    $due = $progress->deadline_at;
    $late = $due?->isPast();
@endphp

@section('title', $title)
@section('crumb', $title)
@section('deep', '1')

@section('content')
<div class="les sendit" x-data="send({{ Js::from($config) }})" @paste.window="paste($event)">
    <header class="les__top">
        <div class="les__h">
            <a class="les__up" href="{{ $url }}">@include('portal.i', ['i' => 'left']){{ $activity->title }}</a>
            <h1>{{ $title }}</h1>
            <div class="les__line">
                <span class="kind">@include('portal.i', ['i' => $kind['icon']]){{ $kind['name'] }}</span>
                <p>
                    @if($isUpdate) Your {{ $progress->points_awarded }} points stay as they are until a reviewer accepts the new version. It can only go up.
                    @elseif($due) {{ $late ? 'It was due ' . $due->format('j F') . '. ' . (($activity->late_penalty_percent ?? 20) ? 'Late work loses ' . ($activity->late_penalty_percent ?? 20) . '% of its points, so send what you have.' : 'You lose no points for that: send it when it is ready.') : 'Due ' . $due->format('l j F') . '.' }}
                    @endif
                    <span x-show="saved" x-cloak class="faint" x-text="'Saved on this device at ' + saved + '.'"></span>
                </p>
            </div>
        </div>
    </header>

    <form class="les__body" action="{{ route('curriculum.submit', $progress) }}" method="POST" enctype="multipart/form-data" @submit="submit($event)">
        @csrf
        <div class="les__main">
            <div class="note note--info" x-show="restored" x-cloak>@include('portal.i', ['i' => 'save'])<div><p><b>Your draft is back.</b> What you typed here before was kept on this device. Files are not kept: choose them again.</p></div><button type="button" class="b b--s" @click="forget()">{{ $current ? 'Back to what I sent' : 'Start empty' }}</button></div>

            @if(($back || $isUpdate) && $progress->review_notes)
                <section class="box box__in">
                    <h2 class="box__t">{{ $back ? 'What your reviewer asks for' : 'What your reviewer said' }}</h2>
                    <div class="says-it mt-3">{!! nl2br(e($progress->review_notes)) !!}</div>
                    @if($lost && $lost['score'] < 70)<p class="weak">@include('portal.i', ['i' => 'spark'])<span>"{{ $lost['name'] }}" had {{ $lost['score'] }} out of 100: this is where most points are waiting.</span></p>@endif
                </section>
            @endif

            @if($asked)
                <section class="box ask-for" id="f-portal" :class="has('portal') && 'is-ok'">
                    <h2>@include('portal.i', ['i' => $measured ? 'check' : 'clock']){{ $measured ? 'Already here, nothing to upload' : 'Your results come here by themselves' }}</h2>
                    <p class="muted">{{ $measured ? 'The portal adds these results to your work by itself. Your reviewer sees them.' : 'Finish what is still open. The result then goes with your work: nothing to upload.' }}</p>
                    @foreach($asked as $t)
                        <div class="step__known {{ $t['result']['whole'] ?? false ? 'is-ok' : '' }}">@include('portal.i', ['i' => $t['result']['whole'] ?? false ? 'check' : $t['icon']])<span>@include('portal.parts.known', ['result' => $t['result'] ?? ['text' => 'Not done yet'], 'small' => $t['name'] . ($t['result'] ? ', ' . $t['result']['at']->format('j F') : '')])</span>@unless($t['result']['whole'] ?? false)<a class="b b--s" href="{{ $t['url'] }}">{{ $t['cta'] }}</a>@endunless</div>
                    @endforeach
                </section>
            @endif

            @if($lab)
                <section class="box ask-for" id="f-lab" :class="has('lab') && 'is-ok'">
                    <h2>@include('portal.i', ['i' => 'flag'])Your lab work</h2>
                    @if($lab['summary'])
                        <p class="muted">{{ $lab['summary']['found'] }} of {{ $lab['summary']['total'] }} lab questions found{{ $lab['summary']['points_total'] ? ', ' . $lab['summary']['points'] . ' of ' . $lab['summary']['points_total'] . ' points' : '' }}. They go with your work.</p>
                        @if($labNeeded)<p class="weak">@include('portal.i', ['i' => 'lock'])<span>This lesson needs all of them first. <a class="text-link" href="{{ $url }}#lab-questions">Go back to the questions</a></span></p>@endif
                    @endif
                    @if($lab['terminalKey'])
                        <label class="tick"><input type="checkbox" name="attach_terminal" value="1" x-model="attach" :disabled="!history.length"><span>Show my reviewer the commands I typed <small x-text="history.length ? history.length + ' commands from this browser, without their output. It shows how you worked.' : 'There are no commands of this lab in this browser.'"></small></span></label>
                        <input type="hidden" name="terminal_history" :value="attach ? JSON.stringify(history) : ''">
                        <details class="peek" x-show="attach && history.length" x-cloak><summary>See the commands</summary><pre class="code" x-text="history.map((c, i) => String(i + 1).padStart(4) + '  ' + c).join('\n')"></pre></details>
                    @endif
                </section>
            @endif

            @foreach(['link' => 'evidence_url', 'live' => 'live_url'] as $key => $name)
                @if($f = $form[$key])
                    <section class="box ask-for" id="f-{{ $key }}" :class="has('{{ $key }}') && 'is-ok'">
                        <h2><label for="{{ $name }}">@include('portal.i', ['i' => $key === 'live' ? 'eye' : 'link']){{ $f['name'] }}</label></h2>
                        <p class="muted">{{ $f['help'] }}</p>
                        <input class="field" type="url" id="{{ $name }}" name="{{ $name }}" x-model="d.{{ $name }}" maxlength="500" inputmode="url" autocomplete="off" placeholder="https://" @if($key === 'link' && $unity) required @endif>
                        <p class="tells" x-show="says('{{ $name }}', '{{ $f['want'] }}')" x-cloak :class="says('{{ $name }}', '{{ $f['want'] }}')?.ok ? 'is-ok' : 'is-no'"><svg class="i" aria-hidden="true"><use :href="says('{{ $name }}', '{{ $f['want'] }}')?.ok ? '#i-check' : '#i-info'"/></svg><span x-text="says('{{ $name }}', '{{ $f['want'] }}')?.text"></span></p>
                        @error($name)<p class="tells is-no">{{ $message }}</p>@enderror
                    </section>
                @endif
            @endforeach

            @if($unity)@include('partials.lesson.unity-check', ['progress' => $progress])@endif
            @if($contract)@include('partials.lesson.api-contract', ['progress' => $progress])@endif

            @if($questions)
                <section class="box ask-for" id="f-answers" :class="has('answers') && 'is-ok'">
                    <h2>@include('portal.i', ['i' => 'pencil'])Your answers<span class="end faint" x-text="answeredIn(Object.keys(cfg.answers.asks)) + ' of ' + Object.keys(cfg.answers.asks).length"></span></h2>
                    <p class="muted">{{ $before ? 'This lesson now has a box for each question. What you sent before is still below; you can use the boxes instead.' : 'You wrote them in the lesson, and they go with your work by themselves. Read them once more. You can change them here.' }}</p>
                    <input type="hidden" name="answers" x-ref="answers" value="{}">
                    @foreach($questions as $part)
                        @php $in = array_column($part['items'], 'key'); @endphp
                        <details class="qas" x-init="$el.open = answeredIn({{ Js::from($in) }}) < {{ count($in) }} && {{ $before ? 'false' : 'true' }}">
                            <summary><b>{{ $part['title'] }}</b><span class="faint" :class="answeredIn({{ Js::from($in) }}) < {{ count($in) }} && 'weak'" x-text="answeredIn({{ Js::from($in) }}) + ' of {{ count($in) }}'"></span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
                            <ol>
                                @foreach($part['items'] as $item)
                                    <li><div class="lesson-md">{{ \App\Services\LessonToolService::dress($item['html']) }}</div>@include('partials.lesson.answer', ['key' => $item['key'], 'asks' => $item['asks'], 'name' => $item['name'], 'dunno' => $part['alone'], 'alone' => $part['alone'], 'next' => false])</li>
                                @endforeach
                            </ol>
                        </details>
                    @endforeach
                </section>
            @endif

            @if($form['text'] && $allWriting && !$before)
                <details class="box ask-for ask-for--more" id="f-own" {{ $start['evidence_text'] !== '' ? 'open' : '' }} x-init="if (d.evidence_text.trim()) $el.open = true">
                    <summary>@include('portal.i', ['i' => 'plus'])<b>Add something in your own words</b><span class="faint">If you like</span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
                    <textarea class="field mt-3" name="evidence_text" rows="4" maxlength="5000" x-model="d.evidence_text" aria-label="Something to add" placeholder="Anything your reviewer should know that is not in your answers"></textarea>
                    @error('evidence_text')<p class="tells is-no">{{ $message }}</p>@enderror
                </details>
            @elseif($form['text'])
                <section class="box ask-for" id="f-text" :class="has('text') && 'is-ok'">
                    <h2><label for="evidence_text">@include('portal.i', ['i' => 'pencil'])Written answer</label><span class="end faint" x-text="words ? words + (words === 1 ? ' word' : ' words') : ''"></span></h2>
                    <p class="muted">Four parts make it easy to follow. Press one to add it.</p>
                    <div class="fourp">
                        <template x-for="(p, n) in PARTS" :key="n"><button type="button" class="chip" :class="'is-' + parts[n]" @click="part(n)" :data-tip="p[1]"><svg class="i" aria-hidden="true"><use :href="parts[n] === 'done' ? '#i-check' : '#i-plus'"/></svg><span x-text="p[0]"></span></button></template>
                    </div>
                    <textarea class="field" id="evidence_text" name="evidence_text" x-ref="text" x-model="d.evidence_text" rows="12" maxlength="5000" placeholder="Start with the answer, then say how you got there."></textarea>
                    <p class="tells is-no" x-show="d.evidence_text.length > 4500" x-cloak x-text="(5000 - d.evidence_text.length) + ' letters left'"></p>
                    @error('evidence_text')<p class="tells is-no">{{ $message }}</p>@enderror
                    <details class="peek"><summary>How to write so that anyone understands it</summary>
                        <ul>
                            <li><b>Start with the answer.</b> "Profit was highest in Q2" comes before how you found it.</li>
                            <li><b>Numbers with units.</b> "Sales rose 12%, from 1.2M to 1.35M FCFA", not "sales rose a lot".</li>
                            <li><b>Explain a technical word once:</b> "the median, the middle value when sorted".</li>
                            <li><b>Short sentences.</b> If you would not say it aloud, write it again.</li>
                            <li><b>Say what it means.</b> End with something a person could decide.</li>
                        </ul>
                    </details>
                </section>
            @endif

            @if($form['files'])
                <section class="box ask-for" id="f-files" :class="has('files') && 'is-ok'">
                    <h2>@include('portal.i', ['i' => 'folder']){{ $form['files']['name'] }}</h2>
                    <p class="muted">{{ $form['files']['help'] }}</p>
                    <label class="dropbox" :class="over && 'is-over'" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; add($event.dataTransfer.files)">
                        <input type="file" name="evidence_files[]" multiple x-ref="files" class="sr" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.csv,.ipynb,.zip,.mp4,.mov" @change="add($event.target.files)">
                        @include('portal.i', ['i' => 'plus', 'ic' => 'i--l'])<span><b>Choose files</b><span class="only-mouse">, drop them here, or paste a screenshot with Ctrl + V</span><small>5 files at most, 10 MB each</small></span>
                    </label>
                    <ul class="filelist" x-show="files.length" x-cloak>
                        <template x-for="(x, n) in files" :key="x.name + n"><li><template x-if="x.see"><img :src="x.see" alt=""></template><template x-if="!x.see"><i>@include('portal.i', ['i' => 'paper'])</i></template><span><b x-text="x.name"></b><small x-text="x.size"></small></span><button type="button" class="icon icon--bare" @click="drop(n)" :aria-label="'Remove ' + x.name">@include('portal.i', ['i' => 'x'])</button></li></template>
                    </ul>
                    <p class="tells is-no" x-show="fileNote" x-text="fileNote" x-cloak></p>
                    @error('evidence_files')<p class="tells is-no">{{ $message }}</p>@enderror @error('evidence_files.*')<p class="tells is-no">{{ $message }}</p>@enderror
                    @if($oldFiles)
                        <label class="tick"><input type="checkbox" name="keep_files" value="1" x-model="d.keep_files"><span>Keep the {{ count($oldFiles) === 1 ? 'file' : count($oldFiles) . ' files' }} from last time <small>@foreach($oldFiles as $i => $file)<a class="text-link" href="{{ route('curriculum.evidence.file', ['progress', $current->id, $i]) }}" target="_blank">{{ Str::limit(basename($file), 34) }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</small></span></label>
                    @endif
                </section>
            @endif

            @if($activity->requires_video)
                <section class="box ask-for" id="f-video" :class="has('video') && 'is-ok'">
                    <h2 id="show-tell"><label for="video_url">@include('portal.i', ['i' => 'play'])Show &amp; Tell video</label></h2>
                    <p class="muted">Two to four minutes: your screen and your voice, public on your own YouTube channel.</p>
                    <div class="ask"><input class="field" type="url" id="video_url" name="video_url" x-model="d.video_url" @change="checkVideo()" required maxlength="500" placeholder="https://youtu.be/..."><button type="button" class="b" @click="checkVideo()" :disabled="video.busy || !d.video_url" x-text="video.busy ? 'Looking…' : 'Check link'"></button></div>
                    @error('video_url')<p class="tells is-no">{{ $message }}</p>@enderror
                    <p class="tells is-no" x-show="video.error" x-text="video.error" x-cloak></p>
                    <template x-if="video.info"><div class="filelist"><div class="filelist__v"><img :src="'https://i.ytimg.com/vi/' + video.info.id + '/mqdefault.jpg'" alt=""><span><b x-text="video.info.title || 'Your video'"></b><small x-text="video.info.verified ? 'YouTube found it' + (video.info.channel ? ' on ' + video.info.channel : '') : 'The link looks right. YouTube could not be asked just now.'"></small></span></div></div></template>
                    <label class="tick"><input type="checkbox" name="video_public" value="1" x-model="d.video_public" required><span>It is <b>Public</b> on my own channel, in my voice, about my own work. <small>Your reviewer opens it on your channel.</small></span></label>
                    @error('video_public')<p class="tells is-no">{{ $message }}</p>@enderror
                    <details class="peek"><summary>How to record and publish it</summary><div class="mt-3">@include('partials.lesson.show-tell-guide', ['activity' => $activity])</div></details>
                </section>
            @endif

            <section class="box ask-for" id="f-ai" :class="has('ai') && 'is-ok'">
                <h2>@include('portal.i', ['i' => 'spark'])Did you use AI tools?</h2>
                <p class="muted">Both answers are fine, and an honest one never costs points. You may be asked to explain your work.</p>
                <div class="pick2">
                    <label class="b" :class="d.ai_used === 'no' && 'is-on'"><input type="radio" class="sr" name="ai_used" value="no" x-model="d.ai_used" required>No</label>
                    <label class="b" :class="d.ai_used === 'yes' && 'is-on'"><input type="radio" class="sr" name="ai_used" value="yes" x-model="d.ai_used">Yes</label>
                </div>
                <div x-show="d.ai_used === 'yes'" x-cloak class="mt-3"><textarea class="field" name="ai_used_how" rows="2" maxlength="1000" x-model="d.ai_used_how" :required="d.ai_used === 'yes'" aria-label="How you used AI tools" placeholder="Which tool, and what for? For example: I asked Gemini to explain media queries, then wrote the CSS myself."></textarea></div>
                @error('ai_used')<p class="tells is-no">{{ $message }}</p>@enderror @error('ai_used_how')<p class="tells is-no">{{ $message }}</p>@enderror
            </section>

            <details class="box ask-for ask-for--more" id="f-more" {{ $start['reflection'] !== '' ? 'open' : '' }}>
                <summary>@include('portal.i', ['i' => 'heart'])<b>Add a reflection</b><span class="faint">If you like</span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
                <textarea class="field mt-3" name="reflection" rows="3" maxlength="2000" x-model="d.reflection" aria-label="Reflection" placeholder="What was hard, and what would you do differently next time?"></textarea>
            </details>

            <section class="box kickcheck" id="kick-says">
                <div class="kickcheck__top"><div class="face-kick">@include('landing.kick', ['id' => 'send'])</div><div><h2 class="box__t">Let me read it first</h2><p class="muted">I compare it with what the lesson asks and tell you what is missing. I give no marks, and your reviewer does not see this.</p></div><button type="button" class="b" @click="check()" :disabled="checking" x-text="checking ? 'Reading…' : (result ? 'Read it again' : 'Check my work')"></button></div>
                <p class="weak" x-show="checkError" x-text="checkError" x-cloak role="alert"></p>
                <template x-if="result">
                    <div class="kickcheck__in" role="status">
                        <p><b x-text="result.ready ? 'This looks ready to send.' : 'Look at this before you send it.'"></b> <span x-text="result.summary"></span></p>
                        <ul class="checks">
                            <template x-for="(x, n) in result.items" :key="n"><li :class="{ 'is-ok': x.status === 'ok', 'is-must': x.status === 'missing' }"><i aria-hidden="true"><svg class="i"><use :href="{ ok: '#i-check', missing: '#i-x' }[x.status] || '#i-eye'"/></svg></i><span x-text="x.text"></span></li></template>
                        </ul>
                        <p x-show="result.tip"><b>Do this next:</b> <span x-text="result.tip"></span></p>
                        <template x-if="result.clarity"><div class="says-it"><p><b x-text="{ clear: 'Easy to follow.', okay: 'Nearly easy to follow.', unclear: 'Hard to follow for someone outside tech.' }[result.clarity.rating] || ''"></b> <span x-text="result.clarity.tip"></span></p><p x-show="result.clarity.jargon.length">Explain these words once: <template x-for="w in result.clarity.jargon" :key="w"><code x-text="w" style="margin-right:6px"></code></template></p></div></template>
                        <p class="faint" x-text="(result.remaining ?? 0) + ' checks left today'"></p>
                    </div>
                </template>
            </section>

            <div class="box send__go sendit__go">
                <button class="b b--main b--l" :disabled="sending" :class="needed.length && 'is-off'"><span x-text="sending ? 'Sending…' : (sure ? 'Send it anyway' : '{{ $isUpdate ? 'Send the new version' : ($back ? 'Send it again' : 'Send my work') }}')">Send my work</span>@include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</button>
                <p :class="sure ? 'weak' : 'faint'" style="margin:0" role="status" x-text="needed.length ? 'Still needed: ' + needed.map((a) => a.name).join(', ') + '.' : (sure ? 'The lesson also asks for: ' + open.map((a) => a.name.toLowerCase()).join(', ') + '. Send it without?' : '{{ $activity->requires_peer_review ? 'A classmate looks at it first, then the I-NNOVA team.' : 'A person from the I-NNOVA team reads it and writes back.' }}')"></p>
            </div>
        </div>

        <aside class="les__side sendit__side">
            <section class="box">
                <div class="box__head"><h2>What this lesson asks for</h2><span class="end" x-text="(cfg.asks.length - open.length) + ' of ' + cfg.asks.length"></span></div>
                <ul class="checks checks--s">
                    @foreach($asks as $a)
                        <li :class="has('{{ $a['key'] }}') ? 'is-ok' : ''"><i aria-hidden="true"><svg class="i"><use :href="has('{{ $a['key'] }}') ? '#i-check' : '#i-circle'"/></svg></i><span><button type="button" class="aslink" @click="go('{{ $a['key'] }}')">{{ $a['name'] }}</button></span>@if($a['must'])<em x-show="!has('{{ $a['key'] }}')">Needed</em>@endif</li>
                    @endforeach
                </ul>
            </section>
            @if($sendText)
                <section class="box"><details x-init="$el.open = innerWidth > 1099"><summary class="box__head"><h2>In the words of the lesson</h2>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary><div class="box__in lesson-md small">{{ $sendText['intro'] }}{{ $sendText['outro'] }}</div></details></section>
            @endif
            @if($marking)
                <section class="box"><details x-init="$el.open = innerWidth > 1099"><summary class="box__head"><h2>How it is marked</h2>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary><div class="box__in">@include('portal.lesson.marking', ['marking' => $marking, 'scores' => false])</div></details></section>
            @endif
        </aside>
    </form>
</div>
@endsection
