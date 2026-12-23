{{-- What this person did: reviewed projects first, then days, skills, certificates, videos, talks and writing. --}}
@php
    use App\Services\ProfileService as P;
    $first = explode(' ', trim($fellow->name))[0];
    $strong = collect($skills)->where('percent', '>', 0)->sortByDesc('percent')->values();
    $medal = [1 => '1st', 2 => '2nd', 3 => '3rd'];
@endphp
@if($projects->isNotEmpty() || ($mine && $next))
    <section aria-labelledby="pf-work">
        <div class="h2-row"><h2 class="h2" id="pf-work">Projects</h2><p class="faint small-t">@if($mine && $projects->count() > 1)Press the star to show one first @elseif($projects->isNotEmpty())Each one was reviewed by a person of the I-NNOVA team @endif</p></div>
        <ul class="works" @if($mine) x-ref="works" @endif>
            @foreach($projects as $p)
                <li class="box work" data-id="{{ $p['id'] }}">
                    <div class="work__t"><h3>{{ P::plain($p['title']) }}</h3>
                        @if($mine && $projects->count() > 1)<button type="button" class="work__s" aria-pressed="{{ $p['pinned'] ? 'true' : 'false' }}" aria-label="Show this project first" data-tip="{{ $p['pinned'] ? 'Shown first' : 'Show this first' }}" @click="pin($el)">@include('portal.i', ['i' => 'spark'])</button>@endif</div>
                    <p class="work__x">The task: {{ $p['summary'] }}</p>
                    <p class="work__m">@if($p['score'])<span class="work__n">@include('portal.i', ['i' => 'check']){{ $p['score'] }} out of 100</span>@endif<span>{{ $p['date']?->format('M Y') }}</span>
                        @if($p['live'])<a class="text-link" href="{{ $p['live'] }}" target="_blank" rel="noopener noreferrer nofollow">Try it</a>@endif
                        @if($p['url'])<a class="text-link" href="{{ $p['url'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ $p['live'] ? 'The code' : 'See the work' }}</a>@endif</p>
                </li>
            @endforeach
            @if($mine && $next)<li class="work work--next"><a href="{{ $next['url'] }}"><small>{{ $projects->isEmpty() ? 'Your first project stands here' : 'Next here' }}</small><h3>{{ $next['title'] }}</h3><p>{{ $next['chapter'] }}</p></a></li>@endif
        </ul>
        @if($exercises->isNotEmpty())<details class="more-in"><summary>{{ $exercises->count() }} more approved {{ Str::plural('exercise', $exercises->count()) }}@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><p>{{ $exercises->implode(', ') }}.</p></details>@endif
    </section>
@endif

@if($days)
    <section class="box" aria-labelledby="pf-days">
        <div class="box__head"><h2 id="pf-days">{{ $days['active'] }} active {{ Str::plural('day', $days['active']) }} in {{ count($days['weeks']) >= 26 ? 'half a year' : count($days['weeks']) . ' weeks' }}</h2><span class="end scale only-wide">Less @foreach(range(0, 4) as $n)<i style="background:var(--sq-{{ $n }})"></i>@endforeach More</span></div>
        <div class="box__in"><div class="days days--wide" x-init="$el.scrollLeft = $el.scrollWidth"><table aria-label="One square per day"><thead><tr>@foreach($days['weeks'] as $w)<th>{{ $w['month'] }}</th>@endforeach</tr></thead>
            <tbody>@foreach(range(0, 6) as $r)<tr>@foreach($days['weeks'] as $w)@php $d = $w['days'][$r]; @endphp<td class="{{ $d ? 'l' . $d['level'] . ($d['today'] && $mine ? ' now' : '') : 'off' }}" @if($d) data-tip="{{ $d['tip'] }}" @endif></td>@endforeach</tr>@endforeach</tbody></table></div></div>
    </section>
@endif

@if($certificates->isNotEmpty())
    <section class="box" aria-labelledby="pf-cert"><div class="box__head"><h2 id="pf-cert">Certificates</h2></div><ul class="rows">@foreach($certificates as $c)<li><a class="rows__r" href="{{ route('certificates.show', $c) }}"><span class="rows__i is-done">@include('portal.i', ['i' => 'award'])</span><span class="rows__t"><b>{{ $c->skill_label }}</b><small>{{ $c->track?->name }}, {{ $c->issued_at->format('F Y') }}. Number {{ $c->code() }}</small></span>@include('portal.i', ['i' => 'arrow'])</a></li>@endforeach</ul></section>
