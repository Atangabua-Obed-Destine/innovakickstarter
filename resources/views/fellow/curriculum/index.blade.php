{{--
    The curriculum: the road at the left, one chapter at a time at the right. The filters and the search look through
    every chapter at once (component "road" in resources/js/portal/road.js).
    @param array $road from RoadService::road()
--}}
@extends('layouts.app')

@section('title', 'Curriculum')

@php
    $ns = $nextStep ?? null;
    $experience = \App\Support\TrackExperience::for($currentTrack);
    $baseGaps = $orientationRequired ? [] : app(\App\Services\FoundationService::class)->gaps(auth()->user());
    $pathway = $pathwayInfo ? collect($pathwayInfo['definitions'])->firstWhere('key', $pathwayInfo['major']) : null;
    $nextIcon = !empty($ns['activity']) ? \App\Support\LessonShape::kind($ns['activity'])['icon'] : (['orientation' => 'flag', 'pathway' => 'route', 'waiting' => 'eye', 'done' => 'award'][$ns['kind'] ?? ''] ?? 'route');
    $nextSays = ['orientation' => 'Before Chapter 1', 'fix' => 'Fix this first', 'continue' => 'Your next step', 'start' => 'Up next', 'waiting' => 'In review', 'done' => 'You did it', 'pathway' => 'Your next step'][$ns['kind'] ?? ''] ?? 'Next';
    $percent = $road['total'] ? (int) floor(100 * $road['done'] / $road['total']) : 0;
@endphp

@section('content')
@if($milestones->isEmpty())
    <div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'soon'])</div><h2>Your curriculum is on its way</h2><p>The team is preparing the chapters of {{ $currentTrack->name }}. You get a message when the first one opens.</p></div>
