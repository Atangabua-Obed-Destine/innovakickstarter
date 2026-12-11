@extends('layouts.app')

@section('title', $round->title)

@section('content')
@include('partials.track.styles')
@php
    $state = $round->state();
    $cell = fn ($c) => match ($c['state'] ?? 'none') {
        'correct' => '<span class="text-green-400">✓</span>',
        'wrong' => '<span class="text-red-400">✗' . (!empty($c['misses']) ? '<sup>' . $c['misses'] . '</sup>' : '') . '</span>',
        'pending' => '<span class="text-amber-300">?</span>',
        default => '<span class="text-dark-600">–</span>',
    };
@endphp
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <a href="{{ route('admin.rounds.index') }}" class="text-dark-400 text-sm hover:text-white">← Rounds</a>
            <h1 class="text-2xl font-bold text-white mt-1">🏁 {{ $round->title }}</h1>
            <p class="text-dark-400 text-sm">{{ $round->track->name }} · @if($round->is_warmup) practice for every fellow, no date · @else {{ $round->localStart()->format('l j F Y, H:i') }}–{{ $round->endsAt()->timezone(\App\Models\KickstartRound::TIMEZONE)->format('H:i') }} WAT · @endif
                <span class="badge {{ ['draft' => 'badge-warning', 'upcoming' => 'badge-primary', 'live' => 'badge-danger', 'ended' => 'badge-success'][$state] }}">{{ $round->stateLabel() }}</span>
                @if($round->finalized_at) · results final {{ $round->finalized_at->diffForHumans() }} @endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($state === 'draft')
                <form method="POST" action="{{ route('admin.rounds.publish', $round) }}">@csrf<button class="btn btn-primary">Publish{{ $round->is_warmup ? ' warm-up' : '' }}</button></form>
            @elseif($round->is_warmup)
                <form method="POST" action="{{ route('admin.rounds.unpublish', $round) }}">@csrf<button class="btn btn-secondary">Back to draft</button></form>
            @elseif($state === 'upcoming')
                <form method="POST" action="{{ route('admin.rounds.announce', $round) }}" onsubmit="return confirm('Send a pop-up message to every fellow of the {{ $round->track->name }} track?')">@csrf<button class="btn btn-primary">📣 Announce to the track</button></form>
                <form method="POST" action="{{ route('admin.rounds.unpublish', $round) }}">@csrf<button class="btn btn-secondary">Back to draft</button></form>
            @elseif($state === 'ended')
                <form method="POST" action="{{ route('admin.rounds.finalize', $round) }}">@csrf<button class="btn btn-secondary">Recalculate results</button></form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('admin.rounds.update', $round) }}" class="card p-5 grid md:grid-cols-4 gap-4">
        @csrf @method('PUT')
        <div class="md:col-span-2"><label class="form-label">Title</label><input name="title" value="{{ old('title', $round->title) }}" class="form-input" required></div>
        @if($round->is_warmup)
            <input type="hidden" name="starts_at" value="{{ $round->localStart()->format('Y-m-d\TH:i') }}">
        @else
        <div class="md:col-span-2"><label class="form-label">Starts (WAT)</label>
            <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $round->localStart()->format('Y-m-d\TH:i')) }}" class="form-input" {{ in_array($state, ['live', 'ended'], true) ? 'readonly' : '' }} required></div>
        @endif
        <div><label class="form-label">Duration (minutes)</label><input type="number" name="duration_minutes" value="{{ old('duration_minutes', $round->duration_minutes) }}" class="form-input" min="30" max="600" required></div>
        <div><label class="form-label">Rookie: up to chapter</label><input type="number" name="rookie_max_chapter" value="{{ old('rookie_max_chapter', $round->rookie_max_chapter) }}" class="form-input" min="1" max="20" required></div>
        <div class="md:col-span-4"><label class="form-label">Intro shown before the round (Markdown)</label><textarea name="intro" rows="3" class="form-input">{{ old('intro', $round->intro) }}</textarea></div>
        <div class="md:col-span-4"><button class="btn btn-secondary">Save</button></div>
    </form>

    <details class="card p-5" {{ $state === 'draft' ? 'open' : '' }}>
        <summary class="cursor-pointer text-white font-semibold">📋 Running this round: checklist</summary>
        @if($round->is_warmup)
            <div class="text-sm text-dark-300 mt-3 space-y-2">
                <p>This is a <strong class="text-white">warm-up</strong>: always open, never ranked, no badges. Fellows use it to learn the flow (download → run → upload) before a real round.</p>
                <p>Read each problem and its solution below, then <strong class="text-white">Publish</strong>. No date to set and nothing to announce: it appears on the Rounds page of every fellow of the track.</p>
            </div>
        @else
        <div class="grid md:grid-cols-3 gap-5 mt-4 text-sm text-dark-300">
            <div>
                <p class="text-white font-medium mb-2">Before (1–2 weeks)</p>
                <ol class="list-decimal ml-5 space-y-1">
                    <li>Read every problem below: statement, sample, solution and analysis.</li>
                    <li>Solve one small input yourself: download it, run the reference solution, and check its output with the checker.</li>
                    <li>Set the date, time and length above, and save.</li>
                    <li><strong class="text-white">Publish</strong>: fellows can see it and register.</li>
                    <li><strong class="text-white">Announce</strong>: a pop-up to every fellow of the track. Remind them to try the warm-up and read the guide.</li>
                </ol>
            </div>
            <div>
                <p class="text-white font-medium mb-2">During</p>
                <ol class="list-decimal ml-5 space-y-1">
                    <li>Watch the results table: it updates live (you see large inputs judged; fellows see “?”).</li>
                    <li>A fellow says “my output is right”? Open their attempt: it shows their input, their output, the answer and the first line that differs.</li>
                    <li>The AI mentor is off for registered fellows until the end.</li>
                    <li>Don't change problems or inputs once it has started.</li>
                </ol>
            </div>
            <div>
                <p class="text-white font-medium mb-2">After</p>
                <ol class="list-decimal ml-5 space-y-1">
                    <li>Results are final a few minutes after the end: large inputs judged, ranks, badges, fellows notified.</li>
                    <li>Read the <strong class="text-white">⚠ Similar code</strong> list. Flags never disqualify by themselves: read both files.</li>
                    <li>Invite the top 3 of each division to a short call: they explain their solution. Then <strong class="text-white">Verify</strong> them with a note. Verified placings show on their profile for employers.</li>
                    <li>Solutions and analyses open to fellows automatically, and the round stays open for practice.</li>
                </ol>
            </div>
        </div>
        @endif
    </details>

    @if($standings->isNotEmpty() || $disqualified->isNotEmpty())
        <div class="card p-5">
            <h2 class="text-white font-semibold text-lg">Results {{ $state === 'live' ? '(live; large inputs shown already judged — fellows see “?”)' : '' }}</h2>
            <div class="overflow-x-auto mt-3">
                <table class="w-full text-sm text-dark-300">
                    <thead class="text-dark-400 text-xs uppercase text-left">
                        <tr><th class="p-2">#</th><th class="p-2">Div #</th><th class="p-2">Fellow</th><th class="p-2">Score</th><th class="p-2">Time</th>
                            @foreach($round->problems as $p)<th class="p-2 text-center">{{ $p->letter }}</th>@endforeach
                            <th class="p-2">Code</th><th class="p-2">Verification</th></tr>
                    </thead>
                    <tbody>
                        @foreach($standings->where('disqualified', false) as $r)
                            @php $e = $r['entry']; $maxSim = ($attemptsByEntry[$e->id] ?? collect())->max('similarity'); @endphp
                            <tr class="border-t border-dark-800 align-top">
                                <td class="p-2 text-white font-semibold">{{ $r['rank'] }}</td>
                                <td class="p-2">{{ $r['division_rank'] }} {{ $e->divisionLabel() }}</td>
                                <td class="p-2"><a href="{{ route('admin.fellows.show', $e->fellow_id) }}" class="text-white hover:text-primary-400">{{ $r['name'] }}</a><br><span class="text-dark-500 text-xs">ch. {{ $e->chapter_at_entry }}</span></td>
                                <td class="p-2 text-white font-semibold">{{ $r['score'] }}</td>
                                <td class="p-2">{{ $r['score'] ? \App\Services\KickstartService::clock($r['penalty']) : '–' }}</td>
                                @foreach($round->problems as $p)
                                    <td class="p-2 text-center">@foreach($p->testSets as $s){!! $cell($r['cells'][$s->id] ?? []) !!}@if(!$loop->last) / @endif @endforeach</td>
                                @endforeach
                                <td class="p-2 text-xs">
                                    @foreach($attemptsByEntry[$e->id] ?? [] as $a)
                                        @if($a->submitted_at)
                                            <a href="{{ route('admin.rounds.attempt', $a) }}" class="text-primary-400 hover:underline" title="Input, output, answer and code">{{ $a->testSet->problem->letter }}-{{ $a->testSet->kind }}</a>@if($a->similarity !== null && $a->similarity >= 80)<span class="text-red-400" title="Similar to another fellow's code">⚠{{ (int) $a->similarity }}%</span>@endif
                                        @endif
                                    @endforeach
                                    @if(!$maxSim && !isset($attemptsByEntry[$e->id]))<span class="text-dark-600">–</span>@endif
                                </td>
                                <td class="p-2 text-xs">
                                    @if($e->verified_at)
                                        <span class="text-green-400">✓ Verified</span>
                                        <form method="POST" action="{{ route('admin.rounds.unverify', $e) }}" class="inline">@csrf<button class="text-dark-400 hover:text-white">undo</button></form>
                                        <p class="text-dark-500">{{ \Illuminate\Support\Str::limit($e->verification_note, 80) }}</p>
                                    @elseif($state === 'ended')
                                        <details><summary class="cursor-pointer text-primary-400">Verify</summary>
                                            <form method="POST" action="{{ route('admin.rounds.verify', $e) }}" class="mt-2 space-y-2 min-w-[240px]">@csrf
                                                <textarea name="note" rows="2" class="form-input text-xs" placeholder="How they explained their solutions (interview link, what you asked)" required minlength="10"></textarea>
                                                <button class="btn btn-primary text-xs">Mark verified</button></form></details>
                                    @endif
                                    <details class="mt-1"><summary class="cursor-pointer text-red-400">Disqualify</summary>
                                        <form method="POST" action="{{ route('admin.rounds.disqualify', $e) }}" class="mt-2 space-y-2 min-w-[240px]">@csrf
                                            <textarea name="reason" rows="2" class="form-input text-xs" placeholder="Reason (the fellow does not see this page)" required minlength="15"></textarea>
                                            <button class="btn btn-secondary text-xs">Disqualify</button></form></details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($disqualified->isNotEmpty())
                <h3 class="text-white font-semibold mt-6">Disqualified</h3>
                @foreach($disqualified as $e)
                    <div class="flex items-center justify-between gap-3 text-sm py-2 border-t border-dark-800">
                        <span class="text-dark-300"><span class="text-white">{{ $e->fellow?->name }}</span> · {{ $e->disqualified_reason }}</span>
                        <form method="POST" action="{{ route('admin.rounds.reinstate', $e) }}">@csrf<button class="btn btn-secondary text-xs">Reinstate</button></form>
                    </div>
                @endforeach
            @endif
        </div>
    @endif

    @if($flags->isNotEmpty())
        <div class="card p-5">
            <h2 class="text-white font-semibold text-lg">⚠ Similar code ({{ $flags->count() }})</h2>
            <p class="text-dark-400 text-sm">Correct uploads whose code overlaps another fellow's by {{ (int) (\App\Services\KickstartService::SIMILARITY_FLAG * 100) }}% or more. Flags never disqualify by themselves: read both files and decide.</p>
            @foreach($flags as $a)
                <div class="flex flex-wrap items-center gap-2 text-sm py-2 border-t border-dark-800 text-dark-300">
                    <span class="text-white">{{ $a->testSet->problem->letter }} {{ $a->testSet->label() }}</span> ·
                    <a href="{{ route('admin.rounds.source', $a) }}" target="_blank" class="text-primary-400">{{ $a->entry->fellow?->name }}</a> ↔
                    @if($a->similarTo)<a href="{{ route('admin.rounds.source', $a->similarTo) }}" target="_blank" class="text-primary-400">{{ $a->similarTo->entry->fellow?->name }}</a>@endif
                    · {{ (int) $a->similarity }}%
                </div>
            @endforeach
        </div>
    @endif

    <div class="space-y-4">
        <h2 class="text-white font-semibold text-lg">Problems and solutions {{ $locked ? '' : '(review before publishing)' }}</h2>
        @php $check = session('check'); @endphp
        @foreach($round->problems as $p)
            <details id="problem-{{ $p->letter }}" class="card p-5" {{ ($loop->first && $state === 'draft') || ($check['problem'] ?? null) === $p->letter ? 'open' : '' }}>
                <summary class="cursor-pointer text-white font-semibold">{{ $p->letter }}. {{ $p->title }}
                    <span class="text-dark-400 font-normal text-sm">· @foreach($p->testSets as $s){{ $s->label() }} {{ $s->points }} pts, {{ $s->minutes }} min, {{ $variants[$s->id] ?? 0 }} inputs{{ $s->tolerance ? ', ±' . rtrim(rtrim(number_format($s->tolerance, 6), '0'), '.') : '' }}@if(!$loop->last) · @endif @endforeach</span></summary>
                <div class="grid lg:grid-cols-2 gap-6 mt-4">
                    <div class="lesson-md">{{ \App\Support\LessonMarkdown::render($p->statement) }}</div>
                    <div class="space-y-3">
                        @if($p->sample_input !== null)
                            <p class="form-label">Sample input (.{{ $p->input_extension }})</p><pre class="text-xs bg-dark-950 p-3 rounded-lg overflow-x-auto max-h-48 text-dark-200">{{ \Illuminate\Support\Str::limit($p->sample_input, 3000) }}</pre>
                            <p class="form-label">Sample output</p><pre class="text-xs bg-dark-950 p-3 rounded-lg overflow-x-auto text-dark-200">{{ $p->sample_output }}</pre>
                        @endif
                        <p class="form-label">Analysis (fellows see it after the round)</p>
                        <div class="lesson-md text-sm">{{ \App\Support\LessonMarkdown::render($p->analysis) }}</div>
                    </div>
                </div>

                <div class="mt-6 pt-5 border-t border-dark-700 space-y-5">
                    <div>
                        <p class="text-white font-semibold">🔑 Reference solution {{ $p->solution_file ? '(' . $p->solution_file . ')' : '' }}</p>
                        @if($p->solution)
                            <p class="text-dark-400 text-xs mt-1">Checked against every input of this problem. Fellows see it after the round, with the analysis.
                                @if($p->solutionCommand()) Run it: <code class="text-dark-200">{{ $p->solutionCommand() }}</code>@endif</p>
                            <pre class="text-xs bg-dark-950 p-3 rounded-lg overflow-x-auto mt-2 text-dark-200 max-h-96">{{ $p->solution }}</pre>
                        @else
                            <p class="text-dark-400 text-sm mt-1">No reference solution in this round's package. Add <code>solutions/{{ $p->letter }}.py</code> (or .js) to the package and import it again.</p>
                        @endif
                    </div>

                    <div>
                        <p class="text-white font-semibold">📥 Inputs and answers</p>
                        <p class="text-dark-400 text-xs mt-1">Each fellow gets one of these inputs at random. Download any input with its correct answer.</p>
                        @foreach($p->testSets as $s)
                            <details class="mt-2">
                                <summary class="cursor-pointer text-sm text-primary-400">{{ $s->label() }}: {{ ($inputs[$s->id] ?? collect())->count() }} inputs</summary>
                                <div class="flex flex-wrap gap-2 mt-2">
                                    @foreach($inputs[$s->id] ?? [] as $in)
                                        <span class="text-xs bg-dark-800 rounded px-2 py-1 text-dark-300">#{{ $in->variant }}
                                            <a href="{{ route('admin.rounds.input', [$in, 'input']) }}" class="text-primary-400 hover:underline">input</a> ·
                                            <a href="{{ route('admin.rounds.input', [$in, 'answer']) }}" class="text-primary-400 hover:underline">answer</a></span>
                                    @endforeach
                                </div>
                            </details>
                        @endforeach
                    </div>

                    <div>
                        <p class="text-white font-semibold">✅ Check an output</p>
                        <p class="text-dark-400 text-xs mt-1">Judges exactly like the round does{{ $p->testSets->first()?->tolerance ? ' (numbers within ±' . rtrim(rtrim(number_format($p->testSets->first()->tolerance, 6), '0'), '.') . ')' : '' }} and shows the first line that differs. Nothing is saved.</p>
                        @if(($check['problem'] ?? null) === $p->letter)
                            <div class="mt-2 p-3 rounded-lg text-sm {{ $check['correct'] ? 'bg-green-500/10 text-green-300 border border-green-500/30' : 'bg-red-500/10 text-red-300 border border-red-500/30' }}">
                                <strong>{{ $check['label'] }}: {{ $check['correct'] ? '✓ Correct' : '✗ Not correct' }}</strong>
                                @if(!$check['correct'])
                                    <p class="mt-1">Line {{ $check['diff']['line'] }}: {{ $check['diff']['reason'] }}</p>
                                    <p class="font-mono text-xs mt-1">Answer: {{ $check['diff']['expected'] ?? '(nothing)' }}<br>Output: {{ $check['diff']['got'] ?? '(nothing)' }}</p>
                                @endif
                            </div>
                        @endif
                        <form method="POST" action="{{ route('admin.rounds.check', $round) }}" enctype="multipart/form-data" class="grid md:grid-cols-3 gap-3 mt-2">
                            @csrf
                            <select name="input_id" class="form-input text-sm" required>
                                @foreach($p->testSets as $s)
                                    <optgroup label="{{ $s->label() }}">
                                        @foreach($inputs[$s->id] ?? [] as $in)<option value="{{ $in->id }}">{{ $s->label() }} input #{{ $in->variant }}</option>@endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <input type="file" name="output_file" class="form-input text-sm">
                            <button class="btn btn-secondary text-sm">Check</button>
                            <textarea name="output_text" rows="3" class="form-input font-mono text-xs md:col-span-3" placeholder="…or paste the output here"></textarea>
                        </form>
                    </div>
                </div>
            </details>
        @endforeach
    </div>
</div>
@endsection
