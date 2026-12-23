{{--
    The desk of the Practice Lab, inside a component from resources/js/portal/practice.js.
    @param array $desk  App\Support\PracticeDesk: tabs, info (tables), about, cfg
    @param bool $checks the desk itself is checked (SQL, Python and JavaScript challenges)
--}}
@php
    $checks = $checks ?? false;
    $tabs = $desk['tabs'];
    $alone = count($tabs) === 1 ? array_key_first($tabs) : null;
    $title = ['terminal' => 'Lab terminal', 'iam' => 'IAM simulator', 'sql' => $desk['about']['title'] ?? 'Your query', 'python' => 'Your Python code', 'javascript' => 'Your JavaScript code'];
@endphp
<section class="box desk">
    <div class="box__head desk__head">
        @if($alone)<h2>{{ $title[$alone] }}</h2>@else<div class="tabs-in" role="tablist">
            @foreach($tabs as $k => $name)<button type="button" role="tab" :aria-selected="tab === '{{ $k }}' ? 'true' : 'false'" @click="tab = '{{ $k }}'">{{ $k === 'python' && ($desk['cfg']['pandas'] ?? false) ? 'Python (pandas)' : $name }}</button>@endforeach
        </div>@endif
        <button type="button" class="text-link end" x-show="changed" x-cloak @click="fresh()">Start again</button>
    </div>
    <div class="desk__in">
        @foreach(['terminal' => 'A practice machine in your browser: no command reaches a real server. What you do here stays until you reset it.', 'iam' => 'It follows the rules AWS uses. No real account is touched.'] as $k => $says)
            @isset($tabs[$k])<div x-show="tab === '{{ $k }}'" @if($desk['cfg']['tab'] !== $k) x-cloak @endif><div x-ref="{{ $k }}"><div x-ignore></div></div><p class="faint desk__s">{{ $says }}</p></div>@endisset
        @endforeach

        @foreach(array_intersect_key($tabs, ['sql' => 1, 'python' => 1, 'javascript' => 1]) as $k => $name)
            <div x-show="tab === '{{ $k }}'" @if($desk['cfg']['tab'] !== $k) x-cloak @endif>
                @if($k === 'sql' && $desk['info'])
                    @if(!empty($desk['about']['note']))<p class="muted desk__s">{{ $desk['about']['note'] }}</p>@endif
                    <div class="tabl">
                        @foreach($desk['info'] as $t)
                            <details @if($loop->first && count($desk['info']) === 1) open @endif>
                                <summary><code>{{ $t['name'] }}</code>@if($t['rows'])<small>{{ number_format($t['rows']) }} rows</small>@endif @if($t['description'])<span>{{ $t['description'] }}</span>@endif @include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary>
                                <ul>@foreach($t['columns'] as $c)<li><button type="button" @click="put({{ Js::from($c['name']) }})"><code>{{ $c['name'] }}</code></button>@if($c['description'])<span>{{ $c['description'] }}</span>@elseif($c['type'])<span>{{ Str::lower($c['type']) }}</span>@endif</li>@endforeach</ul>
                            </details>
                        @endforeach
                    </div>
                @elseif($k !== 'sql' && !$checks && !empty($desk['cfg']['files']))
                    <p class="muted desk__s">Files: @foreach(array_keys($desk['cfg']['files']) as $f)<code>{{ $f }}</code>{{ $loop->last ? '' : ', ' }}@endforeach</p>
                @elseif($k !== 'sql' && $checks)
                    <p class="muted desk__s">Put your result in a variable called <code>answer</code>. {{ $k === 'python' ? 'print()' : 'console.log()' }} shows you what happens on the way.</p>
                @endif
                <textarea class="sb-editor desk__e" x-ref="edit_{{ $k }}" x-model="code.{{ $k }}" spellcheck="false" autocapitalize="off" autocomplete="off" aria-label="{{ $title[$k] }}" @keydown.tab.prevent="indent($event)" @keydown.ctrl.enter.prevent="run()" @keydown.meta.enter.prevent="run()"></textarea>
            </div>
        @endforeach

        @if(array_intersect_key($tabs, ['sql' => 1, 'python' => 1, 'javascript' => 1]))
            <div x-show="!['terminal', 'iam'].includes(tab)" @if(in_array($desk['cfg']['tab'], ['terminal', 'iam'], true)) x-cloak @endif>
                <div class="desk__b">
                    <button type="button" class="b {{ $checks ? '' : 'b--main' }}" :disabled="busy" @click="run()">Run</button>
                    @if($checks)<button type="button" class="b b--main" :disabled="busy" @click="check()">Check my answer</button>@endif
                    <span class="faint" x-show="busy" x-cloak x-text="status || 'One moment'"></span>
                    <span class="faint only-wide" x-show="!busy">Ctrl + Enter runs it</span>
                </div>
                <div class="desk__o" aria-live="polite">
                    <template x-if="error"><div><div class="sb-out is-bad" x-text="error"></div><button type="button" class="text-link" @click="explain()">What does this error mean? Ask {{ $mentor['short'] ?? 'your mentor' }}</button></div></template>
                    <template x-if="out && out.text"><div class="sb-out" x-text="out.text"></div></template>
                    <template x-if="out && out.value"><div class="sb-out"><span class="faint">answer = </span><span x-text="out.value"></span></div></template>
                    <template x-if="out && out.columns && out.columns.length"><div>
                        <div class="desk__t"><table class="sb-table"><thead><tr><template x-for="(c, i) in out.columns" :key="i"><th x-text="c"></th></template></tr></thead>
                            <tbody><template x-for="(r, i) in out.rows" :key="i"><tr><template x-for="(v, j) in r" :key="j"><td :class="v === null && 'faint'" x-text="v === null ? 'NULL' : v"></td></template></tr></template></tbody></table></div>
                        <p class="faint desk__s" x-text="`${out.total} ${out.total === 1 ? 'row' : 'rows'}${out.total > out.rows.length ? `, the first ${out.rows.length} are shown` : ''}`"></p>
                    </div></template>
                    <p class="tells" x-show="note" x-cloak>@include('portal.i', ['i' => 'info'])<span x-text="note"></span></p>
                </div>
            </div>
        @endif
    </div>
</section>

@once
@push('scripts')
<script src="{{ asset('course-files/practice/practice-lab.js') }}?v=2"></script>
@if($desk['cfg']['terminal'] ?? null)<script src="{{ asset('js/iks-terminal.js') }}?v=1"></script>@endif
@if($desk['cfg']['iam'] ?? null)<script src="{{ asset('js/iks-iam.js') }}?v=1"></script>@endif
@endpush
@endonce