@else
<div class="roadp" x-data="road({{ Js::from(['at' => $road['at'], 'filters' => array_map(fn ($f) => $f[1], \App\Services\RoadService::FILTERS)]) }})">
    <header class="roadp__top">
        <div>
            <h1>Your journey{{ $experience?->company() ? ' at ' . $experience->company() : '' }}</h1>
            <p class="muted">{{ $road['chapters_done'] }} of {{ $road['chapters_total'] }} chapters completed, {{ $road['done'] }} of {{ $road['total'] }} lessons approved</p>
        </div>
        <div class="roadp__meter"><span class="meter" style="--v: {{ $percent }}%"><i></i></span><b>{{ $percent }}%</b></div>
    </header>

    @include('portal.parts.hold')

    @if($ns)
        @if($ns['url'])<a class="box onward onward--big" href="{{ $ns['url'] }}">@else<div class="box onward onward--big">@endif
            <span class="onward__i">@include('portal.i', ['i' => $nextIcon, 'ic' => 'i--l'])</span>
            <span class="onward__t"><small>{{ $nextSays }}{{ !empty($ns['chapter_title']) ? ' · ' . ($ns['chapter'] ? 'Chapter ' . $ns['chapter'] . ', ' : '') . $ns['chapter_title'] : '' }}</small><b>{{ $ns['title'] }}</b>
                <span>@if(!empty($ns['deadline']))<em class="{{ $ns['urgent'] ? 'is-soon' : '' }}">{{ $ns['deadline'] }}.</em> @endif{{ $ns['note'] ?? '' }}@if(!empty($ns['why'])) It builds {{ $ns['why']['skill']['label'] }}, asked for in {{ (int) round($ns['why']['skill']['frequency'] * 100) }}% of the job adverts we read.@endif</span></span>
            @if($ns['url'])<span class="b b--main b--l">{{ $ns['cta'] }} @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</span>@endif
        @if($ns['url'])</a>@else</div>@endif
    @endif

    <div class="roadp__tools">
        <div class="tabs-in" role="group" aria-label="What to show">
            <button type="button" :class="!only && 'is-on'" :aria-pressed="!only" @click="show(null)">Chapters</button>
            @foreach(\App\Services\RoadService::FILTERS as $key => [$name])
                <button type="button" :class="only === '{{ $key }}' && 'is-on'" :aria-pressed="only === '{{ $key }}'" @click="show('{{ $key }}')" @disabled(!$road['counts'][$key])>{{ $name }} <span class="num">{{ $road['counts'][$key] }}</span></button>
            @endforeach
        </div>
        <label class="seekin">@include('portal.i', ['i' => 'search'])<input type="search" x-model="q" placeholder="Find a lesson" aria-label="Find a lesson"></label>
    </div>

    <div class="roadp__body" :class="searching && 'is-wide'">
        <nav class="rail" aria-label="Chapters" x-show="!searching">
            <a class="rail__c {{ $orientationDone ? 'is-done' : ($orientationRequired ? 'is-now' : 'is-open') }}" href="{{ route('curriculum.orientation') }}"><i>@include('portal.i', ['i' => $orientationDone ? 'check' : 'flag'])</i><span><b>Orientation: your path to senior level</b><small>{{ $orientationDone ? 'Look at it again any time' : ($orientationRequired ? 'Start here, about 20 minutes' : 'New · recommended') }}</small></span></a>
            @foreach($road['chapters'] as $c)
                @if($c['choice'])
                    <a class="rail__c is-choice is-{{ $c['state'] }}" href="{{ route('curriculum.pathway') }}"><i>@include('portal.i', ['i' => 'route'])</i><span><b>{{ $c['title'] }}</b><small>{{ $c['state'] === 'now' ? 'Choose now' : 'Look at them now, choose when the core is done' }}</small></span></a>
                @else
                    <a class="rail__c is-{{ $c['state'] }}" id="to-{{ $c['id'] }}" href="#milestone-{{ $c['id'] }}" @click.prevent="open('{{ $c['id'] }}')" :aria-current="at === '{{ $c['id'] }}' ? 'true' : null">
                        <i style="--v: {{ $c['total'] ? round($c['done'] / $c['total'], 3) : 0 }}">@if($c['state'] === 'done')@include('portal.i', ['i' => 'check'])@else{{ $c['number'] ?? '+' }}@endif</i>
                        <span><b>{{ $c['title'] }}</b><small>{{ $c['minor'] ? 'Extra chapter · ' : '' }}@if($c['state'] === 'now')<span class="only-wide">You are here, </span>@endif{{ match ($c['state']) { 'done' => 'Finished', 'now', 'open' => $c['done'] . ' of ' . $c['total'], default => $c['total'] . ' lessons' } }}</small></span>
                        @if($c['near'])<span class="faces">@foreach(array_slice($c['near'], 0, 2) as $f)<span class="face">{{ $f['initials'] }}</span>@endforeach</span>@endif
                    </a>
                @endif
            @endforeach
            <a class="rail__c is-end" href="{{ $career ? route('career.index') : route('profile.show') }}"><i>@include('portal.i', ['i' => 'award'])</i><span><b>The finish: your portfolio and the job search</b>@if($career)<small>Job-ready for {{ $career['role']['title'] }}: {{ $career['percent'] }}%</small>@endif</span></a>

            <div class="rail__more">
                @if($pathwayInfo)
                    <p><b>{{ $pathway ? 'Your pathway: ' . $pathway['title'] : 'Choose your pathway' }}</b></p>
                    <p>{{ $pathway ? 'Finished work is kept if you change.' : collect($pathwayInfo['definitions'])->pluck('title')->join(', ', ' or ') . '.' }} @if($pathway && $pathwayInfo['other_chapters']->isNotEmpty()) You can add a chapter of another pathway as an extra.@endif</p>
                    <a class="text-link" href="{{ route('curriculum.pathway') }}">{{ $pathway ? 'Change or add a chapter' : 'Compare them' }}</a>
                @endif
                @if($baseGaps)
                    <p class="mt-3">{{ $baseGaps === ['skills check'] ? 'Fifteen minutes show what to brush up before it gets steep.' : 'Worth ten minutes a day beside your chapters: ' . implode(', ', $baseGaps) . '.' }}</p>
                    <a class="text-link" href="{{ route($baseGaps === ['skills check'] ? 'base-camp.check' : 'base-camp.index') }}">{{ $baseGaps === ['skills check'] ? 'Take the skills check' : 'Open Base Camp' }}</a>
                @endif
            </div>
        </nav>

        <div class="roadp__main">
            @if($road['finished'])
                <section class="box won won__top" data-cheer="road-{{ $currentTrack->id }}"><div class="empty__kick" style="margin:0">@include('landing.kick', ['id' => 'end'])</div><div><h2>You finished every chapter</h2><p class="muted">Present your capstone at the next Presentation Day, share your portfolio and start your job search.</p></div><a class="b b--main" href="{{ route('presentations.index') }}">Presentations</a></section>
            @elseif($road['choosing'])
                <section class="box won won__top"><div class="empty__kick" style="margin:0">@include('landing.kick', ['id' => 'fork'])</div><div><h2>Choose your direction</h2><p class="muted">You have finished every shared chapter. Your next chapter opens as soon as you choose a pathway.</p></div><a class="b b--main" href="{{ route('curriculum.pathway') }}">Choose your pathway</a></section>
            @endif

            @foreach($road['chapters'] as $c)
                @continue($c['choice'])
                <section class="box chap is-{{ $c['state'] }}" id="milestone-{{ $c['id'] }}" data-chapter="{{ $c['id'] }}" x-show="sees('{{ $c['id'] }}')" @if($c['id'] !== $road['at']) x-cloak @endif>
                    <header class="chap__top">
                        <div class="chap__h">
                            <p class="faint">{{ $c['minor'] ? 'Extra chapter' : 'Chapter ' . $c['number'] }}</p>
                            <h2>{{ $c['title'] }}</h2>
                        </div>
                        <span class="state {{ ['done' => 's-done', 'now' => 's-here', 'open' => 's-open', 'later' => 's-lock'][$c['state']] }}">@include('portal.i', ['i' => ['done' => 'check', 'now' => 'pin', 'open' => 'circle', 'later' => 'lock'][$c['state']]]){{ ['done' => 'Finished', 'now' => 'You are here', 'open' => 'Open', 'later' => 'Opens later'][$c['state']] }}</span>
                    </header>
                    <div class="chap__in" x-show="!searching">
                        @if($c['says'])
                            <div class="chap__says" x-data="{ all: {{ $c['says']['long'] ? 'false' : 'true' }} }"><span class="face face--l">{{ $c['says']['initials'] }}</span><div><p class="faint">{{ $c['says']['name'] }}</p><div class="lesson-md" :class="!all && 'is-short'">{{ $c['says']['html'] }}</div><button type="button" class="text-link" x-show="!all" @click="all = true">Read all</button></div></div>
                        @else
                            <p class="muted">{{ $c['about'] }}</p>
                        @endif
                        @if($c['opens'])<p class="tells">@include('portal.i', ['i' => 'lock'])<span>{{ $c['opens'] }} You can already read the lessons.</span></p>@endif
                        <ul class="chap__facts">
                            @if($c['builds'])<li>@include('portal.i', ['i' => 'folder'])<span>You build: {{ implode(', ', $c['builds']) }}</span></li>@endif
                            @if($c['near'])<li>@include('portal.i', ['i' => 'users'])<span>{{ count($c['near']) <= 2 ? implode(' and ', array_column($c['near'], 'first')) : $c['near'][0]['first'] . ' and ' . (count($c['near']) - 1) . ' others' }} {{ count($c['near']) === 1 ? 'is' : 'are' }} in this chapter now</span></li>@endif
                        </ul>
                    </div>
                    @if($c['past'])
                        <button type="button" class="chap__past" x-show="!searching" @click="past = !past" :aria-expanded="past"><i class="lsn s-done">@include('portal.i', ['i' => 'check'])</i><span>{{ $c['past'] }} lessons approved</span><span class="text-link" x-text="past ? 'Hide them' : 'Show them'">Show them</span></button>
                    @endif
                    <ul class="lessons">
                        @foreach($c['lessons'] as $l)
                            <li @if($loop->index < $c['past']) data-past x-cloak @endif data-state="{{ $l['state'] }}" data-words="{{ Str::lower($l['title'] . ' ' . $l['kind']) }}" x-show="fits($el)" class="{{ in_array($l['state'], ['going', 'late', 'back'], true) || (!empty($ns['activity']) && $ns['activity']->id === $l['id']) ? 'is-now' : '' }}">
                                <a href="{{ $l['url'] }}">
                                    <i class="lsn {{ $l['class'] }}" title="{{ $l['says'] }}">@include('portal.i', ['i' => $l['icon']])</i>
                                    <span class="lessons__t"><b>{{ $l['title'] }}</b>
                                        <small>@include('portal.i', ['i' => $l['kind_icon']]){{ $l['kind'] }}@if($l['catch_up'])<em>Added later, optional for you</em>@elseif(!$l['required'])<em>Optional</em>@endif
                                            @if($l['mark'])<em class="{{ $l['mark'] === 'strong' ? 'is-good' : 'is-low' }}">{{ $l['mark'] === 'strong' ? 'You know it well' : 'Look again' }}</em>@endif
                                            @if($l['peers'])<em class="only-wide">{{ $l['peers']['count'] === 1 && $l['peers']['latest'] ? $l['peers']['latest'] . ' finished it' : $l['peers']['count'] . ' ' . Str::plural('classmate', $l['peers']['count']) . ' finished it' }}</em>@endif</small></span>
                                    <span class="lessons__e">
                                        @if($l['state'] === 'done')<b>{{ $l['score'] ? $l['score'] . '%' : '' }}</b><small>{{ $l['got'] ? '+' . $l['got'] . ' points' : 'Approved' }}</small>
                                        @elseif($l['due'])<b class="{{ $l['soon'] ? 'is-soon' : '' }}">{{ $l['says'] }}</b><small class="{{ $l['soon'] ? 'is-soon' : '' }}">{{ $l['due'] }}</small>
                                        @elseif(in_array($l['state'], ['open', 'locked'], true))<small>{{ $l['points'] }} points</small>
                                        @else<b>{{ $l['says'] }}</b>@endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            <p class="box box__in muted" x-show="searching && !hits" x-cloak>Nothing fits <span x-show="q">"<span x-text="q"></span>"</span>. Try one word of the title, or <button type="button" class="text-link" @click="q = ''; show(null)">see the chapters</button>.</p>
        </div>
    </div>
</div>
@endif
@endsection
