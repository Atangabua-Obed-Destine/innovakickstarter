@extends('layouts.app')
@section('title', 'New report · ' . $programme->name)
@section('content')
@php
    use App\Models\Readiness\Report;
    $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500';
    $task = $run?->task;
@endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'reports'])

    <form method="POST" action="{{ route('readiness.reports.store', $programme) }}" enctype="multipart/form-data" class="card p-6 space-y-4" x-data="{ type: @js(old('type', $type)) }">
        @csrf
        @if($run)<input type="hidden" name="run_id" value="{{ $run->id }}">@endif
        <div class="flex flex-wrap gap-2">
            @foreach(['defect' => '🐞 Defect: it doesn\'t work as described', 'change' => '💡 Change request: it works, but should work differently', 'incident' => '🚨 Incident: affected money, safety or many people', 'feedback' => '💬 Feedback or question'] as $k => $label)
                <label class="px-3 py-2 rounded-lg text-sm cursor-pointer" :class="type === '{{ $k }}' ? 'bg-primary-600 text-white' : 'bg-dark-700 text-dark-300'">
                    <input type="radio" name="type" value="{{ $k }}" x-model="type" class="sr-only"> {{ $label }}
                </label>
            @endforeach
        </div>
        <p x-show="type === 'incident'" class="p-3 rounded-lg bg-red-500/10 text-red-300 text-sm">Report it here <b>and call the test lead now</b>. Do not trigger a real emergency to test safety features.</p>
        @if($task)<p class="text-dark-400 text-sm">From your test task: <span class="text-white">{{ $task->app->name }} · day {{ $task->day }} · {{ $task->title }}</span></p>@endif

        <label class="block text-dark-300 text-sm">Short title
            <input name="title" class="{{ $input }} mt-1" required maxlength="200" value="{{ old('title') }}" placeholder="e.g. 'Payment shows twice after the network comes back'">
        </label>
        <div class="grid gap-3 sm:grid-cols-2">
            @if($components->isNotEmpty())
                @php $guess = old('component_id', $componentId ?? $components->firstWhere('test_app_key', $task?->app->key)?->id); @endphp
                <label class="block text-dark-300 text-sm" x-data="{ v: @js((string) $guess) }">Which part of the system?
                    <select name="component_id" class="{{ $input }} mt-1" x-model="v">
                        @foreach($components as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                        <option value="">Not sure / the whole system</option>
                    </select>
                    <input type="hidden" name="area" value="Whole system" :disabled="v !== ''">
                </label>
            @else
                <label class="block text-dark-300 text-sm">Where?
                    <select name="area" class="{{ $input }} mt-1" required>
                        @foreach($areas as $a)<option @selected(old('area', $task?->app->name) === $a)>{{ $a }}</option>@endforeach
                    </select>
                </label>
            @endif
            <label class="block text-dark-300 text-sm" x-show="type === 'defect' || type === 'incident'">How serious?
                <select name="severity" class="{{ $input }} mt-1" :required="type === 'defect' || type === 'incident'" :disabled="type !== 'defect' && type !== 'incident'">
                    <option value="">Choose…</option>
                    @foreach(Report::SEVERITIES as $k => $l)<option value="{{ $k }}" @selected(old('severity', $severity) === $k)>{{ $l }} — {{ Report::SEVERITY_HELP[$k] }}</option>@endforeach
                </select>
            </label>
            <label class="block text-dark-300 text-sm" x-show="type === 'change'" x-cloak>How important?
                <select name="priority" class="{{ $input }} mt-1" :required="type === 'change'" :disabled="type !== 'change'">
                    <option value="">Choose…</option>
                    @foreach(Report::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected(old('priority') === $k)>{{ $l }}</option>@endforeach
                </select>
            </label>
        </div>

        <label class="block text-dark-300 text-sm"><span x-text="type === 'change' ? 'What should change, and why? (who benefits)' : (type === 'incident' ? 'What happened?' : (type === 'feedback' ? 'Your feedback or question' : 'What is wrong?'))"></span>
            <textarea name="description" rows="4" class="{{ $input }} mt-1" required maxlength="5000">{{ old('description', $run?->note) }}</textarea>
        </label>

        <div x-show="type === 'incident'" x-cloak class="grid gap-3 sm:grid-cols-2">
            <label class="block text-dark-300 text-sm">When did it happen?
                <input type="datetime-local" name="occurred_at" class="{{ $input }} mt-1" value="{{ old('occurred_at') }}" max="{{ now()->format('Y-m-d\TH:i') }}" :required="type === 'incident'" :disabled="type !== 'incident'">
            </label>
            <label class="block text-dark-300 text-sm">Who or what was affected? (people, money, how many)
                <textarea name="impact" rows="2" class="{{ $input }} mt-1" maxlength="3000" :required="type === 'incident'" :disabled="type !== 'incident'">{{ old('impact') }}</textarea>
            </label>
        </div>

        <div x-show="type === 'defect' || type === 'incident'" class="space-y-3">
            <label class="block text-dark-300 text-sm">Steps to make it happen again
                <textarea name="steps" rows="3" class="{{ $input }} mt-1" maxlength="5000" placeholder="1. Open… 2. Tap… 3. …">{{ old('steps', $task?->steps) }}</textarea>
            </label>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-dark-300 text-sm">What should have happened
                    <textarea name="expected" rows="2" class="{{ $input }} mt-1" maxlength="3000">{{ old('expected', $task?->expected) }}</textarea>
                </label>
                <label class="block text-dark-300 text-sm">What actually happened
                    <textarea name="actual" rows="2" class="{{ $input }} mt-1" maxlength="3000">{{ old('actual') }}</textarea>
                </label>
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
                <input name="device" class="{{ $input }}" maxlength="120" value="{{ old('device', $run?->device) }}" placeholder="Phone and Android version">
                <input name="app_version" class="{{ $input }}" maxlength="40" value="{{ old('app_version') }}" placeholder="App version (Settings › About)">
                <select name="network" class="{{ $input }}"><option value="">Network…</option>@foreach(Report::NETWORKS as $k => $l)<option value="{{ $k }}" @selected(old('network', $run?->network) === $k)>{{ $l }}</option>@endforeach</select>
                <input name="trip_ref" class="{{ $input }}" maxlength="80" value="{{ old('trip_ref') }}" placeholder="Trip or order number">
                <input name="provider_ref" class="{{ $input }}" maxlength="120" value="{{ old('provider_ref') }}" placeholder="Fapshi reference (if money was involved)">
            </div>
        </div>

        <label class="block text-dark-300 text-sm">Screenshots or a screen recording (up to 5 files)
            <input type="file" name="evidence[]" multiple accept="image/*,video/mp4,application/pdf" class="block mt-1 text-dark-300 text-sm">
        </label>
        @if($run?->evidence_path)<p class="text-dark-500 text-xs">The file you attached to the test task is included.</p>@endif
        <p class="text-dark-500 text-xs">Never include passwords or a real customer's personal details.</p>
        <button class="btn btn-primary">Send report</button>
    </form>
</div>
@endsection
