{{-- What happened to this lesson: locked, waiting, came back, approved. Nothing to say while it is being worked on. --}}
@if($state === 'locked')
    <section class="box empty" id="status">
        <div class="empty__kick">@include('landing.kick', ['id' => 'later'])</div>
        <h3>This lesson opens later</h3>
        <p>{{ $lockReason ?? 'It opens when the lesson before it is approved.' }} You can already read it.</p>
        @php $before = $activity->chain_parent_id ? $activity->chainParent : \App\Models\TrackCurriculumActivity::whereIn('id', (array) $activity->prerequisites)->first(); @endphp
        @if($before)<a class="b" href="{{ route('curriculum.activity.show', $before) }}">Go to "{{ Str::limit($before->title, 50) }}"</a>@endif
    </section>
@elseif($state === 'open' && $orientationRequired)
    <div class="note note--info" id="status">@include('portal.i', ['i' => 'info'])<div><p><b>Your orientation comes first</b></p><p>Twenty minutes: meet the team, see the whole road and plan your weeks. This lesson opens when you finish.</p></div></div>
@elseif($isInterviewActivity && $working)
    <section class="box box__in" id="status">@include('fellow.curriculum._interview-panel')</section>
@elseif($state === 'back')
    @php $lost = collect($desk['marking'])->filter(fn ($m) => $m['score'] !== null)->sortBy('score')->values(); @endphp
    <section class="box" id="status">
        <div class="box__head"><span class="face face--s">{{ mb_strtoupper(mb_substr($progress->reviewer?->name ?? 'R', 0, 1)) }}</span><h2>{{ $progress->reviewer ? $first($progress->reviewer->name) : 'Your reviewer' }} asks for a change</h2><span class="end">{{ $progress->reviewed_at?->diffForHumans() }}</span></div>
        <div class="box__in">
            @if($progress->review_notes)
                <div class="says-it">{!! nl2br(e($progress->review_notes)) !!}</div>
            @else
                <p class="muted">There is no written advice. Look at the points below, or ask a person.</p>
            @endif
            @if($lost->isNotEmpty())
                <ul class="marks">
                    @foreach($lost as $m)
                        <li><span class="marks__n">{{ $m['name'] }}@if($loop->first && $m['score'] < 70)<em>Start here</em>@endif</span><span class="meter" style="--v: {{ $m['score'] }}%"><i class="{{ $m['score'] < 70 ? 'is-low' : '' }}"></i></span><b>{{ $m['score'] }}</b>@if($loop->first && $m['says'])<small>{{ $m['says'] }}</small>@endif</li>
                    @endforeach
                </ul>
            @endif
            @php $ask = 'My work "' . $activity->title . '" came back with this advice: "' . Str::limit((string) $progress->review_notes, 600) . '". Explain in simple words what I should change first, and ask me one question to get me started. Do not do it for me.'; @endphp
            <div class="acts">
                @if($hold)<a class="b" href="{{ $hold['url'] }}">@include('portal.i', ['i' => 'lock'])On hold: {{ lcfirst($hold['cta']) }}</a>@else<a class="b b--main" href="{{ route('curriculum.submit.form', $progress) }}">Fix and send again</a>@endif
                @if($progress->review_notes)<button type="button" class="b" @click="$dispatch('mentor-ask', { message: {{ Js::from($ask) }} })">Explain this advice to me</button>@endif
            </div>
        </div>
    </section>
@elseif($state === 'waiting')
    <section class="box" id="status" @if($progress->submitted_at?->gt(now()->subMinutes(3))) data-cheer="sent-{{ $progress->id }}-{{ $progress->submitted_at->timestamp }}" @endif>
        <div class="box__in rest">
            <div class="rest__kick">@include('landing.kick', ['id' => 'rest'])</div>
            <div>
                <h2 class="box__t">{{ $isInterviewActivity ? 'Your interview is with a reviewer' : 'Your work is with the reviewers' }}</h2>
                <p class="muted">You get a message when it is reviewed. If something has to change, you see exactly what, and you can send it again.</p>
            </div>
        </div>
        @include('portal.lesson.next')
    </section>
@elseif($state === 'done')
    <section class="box won" id="status" @if($progress->reviewed_at?->gt(now()->subDays(7))) data-cheer="lesson-{{ $progress->id }}-{{ $progress->attempt_number }}" @endif>
        <div class="won__top">
            @if($progress->score_awarded)
                <div class="dial dial--l" style="--v: {{ min(1, $progress->score_awarded / 100) }}"><svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="18"/><circle class="dial__v" cx="22" cy="22" r="18"/></svg><b>{{ $progress->score_awarded }}</b></div>
            @endif
            <div>
                <h2>{{ $progress->score_awarded >= 90 ? 'Excellent work' : ($progress->score_awarded >= 75 ? 'Good work' : 'Approved') }}</h2>
                <p class="muted">{{ $progress->points_awarded ? '+' . $progress->points_awarded . ' points. ' : '' }}{{ $progress->reviewer ? 'Reviewed by ' . $progress->reviewer->name . '.' : '' }}</p>
            </div>
            @if($canUpdate && !$pendingUpdate)<a class="b" href="{{ route('curriculum.submit.form', $progress) }}" data-tip="An accepted update can raise your score, never lower it">Update my work</a>@endif
        </div>
        @if($changed || $progress->review_notes || $pendingUpdate || $lastReviewedUpdate)
        <div class="won__in">
            @if($changed)
                <div>
                    <h3>What this work added to your skills</h3>
                    <ul class="marks">
                        @foreach($changed as $c)
                            <li><span class="marks__n">{{ $c['label'] }}</span><span class="meter" style="--v: {{ $c['to'] }}%"><i></i></span><b>{{ $c['to'] }}%</b><small>It was {{ $c['from'] }}% before.</small></li>
                        @endforeach
                    </ul>
                    <a class="text-link" href="{{ route('growth.index') }}">See my growth</a>
                </div>
            @endif
            @if($progress->review_notes)
                <div><h3>What your reviewer says</h3><div class="says-it">{!! nl2br(e($progress->review_notes)) !!}</div></div>
            @endif
            @if($pendingUpdate)
                <div class="note note--info">@include('portal.i', ['i' => 'eye'])<div><p><b>Your update is waiting for review</b></p><p>Sent {{ $pendingUpdate->submitted_at->diffForHumans() }}. Your approved work and your {{ $progress->points_awarded }} points stay as they are until then.</p></div></div>
            @elseif($lastReviewedUpdate?->status === 'declined')
                <div class="note note--warn">@include('portal.i', ['i' => 'info'])<div><p><b>Your last update was not accepted</b> ({{ $lastReviewedUpdate->reviewed_at?->diffForHumans() }}). Your approved work stayed as it was.</p>@if($lastReviewedUpdate->review_notes)<p>{!! nl2br(e($lastReviewedUpdate->review_notes)) !!}</p>@endif</div></div>
            @elseif($lastReviewedUpdate?->status === 'accepted')
                <p class="muted">Your update was accepted {{ $lastReviewedUpdate->reviewed_at?->diffForHumans() }}{{ $lastReviewedUpdate->points_awarded > (int) $lastReviewedUpdate->previous_points ? ': +' . ($lastReviewedUpdate->points_awarded - (int) $lastReviewedUpdate->previous_points) . ' points' : '' }}.</p>
            @endif
        </div>
        @endif
        @include('portal.lesson.next')
    </section>
@endif
