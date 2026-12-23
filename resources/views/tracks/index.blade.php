{{--
    The tracks: the fellow's own with how far they are, then the others with how the work goes in each.
    The first track starts at once; another one is a request a person of the team answers.
--}}
@extends('layouts.app')

@section('title', $mine->isEmpty() ? 'Choose your track' : 'Tracks')
@section('crumb', 'Tracks')

@php
    use App\Models\FellowTrack as F;
    use App\Support\Portal;
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>{{ $mine->isEmpty() && $asked->isEmpty() ? 'Choose your track' : 'Tracks' }}</h1>
        <p>{{ $mine->isEmpty() && $asked->isEmpty() ? 'A track is a job you learn by doing it. You work in one team, on one road, and your first track opens at once.' : 'Your road in each track is kept, also when you work in another one.' }}</p></div></header>

    @if($mine->isNotEmpty())
        <section class="tcards is-mine" aria-label="Your tracks">
            @foreach($mine as $m)
                @php [$ft, $level] = [$m['enrolment'], $m['level']]; $here = $ft->track_id === $active; @endphp
                <article class="box tcard {{ Portal::tone($ft->track->slug) }}">
                    <div class="tcard__top"><span class="tcard__i">@include('portal.i', ['i' => Portal::sign($ft->track->slug), 'ic' => 'i--l'])</span><div><h2>{{ $ft->track->name }}</h2><p class="faint">{{ $level['name'] }}</p></div>
                        @if($ft->is_primary)<span class="state s-done" data-tip="Your weekly bar and your level for employers follow this track">Main track</span>@endif</div>
                    @if($level['percent'] !== null)<div class="tcard__m"><div class="meter" style="--v: {{ max(2, $level['percent']) }}%"><i></i></div><span>{{ $level['percent'] }}% to {{ $level['next'] }}</span></div>@endif
                    <div class="acts">
                        @if($here)<a class="b b--main" href="{{ route('today.next') }}">Continue</a>
                        @else<form method="POST" action="{{ route('tracks.switch-active') }}">@csrf<input type="hidden" name="track_id" value="{{ $ft->track_id }}"><button class="b b--main">Work in this track</button></form>@endif
                        @if(!$ft->is_primary)<form method="POST" action="{{ route('tracks.switch-primary') }}">@csrf<input type="hidden" name="track_id" value="{{ $ft->track_id }}"><button class="b" @disabled($switches >= 2) @if($switches >= 2) data-tip="You changed it twice this quarter. You can change it again next quarter." @endif>Make it my main track</button></form>@endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    @foreach($asked as $ft)
        @php $open = $ft->status !== F::STATUS_PENDING; @endphp
        <section class="box box__in askedfor {{ Portal::tone($ft->track->slug) }}">
            <div class="askedfor__t"><h2 class="h2">{{ $ft->track->name }}</h2><span class="state {{ ['pending' => 's-wait', 'needs_revision' => 's-back'][$ft->status] ?? '' }}">{{ ['pending' => 'With the team', 'needs_revision' => 'The team has a question', 'rejected' => 'Not now'][$ft->status] ?? $ft->status }}</span></div>
            @if($ft->status === F::STATUS_PENDING)
                <p class="muted">You asked {{ $ft->requested_at?->diffForHumans() }}. A person reads it and writes back; you get a notification.</p>
            @else
                @if($ft->review_notes)<p class="saying">{{ $ft->review_notes }}</p>@endif
                <form method="POST" action="{{ route('tracks.enroll') }}" class="askedfor__f">@csrf<input type="hidden" name="track_id" value="{{ $ft->track_id }}">
                    <label><b>{{ $ft->status === F::STATUS_NEEDS_REVISION ? 'Your answer' : 'What changed since then?' }}</b><textarea class="field" name="motivation" rows="3" maxlength="1000" required>{{ old('track_id') === $ft->track_id ? old('motivation') : $ft->motivation }}</textarea></label>
                    <button class="b b--main">Send it again</button></form>
            @endif
        </section>
    @endforeach

    @if($others->isNotEmpty())
        <section>
            @if($mine->isNotEmpty() || $asked->isNotEmpty())<h2 class="h2">Other tracks</h2><p class="muted small-t" style="margin:2px 0 14px">Most fellows finish one track first. If another one fits your goal better, tell the team why.</p>@endif
            <div class="tcards">
                @foreach($others as $o)
                    @php $t = $o['track']; $info = $o['info']; @endphp
                    <article class="box tcard {{ Portal::tone($t->slug) }}" x-data="{ ask: {{ old('track_id') === $t->id ? 'true' : 'false' }} }">
                        <div class="tcard__top"><span class="tcard__i">@include('portal.i', ['i' => Portal::sign($t->slug), 'ic' => 'i--l'])</span><div><h2>{{ $t->name }}</h2><p class="faint">{{ $info['first_job'] ?? $o['level'] }}</p></div></div>
                        <p>{{ $info['story'] ?? $t->description }}</p>
                        <ol class="tway">@foreach(Portal::way($t->slug) as [$icon, $name])<li>@include('portal.i', ['i' => $icon])<span>{{ $name }}</span></li>@endforeach</ol>
                        @if($info['pathways'] ?? [])<p class="muted small-t">After {{ $o['shared'] ?: 'the shared' }} chapters you choose: {{ collect($info['pathways'])->values()->join(', ', ' or ') }}.</p>@endif
                        <form method="POST" action="{{ route('tracks.enroll') }}">@csrf<input type="hidden" name="track_id" value="{{ $t->id }}">
                            @if($mine->isEmpty() && $asked->isEmpty())
                                <button class="b b--main b--l">Start this track</button>
                            @else
                                <button type="button" class="b" x-show="!ask" @click="ask = true; $nextTick(() => $refs.why.focus())">Ask for this track</button>
                                <div x-show="ask" x-cloak class="askedfor__f"><label><b>Why this track, and why now?</b><textarea class="field" name="motivation" rows="3" maxlength="1000" x-ref="why" placeholder="{{ ['tone-ds' => 'I want to read the numbers of the shop I build for.', 'tone-cy' => 'I want to protect the apps I build.', 'tone-cl' => 'I want to run what I build, not only write it.'][Portal::tone($t->slug)] ?? 'I want to build the tool, not only analyse its data.' }}">{{ old('track_id') === $t->id ? old('motivation') : '' }}</textarea></label>
                                    <div class="acts"><button class="b b--main">Send my request</button><button type="button" class="b" @click="ask = false">Cancel</button></div></div>
                            @endif
                        </form>
                    </article>
                @endforeach
            </div>
        </section>
    @elseif($mine->isEmpty() && $asked->isEmpty())
        <div class="box empty"><p>No track is open right now. Write to the team and they tell you what comes next.</p><a class="b b--main" href="{{ route('help.index') }}">Write to the team</a></div>
    @endif
</div>
@endsection
