{{-- The classmates: who stands next to you on the road, what they finished, and applause (the [data-clap] buttons in resources/js/portal.js). --}}
@extends('layouts.app')

@section('title', 'Community')

@php
    use App\Services\TrackFeedService as Feed;
    $icons = ['chapter' => 'flag', 'project' => ['tone-ds' => 'chart', 'tone-cy' => 'shield', 'tone-cl' => 'cloud'][\App\Support\Portal::tone($track->slug)] ?? 'code', 'brand_post' => 'pencil', 'presentation' => 'play', 'level_up' => 'growth', 'practice_streak' => 'flame', 'certificate' => 'award', 'detective' => 'search', 'brief' => 'bag', 'orientation' => 'users'];
    $day = fn ($d) => $d->isToday() ? 'Today' : ($d->isYesterday() ? 'Yesterday' : ($d->gt(now()->subDays(6)->startOfDay()) ? $d->format('l') : $d->format($d->isSameYear(now()) ? 'j F' : 'j F Y')));
    $days = $events->getCollection()->groupBy(fn ($e) => $e->created_at->toDateString())->map(fn ($list) => $list->groupBy('fellow_id'));
    $youtube = app(\App\Services\YouTubeVideoService::class);
    $first = fn ($u) => explode(' ', trim((string) $u?->name))[0] ?: 'A classmate';
    $short = fn ($u) => ($p = preg_split('/\s+/', trim((string) $u?->name))) && isset($p[1]) ? $p[0] . ' ' . mb_substr($p[1], 0, 1) . '.' : ($p[0] ?: 'A classmate');
    $here = $around['here']; $past = $around['past'];
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>Your classmates</h1><p>{{ $fellowCount }} {{ Str::plural('fellow', $fellowCount) }} in {{ $track->name }}. See what they finished, and tell them when it is good.</p></div></header>

    <div class="two">
        <div>
            @if($job = $review->first())
                <section class="box callout"><span class="rows__i">@include('portal.i', ['i' => 'eye'])</span><div><h2>A classmate waits for your review</h2><p>{{ $job->curriculumActivity?->title }}. They can only go on when you have looked at it. It takes about 15 minutes.</p></div><a class="b b--main" href="{{ route('curriculum.peer-review.form', $job) }}">Look at it</a></section>
            @endif

            @if(count($counts) > 1)
                <nav class="tabs-in" aria-label="Show"><a href="{{ route('community.index') }}" class="{{ $show ? '' : 'is-on' }}">Everything</a>@foreach($counts as $key => $n)<a href="{{ route('community.index', ['show' => $key]) }}" class="{{ $show === $key ? 'is-on' : '' }}">{{ Feed::SHOW[$key][0] }} <span class="faint">{{ $n }}</span></a>@endforeach</nav>
            @endif

            @forelse($days as $date => $people)
                <section class="feedday"><h2 class="h2">{{ $day(\Carbon\Carbon::parse($date)) }}</h2>
                    <ul class="box">
                        @foreach($people as $list)
                            @php $who = $list->first()->fellow; $me = $who?->id === $user->id; @endphp
                            <li class="mate">
                                @if($who?->hasOpenPage() && !$me)<a class="face face--l" href="{{ route('public.profile.show', $who) }}" aria-label="The page of {{ $first($who) }}">@include('portal.face', ['me' => $who])</a>@else<span class="face face--l" aria-hidden="true">@if($who)@include('portal.face', ['me' => $who])@endif</span>@endif
                                <div class="mate__in"><p class="mate__who"><b>{{ $short($who) }}</b>@if($me)<span class="faint">You</span>@endif</p>
                                    <ul>
                                        @foreach($list as $e)
                                            @php $said = $e->said(); $video = $youtube->videoId($e->url); @endphp
                                            <li><span class="mate__i" aria-hidden="true">@include('portal.i', ['i' => $icons[$e->type] ?? 'check'])</span>
                                                <div class="mate__t"><p>@if($said['did'])<span class="muted">{{ $said['did'] }}</span> @endif<b>{{ $said['what'] }}</b></p>
                                                    @if($e->type === 'presentation' && $e->body)<p class="faint small-t">{{ $e->body }}</p>@endif
                                                    @if($e->url && !$video)<a class="text-link small-t" href="{{ $e->url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $e->type === 'brand_post' ? ($me ? 'Open the post' : 'Read it and leave a comment') : ($e->type === 'certificate' ? 'See the certificate' : 'See the work') }}</a>@endif
                                                    @if($video)<div class="mate__v">@include('partials.lesson.show-tell-video', ['video' => ['id' => $video, 'title' => $me ? 'You explain it' : $first($who) . ' explains it', 'watch' => "https://www.youtube.com/watch?v={$video}", 'embed' => "https://www.youtube-nocookie.com/embed/{$video}?rel=0", 'thumb' => "https://i.ytimg.com/vi/{$video}/hqdefault.jpg"]])</div>@endif</div>
                                                @if($me)@if($e->kudos_count)<span class="state">👏 {{ $e->kudos_count }}</span>@endif
                                                @else<button type="button" class="clap" data-clap="{{ route('community.kudos', $e) }}" aria-pressed="{{ $e->given_kudos ? 'true' : 'false' }}" aria-label="Give kudos to {{ $first($who) }}"><span aria-hidden="true">👏</span><b>{{ $e->kudos_count ?: '' }}</b></button>@endif</li>
                                        @endforeach
                                    </ul></div></li>
                        @endforeach
                    </ul></section>
            @empty
                <div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'com', 'full' => true])</div><h2>{{ $show ? 'Nothing of this kind yet' : 'The first line here can be yours' }}</h2><p>Finish a project or a chapter, and your classmates see it on this page.</p><a class="b b--main" href="{{ route('curriculum.index') }}">Open my Curriculum</a></div>
            @endforelse

            @if($events->hasPages())<nav class="acts" aria-label="More pages">@if($events->previousPageUrl())<a class="b" href="{{ $events->previousPageUrl() }}">Newer</a>@endif @if($events->nextPageUrl())<a class="b" href="{{ $events->nextPageUrl() }}">Older</a>@endif</nav>@endif
        </div>

        <aside>
            @if($here || $past)
                <section class="box box__in nearby">
                    @if($here)
                        <h2 class="h2">{{ $around['chapter'] ? 'In your chapter now' : 'They finished it all, like you' }}</h2>@if($around['chapter'])<p class="faint small-t">{{ $around['chapter'] }}</p>@endif
                        <ul class="nearby__l">@foreach(array_slice($here, 0, 8) as $f)<li>@if($f['open'])<a href="{{ route('public.profile.show', $f['id']) }}"><span class="face">@include('portal.mini')</span>{{ $f['first'] }}</a>@else<span class="face">@include('portal.mini')</span>{{ $f['first'] }}@endif</li>@endforeach</ul>
                        @if(count($here) > 8)<p class="faint small-t">and {{ count($here) - 8 }} more</p>@endif
                    @endif
                    @if($past)
                        <h2 class="h2">{{ $here ? 'Already past it' : 'Already past your chapter' }}</h2><p class="faint small-t">They had the same questions as you.</p>
                        <ul class="nearby__l">@foreach(array_slice($past, 0, 6) as $f)<li>@if($f['open'])<a href="{{ route('public.profile.show', $f['id']) }}"><span class="face">@include('portal.mini')</span>{{ $f['first'] }}</a>@else<span class="face">@include('portal.mini')</span>{{ $f['first'] }}@endif</li>@endforeach</ul>
                        @if(count($past) > 6)<p class="faint small-t">and {{ count($past) - 6 }} more</p>@endif
                    @endif
                </section>
            @endif

            <section class="box box__in"><h2 class="h2">Applause for you</h2>
                @if($received['total'])
                    <p class="applause"><b class="fig">{{ $received['total'] }}</b> <span aria-hidden="true">👏</span></p>
                    <ul class="nearby__k">@foreach($received['last'] as $k)<li><span class="face face--s">@if($k['person'])@include('portal.face', ['me' => $k['person']])@endif</span><span><b>{{ $k['name'] }}</b> for {{ $k['what'] }}</span></li>@endforeach</ul>
                @else<p class="muted">Nobody yet. What you finish shows here, and people clap for people who clap for them.</p>@endif
            </section>

            <section class="box box__in"><h2 class="h2">What they see of you</h2>
                <form method="POST" action="{{ route('community.visibility') }}">@csrf<input type="hidden" name="show_in_track_feed" value="{{ $user->show_in_track_feed ? 0 : 1 }}">
                    <button class="who__open flip" role="switch" aria-checked="{{ $user->show_in_track_feed ? 'true' : 'false' }}"><i></i><span><b>{{ $user->show_in_track_feed ? 'You appear in this feed.' : 'You are hidden from this feed.' }}</b><small>{{ $user->show_in_track_feed ? 'Finished chapters, projects and posts. Never scores, and never work that came back.' : 'Turn it on, and classmates can cheer for you.' }}</small></span></button></form></section>
        </aside>
    </div>
</div>
@endsection