@endif

@if($strong->isNotEmpty())
    <section class="box" aria-labelledby="pf-skill"><div class="box__head"><h2 id="pf-skill">Skills proved by reviewed work</h2>@if($mine)<a class="end text-link" href="{{ route('growth.index') }}">My growth</a>@endif</div>
        <div class="box__in"><ul class="bars bars--two">@foreach($strong->take(10) as $s)<li data-tip="{{ $s['description'] }}"><span>{{ $s['label'] }}</span><b>{{ $s['percent'] }}%</b><i><u style="width: {{ max(2, $s['percent']) }}%"></u></i></li>@endforeach</ul>
            @if($practice && $practice['solved'] >= 5)<p class="faint small-t">And {{ $practice['solved'] }} practice challenges solved, each checked by the computer.</p>@endif</div></section>
@endif

@if($videos->isNotEmpty())
    <section aria-labelledby="pf-vid"><h2 class="h2" id="pf-vid">{{ $mine ? 'You explain your work' : $first . ' explains the work' }}</h2><div class="vids">@foreach($videos as $v)<div>@include('partials.lesson.show-tell-video', ['video' => $v['video']])<p class="faint small-t">{{ P::plain($v['title']) }}</p></div>@endforeach</div></section>
@endif

@if($kickstart['rounds'] > 0 || $briefs->isNotEmpty())
    <section class="box" aria-labelledby="pf-won"><div class="box__head"><h2 id="pf-won">Challenges</h2></div><ul class="rows">
        @foreach($kickstart['placings'] as $e)<li><div class="rows__r"><span class="rows__i is-done">@include('portal.i', ['i' => 'flag'])</span><span class="rows__t"><b>{{ $medal[$e->rank] ?? "#{$e->rank}" }} in the {{ $e->divisionLabel() }} division</b><small>Kickstart Rounds: {{ $e->round->title }}, {{ $e->round->localStart()->format('F Y') }}</small></span><span class="state s-done" data-tip="{{ $first }} explained these solutions to the team">Checked</span></div></li>@endforeach
        @if($kickstart['rounds'] > 0)<li><div class="rows__r"><span class="rows__i">@include('portal.i', ['i' => 'clock'])</span><span class="rows__t"><b>Kickstart Rounds</b><small>Points in {{ $kickstart['rounds'] }} timed {{ Str::plural('round', $kickstart['rounds']) }}</small></span></div></li>@endif
        @foreach($briefs as $b)<li><a class="rows__r" href="{{ $b->url }}" target="_blank" rel="noopener noreferrer nofollow"><span class="rows__i is-done">@include('portal.i', ['i' => 'bag'])</span><span class="rows__t"><b>{{ $b->brief?->title }}</b><small>A task of {{ $b->brief?->company_name }}</small></span><span class="state {{ $b->status === 'winner' ? 's-done' : 's-wait' }}">{{ $b->status === 'winner' ? 'Winner' : 'Shortlisted' }}</span></a></li>@endforeach
    </ul></section>
@endif

@if($presentations->isNotEmpty() || $posts->isNotEmpty())
    <section class="box" aria-labelledby="pf-talk"><div class="box__head"><h2 id="pf-talk">Talks and writing</h2></div><ul class="rows">
        @foreach($presentations as $t)
            @php $said = $t->kindLabel() . ' at ' . $t->event_name . ', ' . $t->presented_at?->format('F Y'); @endphp
            <li>@if($mine)<a class="rows__r" href="{{ route('presentations.show', $t) }}">@else<div class="rows__r">@endif<span class="rows__i">@include('portal.i', ['i' => 'play'])</span><span class="rows__t"><b>{{ $t->title }}</b><small>{{ $said }}</small></span>@if($mine)</a>@else</div>@endif</li>
        @endforeach
        @foreach($posts->take(5) as $t)<li><a class="rows__r" href="{{ $t['url'] }}" target="_blank" rel="noopener noreferrer nofollow"><span class="rows__i">@include('portal.i', ['i' => 'pencil'])</span><span class="rows__t"><b>{{ P::plain($t['title']) }}</b><small>{{ $t['date']?->format('F Y') }}</small></span>@include('portal.i', ['i' => 'arrow'])</a></li>@endforeach
    </ul></section>
@endif
