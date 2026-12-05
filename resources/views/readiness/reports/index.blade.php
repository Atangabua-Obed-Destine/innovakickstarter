@extends('layouts.app')
@section('title', 'Reports · ' . $programme->name)
@section('content')
@php
    use App\Models\Readiness\Report;
    $input = 'bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm focus:border-primary-500';
    $sevColor = ['s1' => 'bg-red-500/20 text-red-300', 's2' => 'bg-amber-500/20 text-amber-300', 's3' => 'bg-dark-700 text-dark-200', 's4' => 'bg-dark-700 text-dark-400'];
@endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'reports'])

    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-wrap gap-2">
            <select name="type" class="{{ $input }}" onchange="this.form.submit()"><option value="">All types</option>@foreach(Report::TYPES as $k => $l)<option value="{{ $k }}" @selected(($filters['type'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
            <select name="severity" class="{{ $input }}" onchange="this.form.submit()"><option value="">Any severity</option>@foreach(Report::SEVERITIES as $k => $l)<option value="{{ $k }}" @selected(($filters['severity'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
            <select name="state" class="{{ $input }}" onchange="this.form.submit()">@foreach(['open' => 'Open', 'done' => 'Finished', 'mine' => 'Mine', 'all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected($filters['state'] === $k)>{{ $l }}</option>@endforeach</select>
        </form>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'defect']) }}" class="btn btn-secondary text-sm">🐞 Defect</a>
            <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'change']) }}" class="btn btn-secondary text-sm">💡 Change request</a>
            <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'incident']) }}" class="btn btn-secondary text-sm">🚨 Incident</a>
            <a href="{{ route('readiness.reports.create', [$programme, 'type' => 'feedback']) }}" class="btn btn-secondary text-sm">💬 Feedback</a>
        </div>
    </div>

    <div class="card divide-y divide-dark-700">
        @forelse($reports as $r)
            <a href="{{ route('readiness.reports.show', [$programme, $r]) }}" class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-dark-800">
                <div class="min-w-0">
                    <p class="text-white"><span class="text-dark-400">{{ $r->code() }}</span> {{ $r->title }}</p>
                    <p class="text-dark-400 text-xs mt-1">{{ Report::TYPES[$r->type] }} · {{ $r->area }} · by {{ $r->reporter?->name }} · {{ $r->created_at->diffForHumans() }}{{ $r->assignee ? ' · assigned to ' . $r->assignee->name : '' }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if($r->severity)<span class="px-2 py-1 rounded-lg text-xs {{ $sevColor[$r->severity] }}">{{ Report::SEVERITIES[$r->severity] }}</span>@endif
                    @if($r->priority)<span class="px-2 py-1 rounded-lg text-xs bg-dark-700 text-dark-200">{{ ucfirst($r->priority) }}</span>@endif
                    <span class="px-2 py-1 rounded-lg text-xs {{ $r->isOpen() ? 'bg-primary-500/20 text-primary-300' : 'bg-green-500/10 text-green-400' }}">{{ $r->statusLabel() }}</span>
                    @if($r->isOverdue())<span class="px-2 py-1 rounded-lg text-xs bg-red-500/20 text-red-300">overdue</span>@endif
                </div>
            </a>
        @empty
            <p class="p-5 text-dark-400">Nothing here.</p>
        @endforelse
    </div>
    {{ $reports->links() }}
</div>
@endsection
