@extends('layouts.app')
@section('title', $module->title)
@section('content')
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'home'])

    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <a href="{{ route('readiness.home', ['p' => $programme->id]) }}" class="text-primary-400">← {{ $role->name }}</a>
        @php $idx = $siblings->search(fn ($s) => $s->id === $module->id); @endphp
        <div class="flex gap-3">
            @if($idx > 0)<a class="text-dark-300 hover:text-white" href="{{ route('readiness.module', [$programme, $siblings[$idx - 1]->id]) }}">← Previous</a>@endif
            @if($idx !== false && $idx < $siblings->count() - 1)<a class="text-dark-300 hover:text-white" href="{{ route('readiness.module', [$programme, $siblings[$idx + 1]->id]) }}">Next →</a>@endif
        </div>
    </div>

    <div class="card p-6">
        <h2 class="text-xl font-bold text-white">{{ $module->title }}</h2>
        @if($module->summary)<p class="text-dark-300 mt-1">{{ $module->summary }}</p>@endif
        @if($module->minutes)<p class="text-dark-500 text-xs mt-1">About {{ $module->minutes }} minutes</p>@endif

        @if($module->video_url && preg_match('~(?:youtu\.be/|v=|embed/)([A-Za-z0-9_-]{11})~', $module->video_url, $yt))
            <div class="mt-4" style="position: relative; padding-top: 56.25%; border-radius: .75rem; overflow: hidden;">
                <iframe src="https://www.youtube-nocookie.com/embed/{{ $yt[1] }}" title="{{ $module->title }}" style="position: absolute; inset: 0; width: 100%; height: 100%; border: 0;" allow="accelerometer; encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe>
            </div>
        @endif

        <div class="lesson-md readiness-md mt-5">{!! $body !!}</div>

        @if($member && $questions->isEmpty())
            <form method="POST" action="{{ route('readiness.module.read', [$programme, $module]) }}" class="mt-5">
                @csrf
                <button class="btn btn-primary" @disabled($progress?->read_at)>{{ $progress?->read_at ? '✅ Read' : 'I have read this' }}</button>
            </form>
        @endif
    </div>

    @if($questions->isNotEmpty())
        <div class="card p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-white font-semibold text-lg">Check your understanding</h3>
                <p class="text-dark-400 text-sm">Pass mark {{ $module->pass_mark }}%@if($progress?->attempts) · best {{ $progress->best_score }}% · {{ $progress->attempts }} {{ Str::plural('try', $progress->attempts) }}@endif
                    @if($progress?->passed_at) · <span class="text-green-400">✅ passed</span>@endif</p>
            </div>
            <form method="POST" action="{{ route('readiness.module.quiz', [$programme, $module]) }}" class="mt-4 space-y-5">
                @csrf
                @foreach($questions as $n => $q)
                    @php $r = $results['results'][$q->id] ?? null; @endphp
                    <div class="p-4 rounded-lg bg-dark-800">
                        <p class="text-white">{{ $n + 1 }}. {{ $q->question }}</p>
                        <div class="mt-2 space-y-2">
                            @foreach($q->options as $i => $opt)
                                @php $chosen = $r && $r['chosen'] === $i; @endphp
                                <label class="flex items-start gap-2 p-2 rounded-lg cursor-pointer {{ $r && $i === $r['answer_index'] && $chosen ? 'bg-green-500/10' : ($chosen ? 'bg-red-500/10' : 'hover:bg-dark-700') }}">
                                    <input type="radio" name="answers[{{ $q->id }}]" value="{{ $i }}" class="mt-1" @checked($chosen) required>
                                    <span class="text-dark-200 text-sm">{{ $opt }}</span>
                                </label>
                            @endforeach
                        </div>
                        @if($r)
                            <p class="text-sm mt-2 {{ $r['correct'] ? 'text-green-400' : 'text-red-300' }}">{{ $r['correct'] ? '✅ Right.' : '❌ Not quite.' }} @if($r['explanation'])<span class="text-dark-300">{{ $r['explanation'] }}</span>@endif</p>
                        @endif
                    </div>
                @endforeach
                @if($member)<button class="btn btn-primary">{{ $results ? 'Try again' : 'Check my answers' }}</button>@endif
            </form>
        </div>
    @endif

    @if($checklist->isNotEmpty())
        <div class="card p-6">
            <h3 class="text-white font-semibold">☑️ Now do it for real</h3>
            <p class="text-dark-400 text-sm mt-1">Use the training accounts only — never a real customer, driver or payment outside the test rules.</p>
            <div class="mt-3 space-y-3">@foreach($checklist as $row)@include('readiness._check', ['row' => $row])@endforeach</div>
        </div>
    @endif
</div>
@include('readiness._md-style')
@endsection
