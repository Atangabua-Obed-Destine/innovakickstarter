@extends('layouts.app')
@section('title', 'Overview · ' . $programme->name)
@section('content')
@php
    use App\Models\Readiness\Component;
    use App\Models\Readiness\Milestone;
    $h = $o['headline'];
    $small = 'bg-dark-800 border border-dark-600 rounded-lg px-2 py-1 text-white text-xs focus:border-primary-500';
    $statusStyle = ['planned' => 'bg-dark-700 text-dark-300', 'in_progress' => 'bg-primary-500/20 text-primary-300', 'testing' => 'bg-amber-500/20 text-amber-300', 'ready' => 'bg-green-500/10 text-green-400', 'live' => 'bg-green-500/10 text-green-400', 'done' => 'bg-green-500/10 text-green-400', 'at_risk' => 'bg-red-500/20 text-red-300'];
    $kindIcon = ['app' => '📱', 'portal' => '🖥️', 'service' => '⚙️'];
    $names = $o['components']->mapWithKeys(fn ($c) => [$c['component']->key => $c['component']->name]);
@endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'overview'])
    @if($programme->description)<p class="text-dark-300">{{ $programme->description }}</p>@endif
    @if($member && !$member->role_id && !$member->is_tester)
        @include('readiness._start')
    @endif

    {{-- Headline --}}
    <div class="grid gap-3 grid-cols-2 lg:grid-cols-5">
        <div class="card p-4"><p class="text-dark-400 text-xs">Exit criteria met</p><p class="text-2xl font-bold {{ $o['dashboard']['met'] ? 'text-green-400' : 'text-white' }}">{{ $h['criteria_met'] }}/{{ $h['criteria_total'] }}</p></div>
        <div class="card p-4"><p class="text-dark-400 text-xs">Milestones done</p><p class="text-2xl font-bold text-white">{{ $h['milestones_done'] }}/{{ $h['milestones_total'] }}</p></div>
        <div class="card p-4"><p class="text-dark-400 text-xs">People trained</p><p class="text-2xl font-bold text-white">{{ $h['trained'] }}/{{ $h['to_train'] }}</p></div>
        <div class="card p-4"><p class="text-dark-400 text-xs">Open S1/S2 problems</p><p class="text-2xl font-bold {{ $h['s1s2'] ? 'text-red-300' : 'text-green-400' }}">{{ $h['s1s2'] }}</p></div>
        <div class="card p-4"><p class="text-dark-400 text-xs">Launch target</p><p class="text-2xl font-bold text-white">{{ $h['days_to_launch'] === null ? '—' : ($h['days_to_launch'] >= 0 ? $h['days_to_launch'] . ' days' : 'passed') }}</p>@if($programme->launch_target_on)<p class="text-dark-500 text-xs">{{ $programme->launch_target_on->format('D j M Y') }}</p>@endif</div>
    </div>

    <div class="card p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-white font-semibold">Testing it yourself? Tell us what you see.</p>
                <p class="text-dark-400 text-sm">Your input goes straight to the team and you can follow what happens to it.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'feedback']) }}" class="btn btn-primary text-sm">💬 Feedback or question</a>
                <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'defect']) }}" class="btn btn-secondary text-sm">🐞 Something is broken</a>
                <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'change']) }}" class="btn btn-secondary text-sm">💡 Request a change</a>
            </div>
        </div>
    </div>

    {{-- System map --}}
    <div class="card p-5">
        <h2 class="text-white font-semibold text-lg">🗺️ The system</h2>
        <p class="text-dark-400 text-sm">Every part of {{ $programme->client_name }}'s platform, who uses it, what it connects to, and how far it is.</p>
        @forelse($o['layers'] as $layer => $parts)
            <p class="text-dark-400 text-xs uppercase tracking-wider mt-5">{{ $layer }}</p>
            <div class="grid gap-3 mt-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($parts as $row)
                    @php $c = $row['component']; @endphp
                    <div class="p-4 rounded-xl bg-dark-800 border border-dark-700" x-data="{ edit: false }">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-white font-medium">{{ $kindIcon[$c->kind] ?? '' }} {{ $c->name }}</p>
                            <span class="px-2 py-1 rounded-lg text-xs whitespace-nowrap {{ $statusStyle[$c->status] ?? '' }}">{{ Component::STATUSES[$c->status] ?? $c->status }}</span>
                        </div>
                        <p class="text-dark-500 text-xs">{{ Component::KINDS[$c->kind] ?? '' }}{{ $c->users ? ' · used by ' . $c->users : '' }}</p>
                        @if($c->description)<p class="text-dark-300 text-sm mt-2">{{ $c->description }}</p>@endif
                        @if($c->connects_to)<p class="text-dark-500 text-xs mt-2">Connects to: {{ collect($c->connects_to)->map(fn ($k) => $names[$k] ?? $k)->implode(', ') }}</p>@endif
                        @if($c->status_note)<p class="text-dark-300 text-xs mt-2">📝 {{ $c->status_note }}</p>@endif
                        <div class="flex flex-wrap gap-2 mt-3 text-xs">
                            @if($row['test'] && $row['test']['app']->is_play)<span class="px-2 py-1 rounded-lg {{ $row['test']['met'] ? 'bg-green-500/10 text-green-400' : 'bg-dark-700 text-dark-300' }}">Play test: {{ $row['test']['complete'] }}/{{ $row['test']['app']->required_testers }} testers through</span>
                            @elseif($row['test'])<span class="px-2 py-1 rounded-lg {{ $row['test']['met'] ? 'bg-green-500/10 text-green-400' : ($row['test']['failed'] ? 'bg-amber-500/20 text-amber-300' : 'bg-dark-700 text-dark-300') }}">Test cases: {{ $row['test']['passed'] }}/{{ $row['test']['total'] }} passed</span>@endif
                            <a href="{{ route('readiness.reports.index', [$programme, 'component' => $c->id, 'state' => 'open']) }}" class="px-2 py-1 rounded-lg {{ $row['s1s2'] ? 'bg-red-500/20 text-red-300' : ($row['open'] ? 'bg-amber-500/20 text-amber-300' : 'bg-dark-700 text-dark-300') }}">{{ $row['open'] }} open {{ Str::plural('problem', $row['open']) }}{{ $row['s1s2'] ? " ({$row['s1s2']} serious)" : '' }}</a>
                            @if($row['changes'])<span class="px-2 py-1 rounded-lg bg-dark-700 text-dark-300">{{ $row['changes'] }} change {{ Str::plural('request', $row['changes']) }}</span>@endif
                            <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'feedback', 'component' => $c->id]) }}" class="px-2 py-1 rounded-lg bg-dark-700 text-primary-300">💬 Give input</a>
                        </div>
                        @if($isLead)
                            <button type="button" class="text-dark-500 hover:text-white text-xs mt-2" @click="edit = !edit">Update status</button>
                            <form x-show="edit" x-cloak method="POST" action="{{ route('readiness.components.update', [$programme, $c]) }}" class="mt-2 flex flex-wrap gap-2">
                                @csrf
                                <select name="status" class="{{ $small }}">@foreach(Component::STATUSES as $k => $l)<option value="{{ $k }}" @selected($c->status === $k)>{{ $l }}</option>@endforeach</select>
                                <input name="status_note" value="{{ $c->status_note }}" class="{{ $small }} flex-1" maxlength="1000" placeholder="Short note for stakeholders">
                                <button class="btn btn-primary text-xs">Save</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @empty
            <p class="text-dark-400 text-sm mt-3">The system map is being prepared.</p>
        @endforelse
    </div>

    {{-- Road to launch --}}
    <div class="card p-5">
        <h2 class="text-white font-semibold text-lg">🛣️ Road to launch</h2>
        <div class="mt-3 space-y-2">
            @forelse($o['milestones'] as $m)
                <div class="p-3 rounded-lg bg-dark-800" x-data="{ edit: false }">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p class="text-white text-sm">{{ $m->status === 'done' ? '✅' : ($m->status === 'at_risk' || $m->isLate() ? '⚠️' : ($m->status === 'in_progress' ? '🔄' : '⬜')) }} {{ $m->title }}</p>
                            @if($m->description)<p class="text-dark-400 text-xs mt-1">{{ $m->description }}</p>@endif
                            @if($m->note)<p class="text-dark-300 text-xs mt-1">📝 {{ $m->note }}</p>@endif
                        </div>
                        <div class="text-right">
                            <span class="px-2 py-1 rounded-lg text-xs {{ $statusStyle[$m->isLate() ? 'at_risk' : $m->status] ?? '' }}">{{ $m->isLate() ? 'Late' : Milestone::STATUSES[$m->status] }}</span>
                            <p class="text-dark-500 text-xs mt-1">{{ $m->status === 'done' && $m->done_on ? 'done ' . $m->done_on->format('j M') : ($m->due_on ? 'due ' . $m->due_on->format('D j M') : '') }}</p>
                        </div>
                    </div>
                    @if($isLead)
                        <button type="button" class="text-dark-500 hover:text-white text-xs mt-1" @click="edit = !edit">Update</button>
                        <form x-show="edit" x-cloak method="POST" action="{{ route('readiness.milestones.update', [$programme, $m]) }}" class="mt-2 flex flex-wrap gap-2">
                            @csrf
                            <select name="status" class="{{ $small }}">@foreach(Milestone::STATUSES as $k => $l)<option value="{{ $k }}" @selected($m->status === $k)>{{ $l }}</option>@endforeach</select>
                            <input type="date" name="due_on" value="{{ $m->due_on?->toDateString() }}" class="{{ $small }}">
                            <input name="note" value="{{ $m->note }}" class="{{ $small }} flex-1" maxlength="1000" placeholder="Short note for stakeholders">
                            <button class="btn btn-primary text-xs">Save</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="text-dark-400 text-sm">Milestones are being prepared.</p>
            @endforelse
        </div>
    </div>

    {{-- Latest activity --}}
    <div class="card p-5">
        <div class="flex items-center justify-between">
            <h2 class="text-white font-semibold text-lg">🕒 Latest activity</h2>
            <a href="{{ route('readiness.reports.index', [$programme, 'state' => 'all']) }}" class="text-primary-400 text-sm">All reports →</a>
        </div>
        <div class="mt-3 divide-y divide-dark-700">
            @forelse($o['latest'] as $u)
                <a href="{{ route('readiness.reports.show', [$programme, $u->report]) }}" class="block py-2 text-sm">
                    <span class="text-dark-400">{{ $u->created_at->diffForHumans() }} ·</span>
                    <span class="text-white">{{ $u->report->code() }}</span>
                    <span class="text-dark-300">{{ $u->from_status === null && $u->to_status === 'open' ? 'reported' : ($u->to_status ? 'moved to “' . (\App\Models\Readiness\Report::FLOW[$u->report->type][$u->to_status] ?? $u->to_status) . '”' : 'new comment') }} by {{ $u->user?->name ?? 'the team' }}: {{ Str::limit($u->report->title, 80) }}</span>
                </a>
            @empty
                <p class="text-dark-400 text-sm">Nothing yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
