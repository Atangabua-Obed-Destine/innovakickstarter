@extends('layouts.app')
@section('title', $report->code() . ' · ' . $programme->name)
@section('content')
@php
    use App\Models\Readiness\Report;
    $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500';
    $flow = Report::FLOW[$report->type];
    $fileUrl = fn ($p) => route('readiness.file', [$programme, $p]);
    $isImage = fn ($p) => (bool) preg_match('/\.(png|jpe?g|webp|gif)$/i', $p);
@endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'reports'])
    <a href="{{ route('readiness.reports.index', $programme) }}" class="text-primary-400 text-sm">← All reports</a>

    <div class="card p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-dark-400 text-sm">{{ $report->code() }} · {{ Report::TYPES[$report->type] }} · {{ $report->area }}</p>
                <h2 class="text-xl font-bold text-white">{{ $report->title }}</h2>
                <p class="text-dark-400 text-xs mt-1">Reported by {{ $report->reporter?->name }} on {{ $report->created_at->format('D j M Y, H:i') }}{{ $report->assignee ? ' · assigned to ' . $report->assignee->name : '' }}</p>
            </div>
            <div class="text-right space-y-1">
                <span class="badge {{ $report->isOpen() ? 'badge-primary' : 'badge-success' }}">{{ $report->statusLabel() }}</span>
                @if($report->severity)<p class="text-sm text-white">{{ Report::SEVERITIES[$report->severity] }}</p>@endif
                @if($report->priority)<p class="text-sm text-white">{{ Report::PRIORITIES[$report->priority] }}</p>@endif
                @if($report->due_at)<p class="text-xs {{ $report->isOverdue() ? 'text-red-300' : 'text-dark-400' }}">{{ $report->type === 'incident' ? 'Written report due' : 'Fix due' }} {{ $report->due_at->format('D j M') }}{{ $report->isOverdue() ? ' · overdue' : '' }}</p>@endif
            </div>
        </div>

        <div class="text-dark-200 text-sm" style="white-space: pre-line">{{ $report->description }}</div>
        <dl class="grid gap-3 sm:grid-cols-2 text-sm">
            @foreach(['occurred_at' => 'When', 'impact' => 'Who or what was affected', 'steps' => 'Steps', 'expected' => 'Expected', 'actual' => 'What happened', 'device' => 'Phone', 'app_version' => 'App version', 'network' => 'Network', 'trip_ref' => 'Trip/order', 'provider_ref' => 'Fapshi reference'] as $f => $label)
                @if(filled($report->$f))
                    <div><dt class="text-dark-400 text-xs">{{ $label }}</dt><dd class="text-dark-200" style="white-space: pre-line">{{ $f === 'occurred_at' ? $report->occurred_at->format('D j M Y, H:i') : ($f === 'network' ? (Report::NETWORKS[$report->network] ?? $report->network) : $report->$f) }}</dd></div>
                @endif
            @endforeach
            @if($report->task)<div><dt class="text-dark-400 text-xs">Test task</dt><dd class="text-dark-200">{{ $report->task->app->name }} · day {{ $report->task->day }} · {{ $report->task->title }}</dd></div>@endif
        </dl>
        @if($report->evidence)
            <div class="flex flex-wrap gap-3">
                @foreach($report->evidence as $p)
                    <a href="{{ $fileUrl($p) }}" target="_blank" rel="noopener">
                        @if($isImage($p))<img src="{{ $fileUrl($p) }}" alt="Evidence" style="max-height: 180px; border-radius: .5rem; border: 1px solid rgba(255,255,255,.1)">@else<span class="btn btn-secondary text-sm">📎 {{ strtoupper(pathinfo($p, PATHINFO_EXTENSION)) }} file</span>@endif
                    </a>
                @endforeach
            </div>
        @endif
        @foreach(['resolution' => $report->type === 'defect' ? 'Fix / agreed workaround' : 'Decision', 'root_cause' => 'Root cause', 'actions_taken' => 'Actions taken', 'prevention' => 'How we prevent it'] as $f => $label)
            @if(filled($report->$f))<div class="p-3 rounded-lg bg-dark-800"><p class="text-dark-400 text-xs">{{ $label }}</p><p class="text-dark-200 text-sm" style="white-space: pre-line">{{ $report->$f }}</p></div>@endif
        @endforeach
    </div>

    {{-- Retest: anyone can answer when a fix is ready --}}
    @if($report->status === 'ready_for_retest')
        <div class="card p-5" style="border-color: rgba(245,158,11,.4)">
            <p class="text-white font-semibold">🔁 A fix is ready — please retest</p>
            <p class="text-dark-400 text-sm">Do the same steps again on the latest app version and tell us the result.</p>
            <form method="POST" action="{{ route('readiness.reports.update', [$programme, $report]) }}" class="mt-3 space-y-2">
                @csrf
                <textarea name="comment" rows="2" class="{{ $input }}" maxlength="5000" placeholder="What did you see? (phone, app version)"></textarea>
                <div class="flex flex-wrap gap-2">
                    <button name="status" value="closed" class="btn btn-primary text-sm">✅ Retest passed</button>
                    <button name="status" value="open" class="btn btn-secondary text-sm">❌ Still broken</button>
                </div>
            </form>
        </div>
    @endif

    @if($isLead)
        <form method="POST" action="{{ route('readiness.reports.update', [$programme, $report]) }}" class="card p-5 space-y-3">
            @csrf
            <p class="text-white font-semibold">Triage (trainers and admins)</p>
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="text-dark-300 text-sm">Status<select name="status" class="{{ $input }} mt-1">@foreach($flow as $k => $l)<option value="{{ $k }}" @selected($report->status === $k)>{{ $l }}</option>@endforeach</select></label>
                @if($report->type === 'feedback')
                    <span></span>
                @elseif($report->type === 'change')
                    <label class="text-dark-300 text-sm">Priority<select name="priority" class="{{ $input }} mt-1">@foreach(Report::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected($report->priority === $k)>{{ $l }}</option>@endforeach</select></label>
                @else
                    <label class="text-dark-300 text-sm">Severity<select name="severity" class="{{ $input }} mt-1">@foreach(Report::SEVERITIES as $k => $l)<option value="{{ $k }}" @selected($report->severity === $k)>{{ $l }}</option>@endforeach</select></label>
                @endif
                <label class="text-dark-300 text-sm">Assigned to<select name="assigned_to" class="{{ $input }} mt-1"><option value="">Nobody</option>@foreach($assignable as $u)<option value="{{ $u->id }}" @selected($report->assigned_to === $u->id)>{{ $u->name }}</option>@endforeach</select></label>
            </div>
            <label class="block text-dark-300 text-sm">{{ $report->type === 'defect' ? 'Fix, or the agreed workaround (needed to accept with a workaround)' : 'Decision / what was done' }}
                <textarea name="resolution" rows="2" class="{{ $input }} mt-1" maxlength="5000">{{ $report->resolution }}</textarea></label>
            @if($report->type === 'incident')
                <p class="text-dark-400 text-xs">The written incident report (all three needed to close it):</p>
                <textarea name="root_cause" rows="2" class="{{ $input }}" maxlength="5000" placeholder="Root cause">{{ $report->root_cause }}</textarea>
                <textarea name="actions_taken" rows="2" class="{{ $input }}" maxlength="5000" placeholder="Actions taken">{{ $report->actions_taken }}</textarea>
                <textarea name="prevention" rows="2" class="{{ $input }}" maxlength="5000" placeholder="How we prevent it from happening again">{{ $report->prevention }}</textarea>
            @endif
            <textarea name="comment" rows="2" class="{{ $input }}" maxlength="5000" placeholder="Comment for the reporter (optional)"></textarea>
            <button class="btn btn-primary text-sm">Save</button>
        </form>
    @else
        <form method="POST" action="{{ route('readiness.reports.update', [$programme, $report]) }}" class="card p-5 space-y-2">
            @csrf
            <textarea name="comment" rows="2" class="{{ $input }}" maxlength="5000" required placeholder="Add a comment or more detail"></textarea>
            <button class="btn btn-secondary text-sm">Add comment</button>
        </form>
    @endif

    <div class="card p-5">
        <p class="text-white font-semibold">History</p>
        <div class="mt-3 space-y-3">
            @foreach($report->updates as $u)
                <div class="text-sm">
                    <p class="text-dark-400 text-xs">{{ $u->user?->name ?? 'System' }} · {{ $u->created_at->format('D j M, H:i') }}</p>
                    @if($u->to_status)<p class="text-dark-200">{{ $u->from_status ? 'Status: ' . ($flow[$u->from_status] ?? $u->from_status) . ' → ' : 'Reported · ' }}{{ $flow[$u->to_status] ?? $u->to_status }}</p>@endif
                    @if($u->body)<p class="text-dark-200" style="white-space: pre-line">{{ $u->body }}</p>@endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
