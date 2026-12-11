@extends('layouts.app')

@section('title', 'Kickstart Rounds')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">🏁 Kickstart Rounds</h1>
        <p class="text-dark-400">Ranked rounds per track, on any day you choose: set each round's date, time and length on its page. Rounds are imported from private packages with <code class="text-dark-300">php artisan kickstart:import &lt;folder&gt;</code> as drafts.
            Open one to check its problems, set the time, publish and announce it. Results are finalised automatically a few minutes after the end.</p>
    </div>

    <div class="card p-0 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-dark-400 text-xs uppercase text-left">
                <tr><th class="p-3">Round</th><th class="p-3">Track</th><th class="p-3">Starts (WAT)</th><th class="p-3">State</th><th class="p-3">Registered</th></tr>
            </thead>
            <tbody>
                @forelse($rounds as $r)
                    <tr class="border-t border-dark-800 hover:bg-dark-800/40">
                        <td class="p-3"><a href="{{ route('admin.rounds.show', $r) }}" class="text-white font-medium hover:text-primary-400">{{ $r->title }}</a><br><span class="text-dark-500 text-xs">{{ $r->slug }}</span></td>
                        <td class="p-3 text-dark-300">{{ $r->track?->name }}</td>
                        <td class="p-3 text-dark-300">{{ $r->localStart()->format('D j M Y, H:i') }}</td>
                        <td class="p-3"><span class="badge {{ ['draft' => 'badge-warning', 'upcoming' => 'badge-primary', 'live' => 'badge-danger', 'ended' => 'badge-success'][$r->state()] }}">{{ $r->stateLabel() }}</span>
                            @if($r->hasEnded() && !$r->finalized_at)<span class="text-dark-500 text-xs">results pending</span>@endif</td>
                        <td class="p-3 text-dark-300">{{ $r->entries_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-6 text-dark-400">No rounds yet. Import one with <code>kickstart:import</code>.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
