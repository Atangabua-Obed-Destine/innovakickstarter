{{-- Job Market: how much of what real adverts ask for is proved, adverts sorted by fit, an advert read for the fellow, and the interviews that follow (component "jobs"). --}}
@extends('layouts.app')

@section('title', 'Job Market')

@php
    use App\Services\JobMarketService as M;
    $role = $ready['role']; $pct = $ready['percent']; $gap = $ready['gap'];
    $n = $data['summary']['postings'] ?? count($data['postings'] ?? []);
    $pf = fn ($f) => (int) round($f * 100);
    $of = fn ($s) => $s['p']['proof'] >= 0.999 ? 'have' : ($s['p']['proof'] > 0 ? 'growing' : 'not');
    $counts = collect($ready['taught'])->countBy($of);
    $states = ['have' => ['s-done', 'Proved', 'check'], 'growing' => ['s-go', 'Growing', 'growth'], 'not' => ['', 'Not yet', 'clock'], 'missing' => ['', 'Not yet', 'clock'], 'beyond' => ['s-wait', 'Not on your road', 'route'], 'unmeasured' => ['', 'We cannot measure it', 'dots']];
    $steps = ['passed' => ['s-done', 'Ready'], 'practising' => ['s-go', 'Practising'], 'not_yet' => ['', 'Not yet'], 'info' => ['', 'Good to know']];
    $go = ['screen' => ['profile.edit', 'Open my profile'], 'online_test' => ['practice.index', 'Practise'], 'technical' => ['interviews.index', 'Mock interviews'], 'take_home' => ['curriculum.index', 'My projects'], 'case' => ['detective.index', 'Open the cases'],
        'presentation' => ['presentations.index', 'Presentations'], 'behavioural' => ['interviews.index', 'Mock interviews'], 'code_review_exercise' => ['practice.index', 'Practise']];
    $passed = collect($hiringLoop)->where('status', 'passed')->count();
    $info = collect($data['skills'])->where('kind', 'info');
    $name = fn ($k) => collect($data['skills'])->firstWhere('key', $k)['label'] ?? $k;
    $next = $gap['p']['next'][0] ?? null;
    $cfg = ['tab' => ['roles' => 'map', 'sources' => 'fits'][$tab] ?? (in_array($tab, ['map', 'fits', 'advert', 'loop'], true) ? $tab : 'map'), 'role' => $role['key'], 'fits' => $fits, 'text' => (string) old('advert', '')];
@endphp

