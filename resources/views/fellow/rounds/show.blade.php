@extends('layouts.app')

@section('title', $round->title)

@section('content')
@include('partials.track.styles')
@php
    $tz = \App\Models\KickstartRound::TIMEZONE;
    $countTo = $state === 'upcoming' ? $round->starts_at : ($state === 'live' ? $round->endsAt() : null);
    $showProblems = $problems->isNotEmpty() && ($ranked || $practiceMode);
    $cell = fn ($c) => match ($c['state'] ?? 'none') {
        'correct' => '<span class="text-green-400">✓</span>',
        'wrong' => '<span class="text-red-400">✗' . (!empty($c['misses']) ? '<sup>' . $c['misses'] . '</sup>' : '') . '</span>',
        'pending' => '<span class="text-amber-300" title="Judged when the round ends">?</span>',
        default => '<span class="text-dark-600">–</span>',
    };
@endphp
<style>
    .kr-card { border-radius: 16px; padding: 20px; background: rgba(15, 20, 29, 0.6); border: 1px solid rgba(148, 163, 184, 0.15); }
    .kr-tab { padding: 8px 14px; border-radius: 10px; font-size: 14px; color: rgb(148 163 184); border: 1px solid transparent; white-space: nowrap; }
    .kr-tab.on { color: #fff; background: color-mix(in srgb, var(--color-primary-500) 22%, transparent); border-color: color-mix(in srgb, var(--color-primary-500) 50%, transparent); }
    .kr-pre { background: #0b0f16; border: 1px solid rgba(148, 163, 184, 0.15); border-radius: 10px; padding: 12px; font-size: 13px; color: #e2e8f0; overflow-x: auto; max-height: 260px; }
    .kr-set { border-radius: 12px; padding: 16px; background: rgba(11, 15, 22, 0.7); border: 1px solid rgba(148, 163, 184, 0.15); }
    .kr-timer { font-variant-numeric: tabular-nums; font-size: 28px; font-weight: 700; color: #fff; }
    .kr-board td, .kr-board th { padding: 8px 10px; text-align: center; white-space: nowrap; }
    .kr-board td:nth-child(2), .kr-board th:nth-child(2) { text-align: left; }
    .kr-statement h3 { color: #fff; font-weight: 600; font-size: 1rem; margin-top: 1.1rem; }
    .kr-statement pre { background: #0b0f16; border: 1px solid rgba(148, 163, 184, 0.15); border-radius: 10px; padding: 12px; overflow-x: auto; font-size: 13px; }
</style>

<div class="max-w-6xl mx-auto space-y-6" x-data="{ tab: (location.hash || '#problem-{{ $problems->first()?->letter ?? 'board' }}').slice(1) }" @hashchange.window="if (location.hash) tab = location.hash.slice(1)">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <a href="{{ route('rounds.index') }}" class="text-dark-400 text-sm hover:text-white">← Kickstart Rounds</a>
            <a href="{{ route('rounds.guide') }}" class="text-primary-400 text-sm hover:underline ml-3">📘 Guide</a>
            <h1 class="text-2xl font-bold text-white mt-1">🏁 {{ $round->title }}</h1>
            <p class="text-dark-400 text-sm mt-1">{{ $round->track->name }} · @if($round->is_warmup) practice, never ranked @else {{ $round->localStart()->format('l j F Y, H:i') }}–{{ $round->endsAt()->timezone($tz)->format('H:i') }} WAT @endif
                · <span class="{{ $state === 'live' ? 'text-red-400 font-semibold' : '' }}">{{ $round->stateLabel() }}</span></p>
        </div>
        @if($countTo)
            <div class="text-right" x-data="{ left: {{ max(0, (int) now()->diffInSeconds($countTo, false)) }} }" x-init="setInterval(() => { if (left > 0) left--; else if ({{ $state === 'upcoming' ? 'true' : 'false' }}) location.reload(); }, 1000)">
                <p class="text-dark-400 text-xs">{{ $state === 'upcoming' ? 'Starts in' : 'Time left' }}</p>
                <p class="kr-timer" x-text="(left >= 86400 ? Math.floor(left/86400) + 'd ' : '') + String(Math.floor(left%86400/3600)).padStart(2,'0') + ':' + String(Math.floor(left%3600/60)).padStart(2,'0') + ':' + String(left%60).padStart(2,'0')"></p>
            </div>
        @endif
    </div>

    @if($round->intro && !$showProblems)
        <div class="kr-card lesson-md kr-statement">{{ \App\Support\LessonMarkdown::render($round->intro) }}</div>
    @endif

    {{-- Registration --}}
    @if(!$ranked && in_array($state, ['upcoming', 'live'], true))
        <form method="POST" action="{{ route('rounds.register', $round) }}" class="kr-card space-y-4">
            @csrf
            <h2 class="text-white font-semibold text-lg">Register</h2>
            <div>
                <p class="form-label">Division</p>
                <div class="grid sm:grid-cols-2 gap-3">
                    <label class="kr-set flex gap-3 items-start {{ in_array('rookie', $divisions, true) ? 'cursor-pointer' : 'opacity-50' }}">
                        <input type="radio" name="division" value="rookie" {{ in_array('rookie', $divisions, true) ? 'checked' : 'disabled' }} class="mt-1">
                        <span><span class="text-white font-medium">Rookie</span><br><span class="text-dark-400 text-sm">Up to chapter {{ $round->rookie_max_chapter }}. Same problems, ranked only against other rookies.
                            @if(!in_array('rookie', $divisions, true)) You are on chapter {{ $chapter }}, so Open is your division. @endif</span></span>
                    </label>
                    <label class="kr-set flex gap-3 items-start cursor-pointer">
                        <input type="radio" name="division" value="open" {{ in_array('rookie', $divisions, true) ? '' : 'checked' }} class="mt-1">
                        <span><span class="text-white font-medium">Open</span><br><span class="text-dark-400 text-sm">Everyone. Pick it if you want the full challenge.</span></span>
                    </label>
                </div>
            </div>
            <label class="flex gap-3 items-start text-sm text-dark-300">
                <input type="checkbox" name="pledge" value="1" class="mt-1" required>
                <span><span class="text-white">My pledge:</span> I write my own code. I use no AI tools during the round (no ChatGPT, Copilot, Gemini or the AI mentor). I don't share code, inputs or answers with anyone until the round ends.
                    I upload the code I actually ran. I understand my code is compared with everyone's and that I may be asked to explain my solution.</span>
            </label>
            @error('pledge')<p class="text-red-400 text-sm">{{ $message }}</p>@enderror
            <button class="btn btn-primary">Register for {{ $round->title }}</button>
        </form>
    @elseif($ranked && $state === 'upcoming')
        <div class="kr-card">
            <p class="text-white font-semibold">✓ You're registered in the {{ $entry->divisionLabel() }} division.</p>
            <p class="text-dark-300 text-sm mt-2">The problems appear here at {{ $round->localStart()->format('H:i') }} WAT. Before then: set up your editor and a terminal, check you can read a file and print to a file
                in your language (or load a CSV in pandas/SQL for Data Science), and practise on a past round if there is one.</p>
        </div>
    @endif

    {{-- Result after the round --}}
    @if($practiceMode && $myRow)
        <div class="kr-card flex flex-wrap items-center gap-6">
            <div><p class="text-dark-400 text-xs">Your score</p><p class="text-2xl font-bold text-white">{{ $myRow['score'] }} pts</p></div>
            <div><p class="text-dark-400 text-xs">{{ $entry->divisionLabel() }} rank</p><p class="text-2xl font-bold text-white">{{ $myRow['division_rank'] ? '#' . $myRow['division_rank'] : '–' }}</p></div>
            <div><p class="text-dark-400 text-xs">Time + penalty</p><p class="text-2xl font-bold text-white">{{ \App\Services\KickstartService::clock($myRow['penalty']) }}</p></div>
            <div class="text-sm text-dark-300 flex-1 min-w-[200px]">
                @if($entry->verified_at) <span class="badge badge-success">✓ Verified</span> The team confirmed you explained your solutions.
                @elseif($myRow['division_rank'] && $myRow['division_rank'] <= 3) Top 3: the team will invite you to explain your solutions in a short interview to get verified.
                @else Solutions are below each problem. Try again in practice mode: it doesn't change the ranking. @endif
            </div>
        </div>
    @endif

    @if($showProblems)
        <div class="flex gap-2 overflow-x-auto">
            @foreach($problems as $p)
                <button type="button" class="kr-tab" :class="tab === 'problem-{{ $p->letter }}' && 'on'" @click="tab = 'problem-{{ $p->letter }}'; history.replaceState(null, '', '#problem-{{ $p->letter }}')">
                    {{ $p->letter }}. {{ $p->title }}
                    @php $solvedAll = $p->testSets->filter(fn ($s) => !$s->isLarge())->every(fn ($s) => $rankedStates[$s->id]['solved'] ?? false); @endphp
                    @if($ranked && $solvedAll && !$practiceMode) <span class="text-green-400">✓</span> @endif
                </button>
            @endforeach
@unless($round->is_warmup)
                        <button type="button" class="kr-tab" :class="tab === 'board' && 'on'" @click="tab = 'board'; history.replaceState(null, '', '#board')">🏆 Scoreboard</button>
            @endunless
        </div>

        @if($round->is_warmup)
            <div class="kr-card text-sm text-dark-300">🧪 <strong class="text-white">Warm-up.</strong> Nothing here is ranked: take your time and try the whole flow, exactly like in a real round.
                Write your code against the sample → <strong class="text-white">download</strong> an input (a short timer starts) → <strong class="text-white">run</strong> your code on it → <strong class="text-white">upload</strong> your output and your code.
                Stuck? The solution is under the problem. <a href="{{ route('rounds.guide') }}" class="text-primary-400 hover:underline">Read the guide</a>.</div>
        @elseif($practiceMode)
            <p class="text-dark-400 text-sm">🧪 Practice mode: the round is over. Downloads and uploads here don't change the ranking, and small inputs show their verdict straight away.</p>
        @endif

        @foreach($problems as $p)
            <div x-show="tab === 'problem-{{ $p->letter }}'" x-cloak class="grid lg:grid-cols-5 gap-6">
                <div class="lg:col-span-3 kr-card space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-xl font-bold text-white">{{ $p->letter }}. {{ $p->title }}</h2>
                        <span class="text-dark-400 text-sm">{{ $p->testSets->map(fn ($s) => $s->label() . ' ' . $s->points)->implode(' · ') }} pts</span>
                    </div>
                    <div class="lesson-md kr-statement">{{ \App\Support\LessonMarkdown::render($p->statement) }}</div>
                    @if($p->sample_input !== null)
                        <div class="grid md:grid-cols-2 gap-3">
                            <div>
                                <div class="flex items-center justify-between"><p class="form-label">Sample input</p>
                                    <a href="{{ route('rounds.sample', [$round, $p]) }}" class="text-xs text-primary-400 hover:underline">Download</a></div>
                                <pre class="kr-pre">{{ \Illuminate\Support\Str::limit($p->sample_input, 4000) }}</pre>
                            </div>
                            <div><p class="form-label">Sample output</p><pre class="kr-pre">{{ $p->sample_output }}</pre></div>
                        </div>
                    @endif
                    @if($practiceMode && ($p->analysis || $p->solution))
                        <details class="kr-set">
                            <summary class="cursor-pointer text-white font-semibold">💡 Solution and analysis</summary>
                            @if($p->analysis)<div class="lesson-md kr-statement mt-3">{{ \App\Support\LessonMarkdown::render($p->analysis) }}</div>@endif
                            @if($p->solution)
                                <p class="form-label mt-4">Full reference solution ({{ $p->solution_file }}){{ $p->solutionCommand() ? ' · run: ' . $p->solutionCommand() : '' }}</p>
                                <pre class="kr-pre">{{ $p->solution }}</pre>
                            @endif
                        </details>
                    @endif
                </div>

                <div class="lg:col-span-2 space-y-4">
                    @foreach($p->testSets as $set)
                        @php
                            $st = $states[$set->id] ?? null;
                            $rs = $rankedStates[$set->id] ?? null;
                            $small = $p->testSets->firstWhere('kind', 'small');
                            $unlocked = !$set->isLarge() || ($states[$small?->id]['solved'] ?? false) || ($rankedStates[$small?->id]['solved'] ?? false);
                            $open = $st['open'] ?? null;
                            $openCfg = $open && now()->lte($open->deadline_at->copy()->addSeconds(\App\Models\KickstartAttempt::GRACE_SECONDS))
                                ? ['deadline' => $open->deadline_at->toIso8601String(), 'downloadUrl' => route('rounds.download', $open), 'submitUrl' => route('rounds.submit', $open), 'uploaded' => (bool) $open->submitted_at]
                                : null;
                            $hiddenLarge = $set->isLarge() && !$practiceMode;
                            $usedLarge = $hiddenLarge && $st && !$openCfg;
                        @endphp
                        <div class="kr-set" x-data="krSet({ startUrl: @js(route('rounds.start', [$round, $set])), minutes: {{ $set->minutes }}, open: @js($openCfg) })">
                            <div class="flex items-center justify-between">
                                <p class="text-white font-semibold">{{ $set->label() }} input · {{ $set->points }} pts</p>
                                <span class="text-dark-400 text-xs">{{ $set->minutes }}-minute timer</span>
                            </div>

                            @if($practiceMode && $rs)
                                <p class="text-xs mt-1 {{ $rs['solved'] ? 'text-green-400' : 'text-dark-400' }}">In the round: {{ $rs['solved'] ? '✓ solved' : '✗ not solved' }}</p>
                            @endif

                            @if(($practiceMode || !$set->isLarge()) && ($st['solved'] ?? false))
                                <p class="text-green-400 mt-3 font-medium">✓ Solved{{ $practiceMode ? ' (practice)' : ': +' . $set->points . ' points' }}</p>
                            @elseif(!$unlocked)
                                <p class="text-dark-400 text-sm mt-3">🔒 Solve the small input first: it unlocks this one.</p>
                            @elseif($usedLarge)
                                <p class="text-sm mt-3 {{ $st['last']->submitted_at ? 'text-amber-300' : 'text-dark-400' }}">
                                    {{ $st['last']->submitted_at ? '⏳ Submitted. Large inputs are judged when the round ends.' : 'Your large input timer ran out without an upload.' }}</p>
                            @else
                                @if(($st['wrong'] ?? 0) > 0)
                                    <p class="text-red-300 text-xs mt-1">{{ $st['wrong'] }} wrong {{ \Illuminate\Support\Str::plural('try', $st['wrong']) }}{{ $practiceMode ? '' : ' (+' . $st['wrong'] * 4 . ' penalty minutes if you solve it)' }}</p>
                                @endif
                                <template x-if="!open">
                                    <div class="mt-3">
                                        <button type="button" class="btn btn-primary w-full" @click="start()" :disabled="busy">⬇ Download {{ strtolower($set->label()) }} input</button>
                                        <p class="text-dark-400 text-xs mt-2">{{ $set->isLarge() && !$practiceMode ? 'One large input only. ' : '' }}Have your code ready first: the timer starts when you download.</p>
                                        <details class="mt-2 text-xs text-dark-400"><summary class="cursor-pointer text-primary-400">What happens when I download?</summary>
                                            <ol class="list-decimal ml-4 mt-1 space-y-1">
                                                <li>You get your own {{ strtolower($set->label()) }} input (a .{{ $p->input_extension }} file) and a {{ $set->minutes }}-minute timer starts.</li>
                                                <li>Run your code on it at once, e.g. <code>{{ $p->input_extension === 'csv' ? 'pd.read_csv(\'the-file.csv\')' : 'node solution.js the-file.txt > output.txt' }}</code>.</li>
                                                <li>Upload the output and the code you ran, here, before the timer ends.</li>
                                                <li>{{ $set->isLarge() ? ($practiceMode ? 'The verdict comes at once.' : 'Large inputs are judged when the round ends: test your code on edge cases first.') : 'The verdict comes at once. Wrong? Fix your code and download a new input.' }}</li>
                                            </ol></details>
                                    </div>
                                </template>
                                <template x-if="open">
                                    <div class="mt-3 space-y-3">
                                        <div class="flex items-center justify-between">
                                            <div><p class="text-dark-400 text-xs">Time left</p><p class="kr-timer" :class="left < 60 && 'text-red-400'" x-text="clock"></p></div>
                                            <a :href="open.downloadUrl" class="text-sm text-primary-400 hover:underline">Download again</a>
                                        </div>
                                        <p x-show="open.uploaded" class="text-amber-300 text-sm">⏳ Uploaded. You can upload again until the timer ends: the last upload counts.</p>
                                        <form method="POST" :action="open.submitUrl" enctype="multipart/form-data" class="space-y-3" x-show="left > 0 || graceLeft()">
                                            @csrf
                                            <div>
                                                <label class="form-label">Your output file</label>
                                                <input type="file" name="output_file" class="form-input text-sm">
                                                <details class="mt-1"><summary class="text-xs text-dark-400 cursor-pointer">…or paste the output</summary>
                                                    <textarea name="output_text" rows="4" class="form-input mt-1 font-mono text-xs" placeholder="Case #1: ..."></textarea></details>
                                            </div>
                                            <div>
                                                <label class="form-label">The code you ran (required)</label>
                                                <input type="file" name="source" required class="form-input text-sm">
                                            </div>
                                            <p class="text-dark-500 text-xs">Upload the <strong class="text-dark-300">output</strong> your code printed for <em>this</em> input (not the input itself), and the {{ $p->input_extension === 'csv' ? 'notebook or script' : 'code file' }} you ran.</p>
                                            <button class="btn btn-primary w-full">Submit</button>
                                        </form>
                                        <p x-show="left <= 0 && !graceLeft()" class="text-red-300 text-sm">Time is up for this input. Reload the page to download a new one.</p>
                                    </div>
                                </template>
                                <p x-show="error" x-text="error" class="text-red-400 text-sm mt-2"></p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        @unless($round->is_warmup)
        <div x-show="tab === 'board'" x-cloak class="kr-card" x-data="{ div: 'all' }">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-white font-semibold text-lg">🏆 Scoreboard</h2>
                <div class="flex gap-2">
                    @foreach(['all' => 'All', 'rookie' => 'Rookie', 'open' => 'Open'] as $k => $label)
                        <button type="button" class="kr-tab" :class="div === '{{ $k }}' && 'on'" @click="div = '{{ $k }}'">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            @if(!$practiceMode)<p class="text-dark-400 text-xs mt-2">Large inputs show “?” until the round ends: they are judged then and may move people up.</p>@endif
            <div class="overflow-x-auto mt-4">
                <table class="kr-board w-full text-sm text-dark-300">
                    <thead class="text-dark-400 text-xs uppercase">
                        <tr><th>#</th><th>Fellow</th><th>Score</th><th>Time</th>
                            @foreach($problems as $p)<th>{{ $p->letter }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        @forelse($standings->where('disqualified', false) as $r)
                            <tr x-show="div === 'all' || div === '{{ $r['division'] }}'" class="border-t border-dark-800 {{ $entry && $r['entry']->id === $entry->id ? 'bg-primary-500/10' : '' }}">
                                <td class="text-white font-semibold"><span x-text="div === 'all' ? {{ $r['rank'] }} : {{ $r['division_rank'] }}"></span></td>
                                <td><span class="text-white">{{ $r['name'] }}</span> <span class="text-dark-500 text-xs">{{ $r['division'] === 'rookie' ? 'Rookie' : 'Open' }}</span>
                                    @if($r['entry']->verified_at)<span class="text-green-400 text-xs" title="Verified">✓</span>@endif</td>
                                <td class="text-white font-semibold">{{ $r['score'] }}</td>
                                <td>{{ $r['score'] ? \App\Services\KickstartService::clock($r['penalty']) : '–' }}</td>
                                @foreach($problems as $p)
                                    <td>@foreach($p->testSets as $s){!! $cell($r['cells'][$s->id] ?? []) !!}@if(!$loop->last)<span class="text-dark-600 mx-0.5">/</span>@endif @endforeach</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ 4 + $problems->count() }}" class="text-dark-400 py-6">Nobody has scored yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="text-dark-500 text-xs mt-3">Each cell: small / large. ✓ solved · ✗ wrong (small: number of wrong tries) · ? waiting for the end. Time = when the last point was scored + 4 minutes per wrong small try.</p>
        </div>
        @endunless
    @elseif($state === 'live' && !$ranked)
        <p class="text-dark-400 text-sm">Register above to see the problems.</p>
    @endif
</div>

<script>
    function krSet(cfg) {
        return {
            ...cfg, busy: false, error: '', left: 0, timer: null,
            init() { if (this.open) this.tick(); },
            tick() {
                clearInterval(this.timer);
                const update = () => { this.left = Math.max(0, Math.round((new Date(this.open.deadline) - Date.now()) / 1000)); };
                update();
                this.timer = setInterval(update, 1000);
            },
            graceLeft() { return this.open && (new Date(this.open.deadline) - Date.now()) > -10000; },
            get clock() { return Math.floor(this.left / 60) + ':' + String(this.left % 60).padStart(2, '0'); },
            async start() {
                if (!confirm('Download your input now? Your ' + this.minutes + '-minute timer starts straight away.')) return;
                this.busy = true; this.error = '';
                try {
                    const r = await fetch(this.startUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                    const j = await r.json().catch(() => ({}));
                    if (!r.ok) { this.error = j.message || 'Could not start. Reload the page and try again.'; return; }
                    this.open = { deadline: j.deadline, downloadUrl: j.download_url, submitUrl: j.submit_url, uploaded: false };
                    this.tick();
                    window.location.href = j.download_url;
                } finally { this.busy = false; }
            },
        };
    }
</script>
@endsection
