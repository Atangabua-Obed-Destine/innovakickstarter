{{-- Home: today first. Kick greets the fellow with something true about them; everything about growth lives on My growth. --}}
@extends('layouts.app')
@section('title', 'Home')
@section('content')
@php
    $first = explode(' ', trim($user->name))[0];
    $manager = $experience?->hasStory() ? $experience->manager() : null;
    $left = $today['left'] ?? 0;
    // What Kick knows about the very task that is next is said on that task; only something else gets its own line.
    $on = strtok((string) ($today['next']['url'] ?? ''), '#');
    $about = $on ? collect($insights)->first(fn ($i) => $i['url'] && strtok($i['url'], '#') === $on) : null;
    $rest = collect($insights)->filter(fn ($i) => $i['url'] && strtok($i['url'], '#') !== $on);
    $tip = $rest->first(fn ($i) => $i['mood'] !== 'good') ?? $rest->first();
    $names = $requested->map(fn ($r) => $r->track?->name)->filter()->implode(' and ');
    $count = ['Nothing', 'One thing', 'Two things', 'Three things', 'Four things', 'Five things', 'Six things'];
    $line = $moment['text'] ?? match (true) {
        !$today => 'Good to see you.',
        $left === 0 => $today['total'] ? 'Everything on your list is done. See you tomorrow!' : 'Nothing is open for you right now.',
        default => ($count[$left] ?? "{$left} things") . ($today['done'] ? ' left' : '') . " for today, about {$today['minutes']} minutes.",
    };
@endphp

@if(!$track)
    <div class="hello"><div class="hello__text"><h1>{{ \App\Support\Portal::greeting() }}, {{ $first }}</h1><p>Choose a track and your first day can start.</p></div></div>
    <div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'none'])</div>
        <h2>{{ $names ? 'Your track is being looked at' : 'You have no track yet' }}</h2>
        <p>{{ $names ? "The team is checking your request for {$names}. You get a message as soon as it is decided." : 'A track is what you will learn here, step by step, with real projects.' }}</p>
        <a class="b b--main b--l" href="{{ route('tracks.select') }}">{{ $names ? 'See my request' : 'See the tracks' }}</a></div>
@else

@if($attendanceSession || $unpaid->isNotEmpty() || $interview || $names)
<div class="flags">
    @if($attendanceSession)@include('portal.clock')@endif
    @if($unpaid->isNotEmpty())
        <div class="note note--warn">@include('portal.i', ['i' => 'wallet'])<div><b>{{ $unpaid->count() === 1 ? 'One fee is' : $unpaid->count() . ' fees are' }} still to pay</b><p class="muted">{{ \App\Support\Portal::money($unpaid->first()->amount_total - $unpaid->first()->amount_paid) }}{{ $unpaid->first()->final_due_date ? ', due on ' . $unpaid->first()->final_due_date->format('j F') : '' }}. You can pay in parts.</p></div><a class="b" href="{{ route('fees.index') }}">See my fees</a></div>
    @endif
    @if($interview)
        <div class="note note--info">@include('portal.i', ['i' => 'talk'])<div><b>Your interview is {{ $interview->scheduled_at->isToday() ? 'today' : ($interview->scheduled_at->isTomorrow() ? 'tomorrow' : 'on ' . $interview->scheduled_at->format('l j F')) }} at {{ $interview->scheduled_at->format('H:i') }}</b><p class="muted">A quiet place and a microphone are all you need.</p></div><a class="b" href="{{ route('interviews.show', $interview) }}">Get ready</a></div>
    @endif
    @if($names)
        <div class="note">@include('portal.i', ['i' => 'clock'])<div><b>{{ $names }}</b>: {{ $requested->contains('status', 'needs_revision') ? 'the team asks you to change something in your request.' : 'the team is looking at your request.' }}</div><a class="b" href="{{ route('tracks.select') }}">See it</a></div>
    @endif
</div>
@endif

