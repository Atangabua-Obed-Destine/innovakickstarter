{{-- The facts of this lesson, beside the text: where you work, what you need, what you send, who is with you. --}}
@php
    $shape = \App\Support\LessonShape::class;
    $sends = $shape::sends($activity);
    $asks = $activity->hasLabChecks() ? count((array) $activity->lab_checks['checks']) : 0;
    $late = $activity->late_penalty_percent ?? 20;
@endphp
@if($colabUrl || $files->isNotEmpty() || $sandbox)
    <section class="opens">
        @if($colabUrl)<a class="b" href="{{ $colabUrl }}" target="_blank" rel="noopener">@include('portal.i', ['i' => 'notebook'])Open starter notebook in Colab</a>@endif
        @if($sandbox)<a class="b" href="#try-it" @click="openLab($event)">@include('portal.i', ['i' => $realLab ? $kind['icon'] : 'code']){{ $realLab ? 'Open the lab' : 'Try code here' }}</a>@endif
        @foreach($files as $f)<a class="b" href="{{ $f['content'] }}" target="_blank" rel="noopener">@include('portal.i', ['i' => 'save']){{ Str::limit($f['title'] ?? 'Starter files', 40) }}</a>@endforeach
    </section>
@endif
<dl class="facts">
    <div><dt>@include('portal.i', ['i' => $kind['icon']])Where you work</dt><dd>{{ Str::ucfirst($shape::where($activity)) }}</dd></div>
    <div><dt>@include('portal.i', ['i' => 'bag'])What you need</dt><dd>{{ $shape::needs($activity) }}</dd></div>
    @if($sends)<div><dt>@include('portal.i', ['i' => 'send'])What you send</dt><dd>@foreach($sends as $x)<span class="block">{{ $x }}</span>@endforeach</dd></div>@endif
    @if($asks || $quickChecks->isNotEmpty())
        <div><dt>@include('portal.i', ['i' => 'flag'])Checked at once</dt><dd>
            @if($asks)<a class="block" href="#lab-questions">{{ $asks }} lab {{ Str::plural('question', $asks) }}{{ $activity->lab_required ? ' (required)' : '' }}</a>@endif
            @if($quickChecks->isNotEmpty())<span class="block">{{ $quickChecks->count() }} quick {{ Str::plural('check', $quickChecks->count()) }} inside the steps</span>@endif
        </dd></div>
    @endif
    <div><dt>@include('portal.i', ['i' => 'eye'])Who checks it</dt><dd>{{ $isInterviewActivity ? (!empty($interviewConfig['warm_up']) ? 'Every honest try counts, whatever the score' : 'You pass with ' . $minScore . ' out of 100') : ($activity->requires_peer_review ? 'A classmate, then the I-NNOVA team' : 'A reviewer from the I-NNOVA team') }}</dd></div>
    @if($due && $working)
        <div class="{{ $left < 0 ? 'is-bad' : ($left <= 1 ? 'is-warn' : '') }}"><dt>@include('portal.i', ['i' => 'calendar'])Due</dt><dd>{{ $due->format('l j F, H:i') }}@if($late)<small>{{ $left < 0 ? "Late now: {$late}% of the points are lost" : "Later it loses {$late}% of its points" }}</small>@endif</dd></div>
    @elseif($activity->deadline_days && in_array($state, ['open', 'locked'], true))
        <div><dt>@include('portal.i', ['i' => 'calendar'])Time</dt><dd>{{ $activity->deadline_days }} days once you start{{ $activity->grace_period_days ? ', and ' . $activity->grace_period_days . ' more if you need them' : '' }}</dd></div>
    @endif
    <div><dt>@include('portal.i', ['i' => 'award'])Worth</dt><dd>{{ $activity->points }} points</dd></div>
</dl>

@php $m = $desk['mates']; @endphp
@if($m['now_count'] || $m['done_count'])
    <section class="near">
        <h3>With you</h3>
        @foreach(['now' => ['is on it now', 'are on it now'], 'done' => ['finished it', 'finished it']] as $k => $verb)
            @if($n = $m[$k . '_count'])
                @php $names = array_column($m[$k], 'first'); @endphp
                <a class="with" href="{{ route('community.index') }}"><span class="faces">@foreach($m[$k] as $f)<span class="face">{{ $f['initials'] }}</span>@endforeach</span>
                    <span>{{ $n === 1 ? $names[0] : ($n === 2 ? "{$names[0]} and {$names[1]}" : $names[0] . ' and ' . ($n - 1) . ' others') }} {{ $verb[$n === 1 ? 0 : 1] }}</span></a>
            @endif
        @endforeach
    </section>
@endif

@if($understanding)
    @include('partials.lesson.understanding', ['u' => $understanding])
@endif

@if($activity->track)
    <section class="near">
        <h3>Stuck?</h3>
        <button type="button" class="row" @click="$dispatch('mentor-open')"><span class="face">{{ $mentor['initials'] }}</span><span>Ask {{ $mentor['short'] }}<small>Knows this lesson and where you are</small></span></button>
        <button type="button" class="row" @click="$dispatch('ask-human', { question: '', activity_id: '{{ $activity->id }}' })"><span class="face face--q">@include('portal.i', ['i' => 'users'])</span><span>Ask a person<small>The team answers, usually within a day</small></span></button>
    </section>
@endif
