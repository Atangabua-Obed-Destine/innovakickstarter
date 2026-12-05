@extends('layouts.app')
@section('title', $programme->name)
@section('content')
@php $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500'; @endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'home'])

    @if($memberships->count() > 1)
        <form method="GET" class="flex items-center gap-2 text-sm">
            <span class="text-dark-400">Programme:</span>
            <select name="p" class="{{ $input }}" style="max-width: 320px" onchange="this.form.submit()">
                @foreach($memberships as $m)<option value="{{ $m->programme_id }}" @selected($m->programme_id === $programme->id)>{{ $m->programme->name }}</option>@endforeach
            </select>
        </form>
    @endif

    @if($isLead && $toReview)
        <a href="{{ route('readiness.review', $programme) }}" class="block p-4 rounded-xl border bg-amber-500/10 border-amber-500/30 text-amber-300">✅ {{ $toReview }} checklist {{ Str::plural('item', $toReview) }} waiting for you to confirm →</a>
    @endif

    @include('readiness._start')

    {{-- Quick report buttons: always visible --}}
    <div class="card p-5">
        <p class="text-white font-semibold">Something wrong, or an idea?</p>
        <div class="flex flex-wrap gap-2 mt-3">
            <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'defect']) }}" class="btn btn-secondary text-sm">🐞 Report a defect</a>
            <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'change']) }}" class="btn btn-secondary text-sm">💡 Request a change</a>
            <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'incident']) }}" class="btn btn-secondary text-sm" style="border-color: rgba(239,68,68,.5)">🚨 Report an incident</a>
        </div>
        <p class="text-dark-500 text-xs mt-2">An incident is something that affected money, safety or many people at once. Report it here <b>and</b> call the test lead.</p>
    </div>

    @if($member->role)
        <div class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-dark-400 text-xs uppercase tracking-wider">Your role</p>
                    <p class="text-white text-lg font-semibold">{{ $member->role->name }}</p>
                    @if($member->role->description)<p class="text-dark-400 text-sm mt-1">{{ $member->role->description }}</p>@endif
                </div>
                <div class="text-right">
                    @if($readiness['ready'])
                        <span class="badge badge-success">✅ Ready</span>
                    @else
                        <p class="text-2xl font-bold text-white">{{ $readiness['percent'] }}%</p>
                        <p class="text-dark-400 text-xs">{{ $readiness['modules_done'] }}/{{ $readiness['modules_total'] }} lessons · {{ $readiness['checks_done'] }}/{{ $readiness['checks_total'] }} checklist</p>
                    @endif
                </div>
            </div>
            <div class="mt-3 h-2 rounded-full bg-dark-700 overflow-hidden"><div class="h-2 bg-primary-500" style="width: {{ $readiness['percent'] }}%"></div></div>
        </div>

        <div class="card p-5" id="lessons">
            <h2 class="text-white font-semibold">📘 Lessons</h2>
            <div class="mt-3 divide-y divide-dark-700">
                @forelse($modules as $i => $row)
                    @php $m = $row['module']; $p = $row['progress']; @endphp
                    <a href="{{ route('readiness.module', [$programme, $m]) }}" class="flex items-center justify-between gap-3 py-3 hover:bg-dark-800 rounded-lg px-2">
                        <div>
                            <p class="text-white">{{ $i + 1 }}. {{ $m->title }}</p>
                            <p class="text-dark-400 text-xs">{{ $m->minutes ? $m->minutes . ' min' : '' }}{{ $row['has_quiz'] ? ' · questions' : '' }}{{ $p?->best_score !== null ? ' · best ' . $p->best_score . '%' : '' }}</p>
                        </div>
                        <span class="text-sm {{ $row['done'] ? 'text-green-400' : ($p ? 'text-amber-300' : 'text-dark-400') }}">{{ $row['done'] ? '✅ Done' : ($p ? 'In progress' : 'Start →') }}</span>
                    </a>
                @empty
                    <p class="text-dark-400 text-sm">Lessons for this role are being prepared.</p>
                @endforelse
            </div>
        </div>

        <div class="card p-5" id="checklist">
            <h2 class="text-white font-semibold">☑️ Readiness checklist</h2>
            <p class="text-dark-400 text-sm mt-1">Do each item for real (on the training accounts), then tick it. A trainer confirms it — some items need a screenshot or photo as proof.</p>
            <div class="mt-3 space-y-3">
                @forelse($checklist as $row)
                    @include('readiness._check', ['row' => $row])
                @empty
                    <p class="text-dark-400 text-sm">The checklist for this role is being prepared.</p>
                @endforelse
            </div>
        </div>
    @endif

    @if($member->is_tester)
        <div class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-white font-semibold">📱 App testing</h2>
                <a href="{{ route('readiness.testing', $programme) }}" class="btn btn-primary text-sm">Open testing →</a>
            </div>
            @forelse($plan as $row)
                <div class="mt-3 p-3 rounded-lg bg-dark-800">
                    <p class="text-white text-sm font-medium">{{ $row['app']->name }} · day {{ $row['day'] }} of {{ $row['app']->required_days }}</p>
                    @foreach($row['today'] as $task)
                        <p class="text-dark-300 text-sm mt-1">{{ in_array($task->id, $row['done_ids'], true) ? '✅' : '👉' }} Today: {{ $task->title }}</p>
                    @endforeach
                    @if($row['missed']->isNotEmpty())<p class="text-amber-300 text-xs mt-1">{{ $row['missed']->count() }} earlier {{ Str::plural('task', $row['missed']->count()) }} not done yet.</p>@endif
                </div>
            @empty
                <p class="text-dark-400 text-sm mt-2">You haven't joined an app test yet. Open testing to join.</p>
            @endforelse
        </div>
    @endif

    <div class="card p-5">
        <div class="flex items-center justify-between">
            <h2 class="text-white font-semibold">Your reports</h2>
            <a href="{{ route('readiness.reports.index', [$programme, 'state' => 'mine']) }}" class="text-primary-400 text-sm">All →</a>
        </div>
        <div class="mt-2 divide-y divide-dark-700">
            @forelse($myReports as $r)
                <a href="{{ route('readiness.reports.show', [$programme, $r]) }}" class="flex items-center justify-between gap-3 py-2 text-sm">
                    <span class="text-white">{{ $r->code() }} · {{ $r->title }}</span>
                    <span class="text-dark-400">{{ $r->statusLabel() }}</span>
                </a>
            @empty
                <p class="text-dark-400 text-sm">Nothing reported yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