<div class="home">
    <div>
        <header class="hello">
            <div class="hello__text"><h1>{{ \App\Support\Portal::greeting() }}, {{ $first }}</h1><p>{{ $line }}</p></div>
            <button type="button" class="hello__kick" data-kick-says="{{ json_encode($kickLines, JSON_UNESCAPED_UNICODE) }}" @if($moment['cheer'] ?? false) data-cheer="{{ md5($line) }}" @endif aria-label="Kick, your helper. Press for a tip."><span><span class="block">@include('landing.kick', ['id' => 'home'])</span></span></button>
        </header>
        @if($today)@include('portal.today', ['class' => 'perched-on'])@else<div class="box empty perched-on"><h2>Nothing to plan yet</h2><p>This track has no lessons on the site yet. Use the time in the Practice Lab or Base Camp.</p><a class="b b--main" href="{{ route('base-camp.index') }}">Open Base Camp</a></div>@endif

        @include('pwa.install-card')
        @include('pwa.push-card')

        @if($chapter && $chapter['now'])
            @php $now = $chapter['now']; $open = $now['total'] - $now['done']; $isLast = $now['number'] === collect($chapter['chapters'])->last()['number']; @endphp
            <section class="box" aria-labelledby="chap-t">
                <div class="box__in">
                    <div class="nowch"><h2 id="chap-t">Chapter {{ $now['number'] }}: {{ $now['title'] }}</h2><span class="faint">{{ $now['done'] }} of {{ $now['total'] }} approved</span></div>
                    <div class="bits">
                        @foreach($now['bits'] as $b)
                            @if($b['url'])<a href="{{ $b['url'] }}" class="{{ $b['is'] }}" data-tip="{{ $b['title'] }}: {{ $b['says'] }}" aria-label="{{ $b['title'] }}: {{ $b['says'] }}"></a>
                            @else<span data-tip="{{ $b['title'] }}: {{ $b['says'] }}"></span>@endif
                        @endforeach
                    </div>
                    <div class="chap__low">
                        <p class="muted">{{ $open === 1 ? 'One more approved lesson' : "{$open} more approved lessons" }} and {{ $isLast ? 'your road is complete.' : 'the next chapter opens.' }}</p>
                        @if($chapter['with'])
                            <a class="with" href="{{ route('community.index') }}" data-tip="In this chapter now: {{ collect($chapter['with'])->take(8)->pluck('first')->implode(', ') }}"><span class="faces" aria-hidden="true">@foreach(array_slice($chapter['with'], 0, 4) as $m)<span class="face">{{ $m['initials'] }}</span>@endforeach</span>{{ count($chapter['with']) === 1 ? $chapter['with'][0]['first'] . ' is here too' : count($chapter['with']) . ' classmates are here too' }}</a>
                        @endif
                    </div>
                </div>
                <nav class="path" aria-label="Your chapters">
                    @foreach($chapter['chapters'] as $c)@if($c['choice'] ?? 0)<a href="{{ route('curriculum.pathway') }}" class="is-choice" data-tip="You choose your pathway here: {{ $c['choice'] }} chapters of your own" aria-label="Your pathway: {{ $c['choice'] }} chapters you choose"><b>@include('portal.i', ['i' => 'swap'])</b></a>@continue @endif<a href="{{ route('curriculum.index') }}#milestone-{{ $c['id'] }}" class="{{ $c['finished'] ? 'is-done' : ($c['now'] ? 'is-now' : '') }}" data-tip="{{ $c['title'] }}: {{ $c['done'] }} of {{ $c['total'] }}" aria-label="Chapter {{ $c['number'] }}: {{ $c['title'] }}"><b>@if($c['finished'])@include('portal.i', ['i' => 'check'])@else{{ $c['number'] }}@endif</b></a>@endforeach
                </nav>
            </section>
        @endif

        @if($feed->isNotEmpty())
            <section class="box" aria-labelledby="feed-t">
                <div class="box__head"><h2 id="feed-t">From your classmates</h2><a class="end text-link" href="{{ route('community.index') }}">See all</a></div>
                <ul class="feed">
                    @foreach($feed as $e)
                        @php $said = $e->said(); $own = $e->fellow_id === $user->id; $w = preg_split('/\s+/', trim((string) $e->fellow?->name)); $who = $own ? 'You' : trim(($w[0] ?: 'A classmate') . (isset($w[1]) ? ' ' . mb_substr($w[1], 0, 1) . '.' : ''));
                            $line = $said['did'] ? ($own ? preg_replace('/^is\b/', 'are', $said['did']) : $said['did']) . ' ' . $said['what'] : ($said['what'] === $e->title ? '' : lcfirst($said['what'])); @endphp
                        <li><span class="face" aria-hidden="true">@if($e->fellow)@include('portal.face', ['me' => $e->fellow])@endif</span><p>@if($line)<b>{{ $who }}</b> {{ $line }}@else{{ $e->title }}@endif <span class="faint whitespace-nowrap">{{ $e->created_at->diffForHumans(null, true) }}</span></p>
                            @if(!$own)<button type="button" class="clap" data-clap="{{ route('community.kudos', $e) }}" aria-pressed="{{ $e->given_kudos ? 'true' : 'false' }}" aria-label="Give kudos to {{ explode(' ', trim($e->fellow?->name ?? 'them'))[0] }}"><span aria-hidden="true">👏</span><b>{{ $e->kudos_count ?: '' }}</b></button>
                            @elseif($e->kudos_count)<span class="state">👏 {{ $e->kudos_count }}</span>@endif</li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    <div>
        @if($manager)
            <section class="box"><div class="box__in msg"><span class="face face--l" aria-hidden="true">{{ $manager['initials'] }}</span>
                <div><small>{{ $manager['name'] }}, your manager</small><p>{{ $managerLine ?? $experience->greeting() }}</p></div></div></section>
        @endif

        <section class="box" aria-labelledby="week-t">
            <div class="box__head"><h2 id="week-t">Your week</h2><a class="end text-link" href="{{ route('standing.show') }}">Weekly bar</a></div>
            <div class="box__in">
                <div class="week">@foreach($week as $d)<div class="{{ $d['did'] ? 'did' : '' }} {{ $d['now'] ? 'now' : '' }}" data-tip="{{ $d['long'] }}: {{ $d['did'] ? 'active' : ($d['later'] ? 'to come' : 'nothing yet') }}"><i>@include('portal.i', ['i' => 'check'])</i>{{ $d['name'] }}</div>@endforeach</div>
                <div class="days">
                    <table aria-label="Your last {{ \App\Services\HomeService::WEEKS }} weeks, one square per day"><thead><tr>@foreach($days['weeks'] as $w)<th>{{ $w['month'] }}</th>@endforeach</tr></thead>
                        <tbody>@foreach(range(0, 6) as $r)<tr>@foreach($days['weeks'] as $w)@php $d = $w['days'][$r]; @endphp<td class="{{ $d ? 'l' . $d['level'] . ($d['today'] ? ' now' : '') : 'off' }}" @if($d) data-tip="{{ $d['tip'] }}" @endif></td>@endforeach</tr>@endforeach</tbody></table>
                </div>
                <div class="days__low"><span>{{ $days['active'] }} active {{ Str::plural('day', $days['active']) }}</span><span class="scale">Less @foreach(range(0, 4) as $n)<i style="background:var(--sq-{{ $n }})"></i>@endforeach More</span></div>
            </div>
        </section>

        @if($level)
            <section class="box" aria-labelledby="level-t">
                <div class="box__head"><h2 id="level-t">{{ $level['name'] }}</h2><a class="end text-link" href="{{ route('growth.index') }}">My growth</a></div>
                <div class="box__in small">
                    @if($level['percent'] !== null)
                        <div class="ends"><span class="muted">Next: {{ $level['next'] }}</span><b>{{ $level['percent'] }}%</b></div>
                        <div class="meter" role="img" aria-label="{{ $level['percent'] }} percent of the way" style="--v:{{ max(2, $level['percent']) }}%"><i></i></div>
                    @elseif($level['next'])<p><b>Next: {{ $level['next'] }}</b></p>@endif
                    <p class="faint">{{ $level['how'] }}</p>
                </div>
            </section>
        @endif

        @if($pod)
            <a class="box row row--box" href="{{ route('mentorship-pod.show') }}"><span class="face face--l" style="background:{{ $pod->color ?? 'var(--violet)' }};font-size:20px" aria-hidden="true">{{ $pod->emoji ?? '🫂' }}</span><span><b>{{ $pod->display_name }}</b><small>{{ $pod->active_member_count }} members, led by {{ $pod->isLead($user) ? 'you' : $pod->lead?->first_name }}</small></span><span class="end">@include('portal.i', ['i' => 'right'])</span></a>
        @endif

        @if($internship && $internship->approved_start_date && $internship->approved_end_date && !$internship->is_expired)
            <section class="box"><div class="box__in small">
                <div class="ends"><b>Your internship</b><span class="faint">{{ $internship->approved_start_date->isFuture() ? 'starts ' . $internship->approved_start_date->format('j F') : ($internship->days_remaining ?? 0) . ' days left' }}</span></div>
                <div class="meter" style="--v:{{ $internship->progress_percent ?? 0 }}%"><i></i></div>
                <p class="faint">{{ $internship->approved_start_date->format('j M') }} to {{ $internship->approved_end_date->format('j M Y') }}{{ $internship->institution_name ? ', ' . $internship->institution_name : '' }}</p></div></section>
        @endif
    </div>
</div>
@endif
@endsection
