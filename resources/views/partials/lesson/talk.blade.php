{{--
    "Talk it through": somebody from the track's team asks about this lesson, the fellow answers out loud
    (component "lessonTalk" in resources/js/portal/speak.js).
    @param \App\Models\TrackCurriculumActivity $activity
    @param array $talk   from LessonTalkService::talk()
    @param array $focus  from LessonTalkService::focus()
    @param \Illuminate\Support\Collection $talks  earlier answers, newest first
--}}
@php
    $service = app(\App\Services\Language\LessonTalkService::class);
    $who = $talk['from'];
    $short = preg_match('/^(Mr|Mrs|Ms|Dr)\.?\s+(\S+)/', $who['name'], $m) ? $m[1] . '. ' . $m[2] : explode(' ', $who['name'])[0];
    // The last conversation (first answer and its follow-up), shown again when the fellow comes back.
    $lastFirst = $talks->firstWhere('parent_id', null);
    $thread = $lastFirst ? $talks->filter(fn ($s) => $s->id === $lastFirst->id || $s->parent_id === $lastFirst->id)->sortBy('id')->map(fn ($s) => $service->json($s, $activity->track))->values() : collect();
    [$minS, $maxS] = \App\Services\Language\LessonTalkService::SECONDS;
    $cfg = ['url' => route('curriculum.activity.talk', $activity), 'transcribeUrl' => route('curriculum.activity.talk.transcribe', $activity),
        'canTranscribe' => app(\App\Services\Interview\WhisperTranscriber::class)->available(), 'maxSeconds' => 120, 'thread' => $thread,
        'words' => collect(range(1, 5))->mapWithKeys(fn ($n) => [$n => \App\Services\UnderstandingService::understood($n)]), 'who' => $short];
@endphp
<section class="box box__in talk" id="talk" x-data="lessonTalk({{ Js::from($cfg) }})">
    <h2 class="box__t">Talk it through with {{ $who['name'] }}</h2>
    <p class="muted">Answer out loud, like at work. It does not change your grade. It shows you what you really understood.</p>

    <div class="tk-line">
        <div class="face face--l" aria-hidden="true">{{ $who['initials'] }}</div>
        <div><p class="tk-name">{{ $who['name'] }}{{ $who['title'] ? ', ' . $who['title'] : '' }}</p><div class="tk-says">{{ $talk['says'] }}</div></div>
    </div>

    <template x-for="t in thread" :key="t.id">
        <div>
            <div class="tk-line me"><div class="face face--l" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</div><div class="tk-says" x-text="t.transcript"></div></div>
            <div class="tk-line"><div class="face face--l" aria-hidden="true">{{ $who['initials'] }}</div><div class="tk-says" x-text="t.feedback.reply"></div></div>
        </div>
    </template>

    {{-- What you got from it --}}
    <template x-if="last && !recording && !busy && transcript === ''">
        <div class="tk-got">
            <div class="acts" style="margin:0">
                <div class="tk-know" :class="last.understanding < 3 && 'low'" role="img" :aria-label="`Understanding ${last.understanding} of 5`"><template x-for="n in 5" :key="n"><span :class="n <= last.understanding && 'on'"></span></template></div>
                <b x-text="words[last.understanding]"></b><span class="state s-done" x-show="xp" x-text="`+${xp} XP`"></span>
            </div>
            <p x-show="last.feedback.got_it"><b class="is-good">You have this:</b> <span x-text="last.feedback.got_it"></span></p>
            <p x-show="last.feedback.still_unclear"><b class="is-low" x-text="last.understanding >= 4 ? 'To go further:' : 'Still unclear:'"></b> <span x-text="last.feedback.still_unclear"></span></p>
            <p x-show="last.focus"><b x-text="last.focus ? `${last.focus.label}:` : ''"></b> <span x-text="moved(last.focus)"></span></p>
            <p x-show="last.feedback.fixes?.length"><b>One tip:</b> <span x-text="last.feedback.fixes?.[0]?.advice ?? ''"></span></p>
            <template x-if="last.feedback.better_line"><div class="sayings">
                <p class="saying is-weak" x-show="last.feedback.better_line.you_said"><small>You said</small><span x-text="last.feedback.better_line.you_said"></span></p>
                <p class="saying is-strong"><small>Stronger</small><span x-text="last.feedback.better_line.stronger"></span></p></div></template>
            <div class="wordsaid" x-show="last.terms_used.length"><template x-for="w in last.terms_used" :key="w"><span class="state s-done">@include('portal.i', ['i' => 'check'])<span x-text="w"></span></span></template></div>
            <ul class="dots-in" x-show="last.feedback.misused?.length"><template x-for="m in (last.feedback.misused || [])" :key="m.term"><li><b x-text="`${m.term}:`"></b> <span x-text="m.why"></span></li></template></ul>
            <details><summary class="text-link">How you said it, part by part</summary>@include('portal.parts.rateds', ['of' => 'last.scores', 'say' => '`${s.score} of 4`'])</details>
            <div class="acts" style="margin:0" x-show="!canReply"><button type="button" class="b" @click="restart()">Talk about it again</button><a href="{{ route('growth.index') }}" class="b">See my growth</a></div>
        </div>
    </template>

    {{-- The first answer, or the answer to the question that came back --}}
    <div class="tk-turn" x-show="!last || canReply">
        <div class="tk-focus" x-show="!canReply">
            <p><b>{{ $focus['was'] === null ? 'Start with one habit' : 'Work on one thing' }}: {{ $focus['label'] }}.</b> {{ $focus['how'] }}@if($focus['was'] !== null) Your last talks: {{ rtrim(rtrim(number_format($focus['was'], 1), '0'), '.') }} of 4.@endif</p>
            <p><b>For this answer:</b> {{ $talk['tip'] }}</p>
        </div>
        <p x-show="canReply" x-cloak><b x-text="`Answer ${who}'s question, or stop here.`"></b></p>
        @include('portal.parts.speak', ['size' => 'rec--s', 'go' => 'send()', 'button' => '`Send to ${who}`', 'hint' => "{$minS} to {$maxS} seconds is enough. Only the text is kept, never your voice."])
        <button type="button" class="b" x-show="canReply && !recording && !busy" x-cloak @click="stopped = true">Stop here</button>
    </div>
</section>
