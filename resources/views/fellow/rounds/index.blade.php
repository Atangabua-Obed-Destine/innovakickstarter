@extends('layouts.app')

@section('title', 'Kickstart Rounds')

@section('content')
@include('partials.track.styles')
<style>
    .kr-card { border-radius: 16px; padding: 20px; background: rgba(15, 20, 29, 0.6); border: 1px solid rgba(148, 163, 184, 0.15); }
    .kr-live { border-color: color-mix(in srgb, var(--color-primary-500) 60%, transparent);
        background: linear-gradient(135deg, color-mix(in srgb, var(--color-primary-600) 35%, #0f141d), #0f141d); }
    .kr-step { display: flex; gap: 12px; align-items: flex-start; }
    .kr-step b { flex: none; width: 28px; height: 28px; border-radius: 999px; display: grid; place-items: center; font-size: 13px;
        background: color-mix(in srgb, var(--color-primary-500) 25%, transparent); color: #fff; }
</style>
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">🏁 Kickstart Rounds</h1>
        <p class="text-dark-400 mt-1">Ranked rounds for the {{ $track->name }} track, announced here with their date and time: 4 problems (A to D), from easy to hard, usually in 3 hours.
            You solve on your own computer, in the language and tools you like. The top fellows of each division win a badge, and the best get verified for employers.</p>
    </div>

    @if($live)
        <a href="{{ route('rounds.show', $live) }}" class="kr-card kr-live block">
            <span class="tx-chip">🔴 Live now · ends {{ $live->endsAt()->timezone(\App\Models\KickstartRound::TIMEZONE)->format('H:i') }} WAT</span>
            <p class="text-white font-semibold text-xl mt-2">{{ $live->title }}</p>
            <p class="text-dark-300 text-sm">{{ isset($entries[$live->id]) && $entries[$live->id]->division !== 'practice' ? 'You are registered (' . $entries[$live->id]->divisionLabel() . '). Go to the problems →' : 'You can still join: register and start →' }}</p>
        </a>
    @endif

    @foreach($upcoming as $r)
        <div class="kr-card" x-data="{ left: {{ max(0, (int) now()->diffInSeconds($r->starts_at, false)) }}, t: null }" x-init="t = setInterval(() => left > 0 && left--, 1000)">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <span class="tx-chip">Next round</span>
                    <p class="text-white font-semibold text-xl mt-2">{{ $r->title }}</p>
                    <p class="text-dark-300 text-sm">{{ $r->localStart()->format('l j F Y, H:i') }} WAT · {{ $r->durationLabel() }} ·
                        starts in <span class="text-white font-semibold" x-text="Math.floor(left/86400) + 'd ' + Math.floor(left%86400/3600) + 'h ' + Math.floor(left%3600/60) + 'm'"></span></p>
                </div>
                @if(isset($entries[$r->id]))
                    <a href="{{ route('rounds.show', $r) }}" class="btn btn-secondary whitespace-nowrap">✓ Registered ({{ $entries[$r->id]->divisionLabel() }})</a>
                @else
                    <a href="{{ route('rounds.show', $r) }}" class="btn btn-primary whitespace-nowrap">Register</a>
                @endif
            </div>
        </div>
    @endforeach

    <div class="grid md:grid-cols-2 gap-4">
        <a href="{{ route('rounds.guide') }}" class="kr-card block hover:border-primary-500/50">
            <p class="text-white font-semibold">📘 Read the guide</p>
            <p class="text-dark-300 text-sm mt-1">Why rounds matter (Google used them to find people to interview), how to get verified for employers, and exactly what to do on the day.</p>
        </a>
        @if($warmup)
            <a href="{{ route('rounds.show', $warmup) }}" class="kr-card block hover:border-primary-500/50">
                <p class="text-white font-semibold">🧪 Try the warm-up</p>
                <p class="text-dark-300 text-sm mt-1">One easy problem, always open, never ranked: learn to download, run and upload before it counts.</p>
            </a>
        @endif
    </div>

    @if(!$live && $upcoming->isEmpty())
        <div class="kr-card text-dark-300 text-sm">No round is scheduled right now. The team announces each round about two weeks before. Meanwhile, try the warm-up, read the guide, and practise on past rounds.</div>
    @endif

    <div class="kr-card">
        <h2 class="text-white font-semibold text-lg">How a round works</h2>
        <div class="grid md:grid-cols-2 gap-4 mt-4 text-sm text-dark-300">
            <div class="kr-step"><b>1</b><p><span class="text-white">Register and pick your division.</span> Rookie is for fellows up to chapter 5 (problem A is made for you). Open is for everyone.</p></div>
            <div class="kr-step"><b>2</b><p><span class="text-white">Read a problem and write your code first</span>, using the sample input and output in the statement. Check that your code prints exactly the sample output.</p></div>
            <div class="kr-step"><b>3</b><p><span class="text-white">Download your input.</span> It is made just for you and starts a timer (a few minutes). Run your code on it on your computer.</p></div>
            <div class="kr-step"><b>4</b><p><span class="text-white">Upload your output and the code you ran</span> before the timer ends. Small inputs are judged at once; a wrong try costs 4 penalty minutes and you can try a new input.</p></div>
            <div class="kr-step"><b>5</b><p><span class="text-white">Solving the small input unlocks the large one.</span> It is bigger and has the hard cases. You get one large input; it is judged when the round ends.</p></div>
            <div class="kr-step"><b>6</b><p><span class="text-white">Rank:</span> most points first; on a tie, the earlier finish (plus penalty minutes) wins. After the round, solutions are published and the problems stay open for practice.</p></div>
        </div>
        <p class="text-sm mt-4"><a href="{{ route('rounds.guide') }}" class="text-primary-400 hover:underline">The full guide, with an example →</a></p>
        <p class="text-dark-400 text-xs mt-4">Fair play: no AI tools during the round (the AI mentor is off while you compete), no sharing code or answers until it ends. Your code is compared with everyone's, and top fellows explain their solutions in a short interview before they are verified.</p>
    </div>

    @if($past->isNotEmpty())
        <div class="kr-card">
            <h2 class="text-white font-semibold text-lg">Past rounds</h2>
            <div class="mt-3 space-y-2">
                @foreach($past as $r)
                    @php $e = $entries[$r->id] ?? null; @endphp
                    <a href="{{ route('rounds.show', $r) }}" class="flex items-center justify-between gap-3 p-3 rounded-lg bg-dark-900/50 border border-dark-700 hover:border-primary-500/50">
                        <div>
                            <p class="text-white font-medium">{{ $r->title }}</p>
                            <p class="text-dark-400 text-xs">{{ $r->localStart()->format('j M Y') }}</p>
                        </div>
                        <span class="text-sm text-dark-300">
                            @if($e && $e->division !== 'practice')
                                {{ $e->score }} pts{{ $e->rank ? ' · #' . $e->rank . ' ' . $e->divisionLabel() : '' }}{{ $e->verified_at ? ' · ✓ verified' : '' }}
                            @else
                                Practice & solutions →
                            @endif
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
