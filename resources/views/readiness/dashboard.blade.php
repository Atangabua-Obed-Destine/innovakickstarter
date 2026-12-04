@extends('layouts.app')
@section('title', 'Readiness · ' . $programme->name)
@section('content')
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'dashboard'])

    <div class="card p-6" style="border-color: {{ $d['met'] ? 'rgba(34,197,94,.45)' : 'rgba(245,158,11,.45)' }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-dark-400 text-xs uppercase tracking-wider">Go / no-go</p>
                <p class="text-2xl font-bold {{ $d['met'] ? 'text-green-400' : 'text-amber-300' }}">{{ $d['met'] ? '✅ Ready to sign off' : '⏳ Not ready yet' }}</p>
                <p class="text-dark-400 text-sm">{{ collect($d['criteria'])->where('met', true)->count() }} of {{ count($d['criteria']) }} exit criteria met.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('readiness.results', $programme) }}" class="btn btn-secondary text-sm">⬇️ Results (PDF)</a>
                <a href="{{ route('readiness.signoff', $programme) }}" class="btn btn-primary text-sm">✍️ Sign-off</a>
            </div>
        </div>
        <div class="mt-4 space-y-2">
            @foreach($d['criteria'] as $c)
                <div class="flex items-start gap-3 p-3 rounded-lg bg-dark-800">
                    <span>{{ $c['met'] ? '✅' : '❌' }}</span>
                    <div><p class="text-white text-sm">{{ $c['label'] }}</p><p class="text-dark-400 text-xs">{{ $c['detail'] }}</p></div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="grid gap-3 sm:grid-cols-4">
        @foreach(['defect' => '🐞 Defects', 'change' => '💡 Change requests', 'incident' => '🚨 Incidents'] as $k => $l)
            <a href="{{ route('readiness.reports.index', [$programme, 'type' => $k]) }}" class="card p-4 hover:bg-dark-800">
                <p class="text-dark-400 text-xs">{{ $l }}</p>
                <p class="text-2xl font-bold text-white">{{ $d['counts']['open'][$k] }} <span class="text-sm text-dark-400">open of {{ $d['counts']['total'][$k] }}</span></p>
            </a>
        @endforeach
        <div class="card p-4"><p class="text-dark-400 text-xs">⏰ Overdue</p><p class="text-2xl font-bold {{ $d['counts']['overdue'] ? 'text-red-300' : 'text-white' }}">{{ $d['counts']['overdue'] }}</p></div>
    </div>

    <div class="card p-5">
        <h2 class="text-white font-semibold">🎓 Training by role</h2>
        <div class="mt-3 space-y-4">
            @forelse($d['roles'] as $r)
                <div x-data="{ open: false }">
                    <button type="button" class="w-full text-left" @click="open = !open">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-white text-sm">{{ $r['role']->name }}</p>
                            <p class="text-sm {{ $r['total'] && $r['ready'] === $r['total'] ? 'text-green-400' : 'text-dark-300' }}">{{ $r['ready'] }}/{{ $r['total'] }} ready</p>
                        </div>
                        <div class="mt-1 h-2 rounded-full bg-dark-700 overflow-hidden"><div class="h-2 {{ $r['percent'] === 100 ? 'bg-green-500' : 'bg-primary-500' }}" style="width: {{ $r['percent'] }}%"></div></div>
                    </button>
                    <div x-show="open" x-cloak class="mt-2 space-y-1">
                        @forelse($r['people'] as $p)
                            <p class="text-xs text-dark-300">{{ $p['ready'] ? '✅' : '⏳' }} {{ $p['member']->user->name }}{{ $p['member']->organisation ? ' · ' . $p['member']->organisation : '' }} — {{ $p['modules_done'] }}/{{ $p['modules_total'] }} lessons, {{ $p['checks_done'] }}/{{ $p['checks_total'] }} checklist</p>
                        @empty
                            <p class="text-xs text-amber-300">No one assigned to this role yet.</p>
                        @endforelse
                    </div>
                </div>
            @empty
                <p class="text-dark-400 text-sm">No roles yet.</p>
            @endforelse
        </div>
    </div>

    <div class="card p-5">
        <h2 class="text-white font-semibold">📱 Google Play closed tests</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            @foreach($d['apps'] as $a)
                <a href="{{ route('readiness.testing', $programme) }}" class="p-4 rounded-lg bg-dark-800 hover:bg-dark-700 block">
                    <p class="text-white">{{ $a['app']->name }}</p>
                    <p class="text-2xl font-bold {{ $a['met'] ? 'text-green-400' : 'text-white' }}">{{ $a['complete'] }}/{{ $a['app']->required_testers }}</p>
                    <p class="text-dark-400 text-xs">testers through {{ $a['app']->required_days }} days · {{ $a['opted_in'] }} opted in · {{ $a['rows']->where('quiet', true)->count() }} quiet for 2+ days</p>
                </a>
            @endforeach
        </div>
    </div>

    @if($d['suites']->isNotEmpty())
        <div class="card p-5">
            <h2 class="text-white font-semibold">🧪 End-to-end test cases</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach($d['suites'] as $s)
                    <a href="{{ route('readiness.testing', $programme) }}#suite-{{ $s['app']->id }}" class="p-4 rounded-lg bg-dark-800 hover:bg-dark-700 block">
                        <p class="text-white">{{ $s['app']->name }}</p>
                        <p class="text-2xl font-bold {{ $s['met'] ? 'text-green-400' : 'text-white' }}">{{ $s['passed'] }}/{{ $s['total'] }}</p>
                        <p class="text-dark-400 text-xs">passed{{ $s['failed'] ? ' · ' . $s['failed'] . ' failing' : '' }}</p>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if($signoffs->isNotEmpty())
        <div class="card p-5">
            <h2 class="text-white font-semibold">✍️ Signatures</h2>
            @foreach($signoffs as $s)<p class="text-dark-200 text-sm mt-1">{{ $s->signer_name }}, {{ $s->signer_title }} ({{ $s->organisation }}) — {{ $s->signed_at->format('D j M Y, H:i') }}</p>@endforeach
        </div>
    @endif
</div>
@endsection