@section('content')
<div class="page" x-data="jobs({{ Js::from($cfg) }})">
    <section class="box jobs">
        <div class="dial dial--xl" style="--v: {{ $pct / 100 }}" role="img" aria-label="{{ $pct }} percent"><svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="18"/><circle class="dial__v" cx="22" cy="22" r="18"/></svg><b>{{ $pct }}%</b></div>
        <div class="jobs__t"><h1>You have proof for {{ $pct }}% of what {{ $role['title'] }} adverts ask for</h1>
            <p>Counted in {{ $role['postings'] ?? $n }} real adverts for first jobs. Only approved work and certificates are proof.</p>
            @if($gap)<p class="jobs__g">Biggest gap: <b>{{ $gap['label'] }}</b>, asked in {{ $pf($gap['role_frequency']) }}% of them.</p>@endif
            <div class="acts">@if($enrolment?->offer_unlocked_at)<a class="b b--main" href="{{ route('career.offer') }}">@include('portal.i', ['i' => 'paper'])Open your mock job offer</a>@endif
                @if($next)<a class="b {{ $enrolment?->offer_unlocked_at ? '' : 'b--main' }}" href="{{ route('curriculum.activity.show', $next['id']) }}">Prove it: {{ $next['title'] }}</a>@endif</div></div>
        @unless($enrolment?->offer_unlocked_at)
            <div class="jobs__o"><b>A mock job offer waits at</b>
                <p><span class="meter" style="--v: {{ min(100, round(100 * $pct / M::OFFER_READINESS)) }}%"><i></i></span><small>{{ $pct }} of {{ M::OFFER_READINESS }}% proved</small></p>
                <p><span class="meter" style="--v: {{ min(100, round(100 * $passed / M::OFFER_STAGES)) }}%"><i></i></span><small>{{ min($passed, M::OFFER_STAGES) }} of {{ M::OFFER_STAGES }} interview steps ready</small></p></div>
        @endunless
    </section>

    <section aria-labelledby="role-t"><h2 class="h2" id="role-t">Which job do you aim for?</h2>
        <form class="aims" method="POST" action="{{ route('career.role') }}">@csrf
            @foreach($roles as $r)<button class="aim {{ $r['key'] === $role['key'] ? 'is-on' : '' }}" name="role" value="{{ $r['key'] }}" @if($r['key'] === $role['key']) aria-pressed="true" type="button" @else aria-pressed="false" @endif>
                <span><b>{{ $r['title'] }}</b><em>{{ $r['percent'] }}%</em></span><small>{{ $r['description'] ?? '' }}</small></button>@endforeach
        </form></section>

    <div class="tabs-in tabs-in--l jobs__tabs" role="tablist">@foreach(['map' => 'What they ask for', 'fits' => 'Adverts you fit', 'advert' => 'You vs a job advert', 'loop' => 'The interviews'] as $k => $label)<button type="button" role="tab" id="tab-{{ $k }}" aria-controls="in-{{ $k }}" :aria-selected="String(tab === '{{ $k }}')" @click="tab = '{{ $k }}'">{{ $label }}</button>@endforeach</div>

    {{-- What they ask for --}}
    <div id="in-map" role="tabpanel" aria-labelledby="tab-map" x-show="tab === 'map'" class="two two--read">
        <div>
            <div class="chips">@foreach(['all' => 'All', 'have' => 'Proved', 'growing' => 'Growing', 'not' => 'Not yet'] as $k => $label)@if($k === 'all' || ($counts[$k] ?? 0))<button type="button" class="chip" :class="only === '{{ $k }}' && 'is-on'" @click="only = '{{ $k }}'">{{ $label }} {{ $k === 'all' ? count($ready['taught']) : $counts[$k] }}</button>@endif @endforeach</div>
            <section class="box asked">
                @foreach($ready['taught'] as $s)
                    @php $p = $s['p']; $st = $of($s); $pr = $pf($p['proof']); @endphp
                    <details x-show="only === 'all' ? {{ $s['role_frequency'] >= 0.05 ? 'true' : 'rare' }} : only === '{{ $st }}'" @if($s['role_frequency'] < 0.05) x-cloak @endif name="asked"><summary><b>{{ $s['label'] }}</b><span class="asked__b" role="img" aria-label="Asked in {{ $pf($s['role_frequency']) }} percent of adverts, {{ $pr }} percent proved"><i style="width: {{ $pf($s['role_frequency']) }}%"><u style="width: {{ $pr }}%"></u></i></span><span class="asked__n">{{ $pf($s['role_frequency']) }}%</span><span class="state {{ $states[$st][0] }}">{{ $st === 'growing' ? $pr . '% proved' : $states[$st][1] }}</span></summary>
                        <div class="asked__in">@if(!empty($s['why']))<p>{{ $s['why'] }}</p>@endif
                            @foreach(array_slice($s['quotes'] ?? [], 0, 2) as $q)<blockquote class="saying">{{ $q['text'] }}<small><a href="{{ $q['url'] }}" target="_blank" rel="noopener nofollow">{{ $q['company'] }}</a>, {{ $q['market'] }}</small></blockquote>@endforeach
                            <p class="faint small-t">{{ $p['evidence'] }}.</p>
                            @if($p['next'])<div class="chips">@foreach($p['next'] as $a)<a class="chip" href="{{ route('curriculum.activity.show', $a['id']) }}">{{ $a['title'] }}</a>@endforeach</div>@endif
                            @if(!empty($s['note']))<p class="faint small-t">{{ $s['note'] }}</p>@endif</div></details>
                @endforeach
                @if($rare = collect($ready['taught'])->where('role_frequency', '<', 0.05)->count())<button type="button" class="asked__more" x-show="only === 'all'" @click="rare = !rare" x-text="rare ? 'Show less' : '{{ $rare }} more, asked for in a few adverts only'">{{ $rare }} more</button>@endif
            </section>
            <p class="faint small-t legend-in"><i></i>how many adverts ask for it <i class="is-you"></i>your proof</p>
        </div>
        <aside>
            @if(!empty($data['insights']))<section class="box"><div class="box__head"><h2>What {{ $n }} adverts taught us</h2></div><div class="folds">@foreach($data['insights'] as $i)<details name="ins" @if($loop->first) open @endif><summary>{{ $i['title'] }}@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><p>{{ $i['text'] }}</p></details>@endforeach</div></section>@endif
            @if($ready['beyond'])<section class="box"><div class="box__head"><h2>Asked for, not on your road</h2></div><div class="folds">@foreach(array_slice($ready['beyond'], 0, 6) as $s)<details name="bey"><summary><span>{{ $s['label'] }} <small>{{ $pf($s['role_frequency']) }}%</small></span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><p>@if(!empty($s['curriculum']))Another pathway teaches it: you can add one of its chapters. @endif @if(!empty($s['beyond']))Free places to start: @foreach($s['beyond'] as $r)<a class="text-link" href="{{ $r['url'] }}" target="_blank" rel="noopener">{{ $r['title'] }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach @elseif(empty($s['curriculum'])){{ $s['why'] ?? '' }}@endif</p></details>@endforeach</div></section>@endif
            @if($info->isNotEmpty())<section class="box"><div class="box__head"><h2>Good to know</h2></div><div class="folds">@foreach($info as $s)<details name="inf"><summary><span>{{ $s['label'] }} <small>{{ $pf($s['frequency']) }}%</small></span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><p>{{ $s['why'] ?? '' }}</p></details>@endforeach</div></section>@endif
        </aside>
    </div>

    {{-- Adverts you fit --}}
    <div id="in-fits" role="tabpanel" aria-labelledby="tab-fits" x-show="tab === 'fits'" x-cloak class="fits">
        <div class="fits__h"><div class="chips"><button type="button" class="chip" :class="near === 'all' && 'is-on'" @click="near = 'all'">Everywhere</button><template x-for="p in places" :key="p.name"><button type="button" class="chip" :class="near === p.name && 'is-on'" @click="look(p.name)" x-text="`${p.name} ${p.n}`"></button></template></div>
            <label class="swap-in"><input type="checkbox" x-model="mine"><i></i><span>Only {{ $role['title'] }}</span></label></div>
        <section class="box asked">
            <template x-for="a in list.slice(0, more)" :key="a.url + a.title"><details name="fit"><summary><span class="fits__p" :class="a.percent >= 60 ? 'is-good' : ''" x-text="`${a.percent}%`"></span><span class="rows__t"><b x-text="a.title"></b><small x-text="`${a.company}, ${a.place}${a.few ? '. It names very few skills' : ''}`"></small></span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                <div class="asked__in"><p x-show="a.have.length"><b>You have proof:</b> <span x-text="a.have.join(', ')"></span></p><p x-show="a.growing.length"><b>Growing:</b> <span x-text="a.growing.join(', ')"></span></p><p x-show="a.missing.length"><b>Not yet:</b> <span x-text="a.missing.join(', ')"></span></p><p x-show="a.also.length" class="faint">They also mention: <span x-text="a.also.join(', ')"></span></p>
                    <div class="acts"><a class="b" :href="a.url" target="_blank" rel="noopener nofollow">Open the advert</a><template x-if="a.next"><a class="b" :href="`{{ route('curriculum.activity.show', '__') }}`.replace('__', a.next.id)" x-text="`Grow ${a.next.skill}`"></a></template></div></div></details></template>
            <p class="box__in muted" x-show="!list.length">No advert like this here. <button type="button" class="text-link" @click="near = 'all'; mine = false">Show all</button></p>
        </section>
        <div class="acts"><button type="button" class="b" x-show="list.length > more" @click="more += 20">Show more</button></div>
        <p class="faint small-t">Real adverts, read in {{ \Carbon\Carbon::parse($data['researched_on'])->format('F Y') }}. Some are closed by now: use them to see what such a job asks for, then look for the open ones.</p>
    </div>

    {{-- Read an advert for me --}}
    <div id="in-advert" role="tabpanel" aria-labelledby="tab-advert" x-show="tab === 'advert'" x-cloak class="two two--read">
        <div>
            @if($current)
                @php $res = $current->result; $by = collect($res['requirements'])->groupBy(fn ($r) => $r['state'] ?? 'unmeasured'); @endphp
                <section class="box">
                    <div class="advert"><div class="dial dial--l" style="--v: {{ $current->match / 100 }}" role="img" aria-label="{{ $current->match }} percent"><svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="18"/><circle class="dial__v" cx="22" cy="22" r="18"/></svg><b>{{ $current->match }}%</b></div>
                        <div><h2>{{ $current->title }}</h2><p class="muted">{{ $current->company }}{{ $current->company && !empty($res['years']) ? ', ' : '' }}{{ !empty($res['years']) ? 'asks for ' . $res['years'] . ' ' . Str::plural('year', $res['years']) . ' of work' : '' }}</p></div></div>
                    @if(in_array($res['seniority'] ?? '', ['mid', 'senior'], true) || ($res['years'] ?? 0) >= 3)<div class="note note--warn" style="margin:0 20px 16px">@include('portal.i', ['i' => 'info'])<div><p>This job is for somebody with more years. Keep it as a goal and look for the junior, graduate or intern version.</p></div></div>@endif
                    @if(!empty($res['plan']))<div class="advert__p"><b>Do these first</b><ol class="numbered">@foreach($res['plan'] as $a)<li><a class="text-link" href="{{ route('curriculum.activity.show', $a['id']) }}">{{ $a['title'] }}</a></li>@endforeach</ol></div>@endif
                    <ul class="rows">@foreach(['have', 'growing', 'missing', 'beyond', 'unmeasured'] as $k)@foreach($by[$k] ?? [] as $r)
                        <li><div class="rows__r"><span class="rows__i {{ $k === 'have' ? 'is-done' : '' }}">@include('portal.i', ['i' => $states[$k][2]])</span><span class="rows__t"><b>{{ $r['text'] }}</b><small>{{ $r['importance'] === 'must' ? 'They need it' : 'Nice to have' }}{{ $r['evidence'] ? '. ' . $r['evidence'] : '' }}@if(!empty($r['next']) && in_array($k, ['growing', 'missing'], true)). Next: <a class="text-link" href="{{ route('curriculum.activity.show', $r['next'][0]['id']) }}">{{ $r['next'][0]['title'] }}</a>@endif @if(!empty($r['beyond'])). Learn it free: @foreach($r['beyond'] as $b)<a class="text-link" href="{{ $b['url'] }}" target="_blank" rel="noopener">{{ $b['title'] }}</a>{{ $loop->last ? '' : ', ' }}@endforeach @endif</small></span><span class="state {{ $states[$k][0] }}">{{ $states[$k][1] }}</span></div></li>
                    @endforeach @endforeach</ul>
                </section>
            @endif
            <form class="box ask-for" method="POST" action="{{ route('career.advert') }}" @submit="read()">@csrf
                <h2><label for="advert">{{ $current ? 'Another advert' : 'Found a job you like?' }}</label></h2>
                <p class="muted">Paste the whole text. You see what they ask for, what you can prove already, and what to do first.</p>
                @error('advert')<p class="tells is-no">{{ $message }}</p>@enderror
                <textarea id="advert" class="field" name="advert" rows="9" minlength="200" maxlength="12000" required x-model="text" x-show="!busy" placeholder="The title, the tasks and what they ask for"></textarea>
                <p class="tells" :class="says.startsWith('This looks') ? 'is-ok' : 'is-no'" x-show="says && !busy" x-cloak x-text="says"></p>
                <div class="reading" x-show="busy" x-cloak role="status"><span aria-hidden="true">@include('landing.kick', ['id' => 'rdg', 'full' => true])</span><p x-text="['I read the advert.', 'I look for what they ask for.', 'I compare it with your approved work.', 'Almost there.'][step]"></p></div>
                <div class="acts" style="margin-top:14px"><button class="b b--main" :disabled="busy || text.trim().length < 200" x-text="busy ? 'Reading ...' : 'Compare it with my work'">Compare it with my work</button></div>
            </form>
        </div>
        <aside>@if($checks->isNotEmpty())<section class="box"><div class="box__head"><h2>Adverts you checked</h2></div><ul class="rows">@foreach($checks as $c)<li><a class="rows__r" href="{{ route('career.index', ['check' => $c->id]) }}" @if($current?->id === $c->id) aria-current="true" @endif><span class="rows__t"><b>{{ $c->title }}</b><small>{{ $c->company ? $c->company . ', ' : '' }}{{ $c->created_at->format('j M') }}</small></span><span class="rows__e"><b>{{ $c->match }}%</b></span></a></li>@endforeach</ul></section>@else
            <section class="box ask-for"><h2>Where to look</h2><p class="muted" style="margin-top:6px">LinkedIn, the pages of companies you know, and the groups of your school. Take adverts that say junior, graduate, trainee or intern.</p></section>@endif
            <p class="faint small-t">The computer only reads the advert. The number comes from your approved work, and it promises nothing.</p></aside>
    </div>

    {{-- The interviews --}}
    <div id="in-loop" role="tabpanel" aria-labelledby="tab-loop" x-show="tab === 'loop'" x-cloak class="two two--read">
        <div><ol class="box loop">@foreach($hiringLoop as $st)
            <li class="is-{{ $st['status'] }}"><span class="loop__n">@if($st['status'] === 'passed')@include('portal.i', ['i' => 'check'])@else{{ $loop->iteration }}@endif</span>
                <div><h3>{{ $st['name'] }}</h3><p>{{ $st['what_happens'] ?? '' }}</p>@if($st['evidence'])<p class="loop__e">{{ $st['evidence'] }}.</p>@endif
                    @if($st['status'] !== 'passed' && $st['how'])<p class="loop__h">{{ $st['how'] }}@if(isset($go[$st['key']])) <a class="text-link" href="{{ route($go[$st['key']][0]) }}">{{ $go[$st['key']][1] }}</a>@endif</p>@endif</div>
                <span class="state {{ $steps[$st['status']][0] }}">{{ $steps[$st['status']][1] }}</span></li>@endforeach</ol></div>
        <aside>@if(!empty($data['interview_loop']['examples']))<section class="box"><div class="box__head"><h2>How real companies do it</h2></div><div class="folds">@foreach($data['interview_loop']['examples'] as $ex)<details name="ex"><summary><span>{{ $ex['company'] }} <small>{{ $ex['role'] ?? $ex['country'] ?? '' }}</small></span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><p>{{ collect($ex['stages'])->map(fn ($s) => is_array($s) ? ($s['name'] ?? '') : $s)->filter()->implode(' → ') }}</p><p><a class="text-link" href="{{ $ex['source_url'] }}" target="_blank" rel="noopener nofollow">Where we read it</a></p></details>@endforeach</div></section>@endif</aside>
    </div>
</div>
@endsection
