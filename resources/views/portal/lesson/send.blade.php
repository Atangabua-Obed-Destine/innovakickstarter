{{-- The end of the lesson: what is still open, what to send, how it is marked. Built like the checks of a pull request. --}}
@if($working || $state === 'open' || $desk['marking'])
<section class="box send" id="submit">
    @if($working)
        <div class="box__head">
            <span class="send__i" :class="{ 'is-ok': !openAll, 'is-must': openMust }">@include('portal.i', ['i' => 'send'])</span>
            <h2 x-text="openMust ? (openMust === 1 ? 'One thing is needed before you send' : openMust + ' things are needed before you send') : (openAll ? 'You can send it. ' + (openAll === 1 ? 'One check is' : openAll + ' checks are') + ' still open' : 'Everything is ready to send')">Before you send</h2>
        </div>
        <ul class="checks">
            @foreach($desk['checks'] as $c)
                @php $k = $c['key']; @endphp
                <li :class="chk('{{ $k }}').done ? 'is-ok' : '{{ $c['must'] ? 'is-must' : '' }}'">
                    <i aria-hidden="true"><svg class="i"><use :href="chk('{{ $k }}').done ? '#i-check' : '#i-{{ $c['must'] ? 'lock' : 'circle' }}'"/></svg></i>
                    <span><b>{{ $c['title'] }}</b>@if($c['keys'] || $c['asks']) <span class="faint" x-text="chk('{{ $k }}').n + ' of ' + chk('{{ $k }}').of"></span>@endif<small>{{ $c['note'] }}</small></span>
                    @if($c['must'])<em x-show="!chk('{{ $k }}').done">Needed</em>@endif
                    @if($c['to'])<a class="text-link" href="{{ $c['to'] }}" x-show="!chk('{{ $k }}').done" @if($c['to'][0] === '#') @click="visit($event, '{{ $c['to'] }}')" @endif>{{ ['words' => 'Take the check', 'moment' => 'Speak it', 'talk' => 'Talk', 'answers' => 'Go to the questions', 'clean' => 'Clean up', 'self' => 'Check it'][$k] ?? 'Continue' }}</a>@endif
                </li>
            @endforeach
        </ul>
    @else
        <div class="box__head"><h2>{{ $state === 'open' ? 'What you send at the end' : 'How this work is marked' }}</h2></div>
    @endif

    @if($working || $state === 'open')
        <div class="box__in read">
            @if($working)<h3>What to submit</h3>@endif
            @if($sendText)
                <div class="lesson-md">{{ $sendText['intro'] }}{{ $sendText['outro'] }}</div>
            @else
                <div class="lesson-md"><ul>@foreach(\App\Support\LessonShape::sends($activity) as $x)<li>{{ $x }}</li>@endforeach</ul></div>
            @endif
        </div>
    @endif

    @if($activity->requires_video)
        <details class="know" id="show-tell">
            <summary>@include('portal.i', ['i' => 'play'])<span class="know__t"><b>Show &amp; Tell video</b><small>{{ $progress?->show_tell_video ? 'Your video for this project' : 'Explain your project on video: 2 to 4 minutes, public on your own YouTube channel' }}</small></span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
            <div class="know__in">
                @if($progress?->show_tell_video)
                    <div style="max-width: 560px">@include('partials.lesson.show-tell-video', ['video' => $progress->show_tell_video])</div>
                @else
                    @include('partials.lesson.show-tell-guide')
                @endif
            </div>
        </details>
    @endif

    @if($desk['marking'] && $state !== 'back')
        <div class="box__in">
            @if($working || $state === 'open')<h3>How it is marked</h3>@endif
            @include('portal.lesson.marking', ['marking' => $desk['marking'], 'scores' => $state === 'done'])
        </div>
    @endif

    @if($working)
        <div class="send__go">
            @if($hold)<a class="b b--l" href="{{ $hold['url'] }}">@include('portal.i', ['i' => 'lock'])On hold: {{ lcfirst($hold['cta']) }}</a>@else<a class="b b--main b--l" href="{{ route('curriculum.submit.form', $progress) }}" :class="openMust && 'is-off'" :aria-disabled="openMust ? 'true' : 'false'" @click="if (openMust) { $event.preventDefault(); shake($el); }">{{ $state === 'back' ? 'Send it again' : 'Send my work' }} @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</a>@endif
            <p class="faint" x-text="openMust ? 'Finish what is marked &quot;Needed&quot; first.' : 'On the next page you can have your work checked before it goes to a reviewer.'"></p>
        </div>
    @endif
</section>
@endif
