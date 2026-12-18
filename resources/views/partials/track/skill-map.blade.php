{{--
    Skill map: radar + bars. With $details (the fellow's own dashboard), every skill opens when tapped, on the bar or
    on the radar: what it is, the next lesson that builds it, its practice challenges, how often job adverts ask for
    it (with a real line from one) and the lessons that already built it. Without $details (public portfolio) it is a picture.
    @param array $skills  from SkillMapService::forFellow
    @param array|null $details  from SkillMapService::details, keyed by skill
    @param \App\Support\TrackExperience $experience
--}}
@include('partials.track.styles')
@php
    $n = count($skills);
    $details = $details ?? null;
    $cx = 160; $cy = 150; $r = 105;
    $point = function (int $i, float $fraction) use ($n, $cx, $cy, $r) {
        $angle = deg2rad(-90 + $i * 360 / max(1, $n));
        return [round($cx + cos($angle) * $r * $fraction, 1), round($cy + sin($angle) * $r * $fraction, 1)];
    };
    $polygon = collect($skills)->map(fn ($s, $i) => implode(',', $point($i, max(0.03, $s['percent'] / 100))))->implode(' ');
    $next = collect($skills)->filter(fn ($s) => $s['total'] > 0 && $s['percent'] < 100)->sortBy('percent')->first();
    $id = 'sk-' . substr(md5(json_encode(array_column($skills, 'key'))), 0, 6);
@endphp
@if($n >= 3)
<style>
    .sk-row { width: 100%; text-align: left; border-radius: 12px; padding: 8px 10px; margin: 0 -10px; transition: background .15s; }
    .sk-row:hover, .sk-row:focus-visible { background: rgba(148, 163, 184, 0.08); outline: none; }
    .sk-row.is-open { background: color-mix(in srgb, var(--color-primary-500) 12%, transparent); }
    .sk-chev { transition: transform .2s; display: inline-block; }
    .is-open .sk-chev { transform: rotate(90deg); }
    .sk-panel { border-left: 2px solid color-mix(in srgb, var(--color-primary-500) 55%, transparent); margin: 6px 0 10px 4px; padding: 4px 0 4px 14px; }
    .sk-axis { cursor: pointer; }
    .sk-axis:focus-visible { outline: none; }
    .sk-axis:focus-visible text, .sk-axis.is-open text { fill: #fff; font-weight: 600; }
    .tx-skill-bar > span { transition: width .9s cubic-bezier(.2,.7,.2,1); }
    .sk-quote { border-radius: 10px; padding: 10px 12px; background: rgba(15, 20, 29, 0.6); border: 1px solid rgba(148, 163, 184, 0.14); }
</style>
<div class="card p-6" @if($details) x-data="{ open: null, grown: false, pick(k) { this.open = this.open === k ? null : k; if (this.open) this.$nextTick(() => document.getElementById('{{ $id }}-' + k)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' })); } }"
     x-init="setTimeout(() => grown = true, 150)" @endif>
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <div>
            <h3 class="text-white font-semibold text-lg">{{ $heading ?? 'My ' . $experience->role() . ' skills' }}</h3>
            <p class="text-dark-400 text-sm">{{ $subheading ?? ($details ? 'Tap a skill to see how to grow it and why employers want it.' : 'Each skill fills up as your work on it is approved.') }}</p>
        </div>
        @if($next && empty($heading))
            @if($details)
                <button type="button" class="tx-chip hover:brightness-125" @click="pick(@js($next['key']))">Next to grow: {{ $next['label'] }} →</button>
            @else
                <span class="tx-chip">Next to grow: {{ $next['label'] }}</span>
            @endif
        @endif
    </div>
    <div class="grid md:grid-cols-2 gap-6 items-start">
        <svg viewBox="-60 -5 440 310" class="tx-radar w-full md:sticky md:top-20" role="img" aria-label="Skill map: {{ collect($skills)->map(fn ($s) => $s['label'] . ' ' . $s['percent'] . '%')->implode(', ') }}">
            @foreach([0.25, 0.5, 0.75, 1] as $ring)
                <polygon points="{{ collect(range(0, $n - 1))->map(fn ($i) => implode(',', $point($i, $ring)))->implode(' ') }}"
                         fill="none" stroke="rgba(148,163,184,{{ $ring == 1 ? '0.35' : '0.15' }})" stroke-width="1"/>
            @endforeach
            @foreach($skills as $i => $s)
                @php [$x, $y] = $point($i, 1); [$lx, $ly] = $point($i, 1.2); @endphp
                <line x1="{{ $cx }}" y1="{{ $cy }}" x2="{{ $x }}" y2="{{ $y }}" stroke="rgba(148,163,184,0.15)"
                      @if($details) :stroke="open === @js($s['key']) ? 'var(--color-primary-400)' : 'rgba(148,163,184,0.15)'" @endif/>
                @if($details)
                    <g class="sk-axis" :class="open === @js($s['key']) ? 'is-open' : ''" role="button" tabindex="0" aria-label="{{ $s['label'] }}: {{ $s['percent'] }}%. Show details"
                       @click="pick(@js($s['key']))" @keydown.enter.prevent="pick(@js($s['key']))" @keydown.space.prevent="pick(@js($s['key']))">
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="16" fill="transparent"/>
                        <text x="{{ $lx }}" y="{{ $ly }}" text-anchor="{{ $lx < $cx - 5 ? 'end' : ($lx > $cx + 5 ? 'start' : 'middle') }}" dominant-baseline="middle">{{ $s['label'] }}</text>
                    </g>
                @else
                    <text x="{{ $lx }}" y="{{ $ly }}" text-anchor="{{ $lx < $cx - 5 ? 'end' : ($lx > $cx + 5 ? 'start' : 'middle') }}" dominant-baseline="middle">{{ $s['label'] }}</text>
                @endif
            @endforeach
            <polygon points="{{ $polygon }}" fill="var(--color-primary-500)" fill-opacity="0.28" stroke="var(--color-primary-400)" stroke-width="2" stroke-linejoin="round"/>
            @foreach($skills as $i => $s)
                @php [$x, $y] = $point($i, max(0.03, $s['percent'] / 100)); @endphp
                <circle cx="{{ $x }}" cy="{{ $y }}" r="3.5" fill="var(--color-primary-300)" @if($details) :r="open === @js($s['key']) ? 6.5 : 3.5" style="pointer-events: none" @endif/>
            @endforeach
        </svg>
        <div class="space-y-1">
            @foreach($skills as $s)
                @php $d = $details[$s['key']] ?? null; @endphp
                @if($details)
                    <div id="{{ $id }}-{{ $s['key'] }}">
                        <button type="button" class="sk-row" :class="open === @js($s['key']) ? 'is-open' : ''" @click="pick(@js($s['key']))"
                                :aria-expanded="open === @js($s['key'])" aria-controls="{{ $id }}-{{ $s['key'] }}-panel">
                            <span class="flex items-center justify-between text-sm mb-1 gap-2">
                                <span class="text-dark-200"><span class="sk-chev text-dark-500" aria-hidden="true">›</span> {{ $s['label'] }}</span>
                                <span class="text-dark-400 whitespace-nowrap">{{ $s['percent'] }}% · {{ $s['completed'] }}/{{ $s['total'] }}</span>
                            </span>
                            <span class="tx-skill-bar block"><span :style="'width: ' + (grown ? {{ $s['percent'] }} : 0) + '%'" style="width: {{ $s['percent'] }}%"></span></span>
                        </button>
                        <div id="{{ $id }}-{{ $s['key'] }}-panel" class="sk-panel text-sm space-y-3" x-show="open === @js($s['key'])" x-cloak
                             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                            @if($s['description'])<p class="text-dark-300">{{ $s['description'] }}</p>@endif

                            @if($d['next'] ?? null)
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-dark-500 text-xs uppercase tracking-wider">Next lesson for it</p>
                                        <p class="text-white">{{ $d['next']['title'] }}</p>
                                        @unless($d['next']['open'])<p class="text-dark-400 text-xs">🔒 Opens with {{ $d['next']['chapter'] }}</p>@endunless
                                    </div>
                                    @if($d['next']['open'])<a href="{{ $d['next']['url'] }}" class="btn btn-primary btn-sm self-start sm:self-auto whitespace-nowrap">Open lesson</a>@endif
                                </div>
                            @elseif($s['total'] > 0 && $s['completed'] >= $s['total'])
                                <p class="text-green-400">✓ Every lesson for this skill on your road is done.</p>
                            @endif

                            @if($d['practice'] ?? null)
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-dark-200">💻 {{ $d['practice']['solved'] }} of {{ $d['practice']['total'] }} practice {{ Str::plural('challenge', $d['practice']['total']) }} solved</p>
                                    <a href="{{ $d['practice']['url'] }}" class="text-primary-400 hover:text-primary-300 whitespace-nowrap">{{ $d['practice']['solved'] < $d['practice']['total'] ? 'Practise it →' : 'See them →' }}</a>
                                </div>
                            @endif

                            @if($d['market'] ?? null)
                                <div>
                                    <p class="text-dark-200">📈 <span class="text-white font-semibold">{{ $d['market']['count'] }} of {{ $d['market']['of'] }}</span> junior adverts we read asked for {{ Str::lower($d['market']['label']) === Str::lower($s['label']) ? 'it' : $d['market']['label'] }}.</p>
                                    @if($d['market']['quote'])
                                        <blockquote class="sk-quote mt-2">
                                            <p class="text-dark-200 italic">"{{ Str::limit($d['market']['quote']['text'], 220) }}"</p>
                                            @if($d['market']['quote']['company'])<p class="text-dark-500 text-xs mt-1">From a real advert · {{ $d['market']['quote']['company'] }}{{ $d['market']['quote']['market'] ? ' · ' . $d['market']['quote']['market'] : '' }}</p>@endif
                                        </blockquote>
                                    @endif
                                </div>
                            @endif

                            @if(!empty($d['built']))
                                <div>
                                    <p class="text-dark-500 text-xs uppercase tracking-wider">Built it so far</p>
                                    <ul class="mt-1 space-y-1">
                                        @foreach($d['built'] as $b)
                                            <li><a href="{{ $b['url'] }}" class="text-dark-200 hover:text-white">✓ {{ $b['title'] }}</a>@if($b['when'])<span class="text-dark-500 text-xs"> · {{ $b['when'] }}</span>@endif</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @elseif($s['total'] > 0)
                                <p class="text-dark-400">Nothing approved for it yet. The first approved lesson fills the bar.</p>
                            @endif
                        </div>
                    </div>
                @else
                    <div title="{{ $s['description'] }}" class="py-1.5">
                        <div class="flex items-center justify-between text-sm mb-1">
                            <span class="text-dark-200">{{ $s['label'] }}</span>
                            <span class="text-dark-400">{{ $s['percent'] }}% · {{ $s['completed'] }}/{{ $s['total'] }}</span>
                        </div>
                        <div class="tx-skill-bar"><span style="width: {{ $s['percent'] }}%"></span></div>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
</div>
@endif
