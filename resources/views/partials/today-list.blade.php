{{-- The fellow's short list for today, at the top of the dashboard. @param array $today from TodayService::plan() --}}
@php $week = $today['week']; @endphp
<section id="today" class="card p-5 sm:p-6" aria-labelledby="today-title" style="border-color: color-mix(in srgb, var(--color-primary-500) 45%, transparent);">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="today-title" class="text-xl font-bold text-white">Today</h2>
            <p class="text-dark-300 text-sm mt-0.5">
                @if($today['total'] === 0)
                    Nothing is open for you right now.
                @elseif($today['left'] === 0)
                    All done. Well done, see you tomorrow! 🎉
                @else
                    {{ $today['left'] }} {{ Str::plural('thing', $today['left']) }} {{ $today['done'] ? 'left' : 'to do' }}, about {{ $today['minutes'] }} minutes
                @endif
            </p>
        </div>
        @if($today['total'])
            <p class="text-dark-300 text-sm"><span class="text-white font-semibold">{{ $today['done'] }}</span> of {{ $today['total'] }} done</p>
        @endif
    </div>

    @if(!empty($yesterday))
        <div class="mt-4">@include('partials.yesterday-note', ['yesterday' => $yesterday])</div>
    @endif

    @if($today['hold'] === 'penalty')
        <div class="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="text-red-300 font-semibold">Your progress is on hold</p>
                <p class="text-dark-200 text-sm mt-0.5">You missed the weekly bar and have a fee to settle. Until then you can learn and practise, but you can't start or submit work. If you had a serious reason, write to the team.</p>
            </div>
            <a href="{{ route('standing.show') }}" class="btn btn-primary whitespace-nowrap">See what to do</a>
        </div>
    @elseif($today['hold'] === 'team')
        @php $teamHold = app(\App\Services\SanctionService::class)->activeHold(auth()->user()); @endphp
        <div class="mt-4 rounded-xl border border-orange-500/30 bg-orange-500/10 p-4">
            <p class="text-orange-300 font-semibold">The team has put your progress on hold{{ $teamHold?->ends_at ? ' until ' . $teamHold->ends_at->format('j M Y') : '' }}</p>
            <p class="text-dark-200 text-sm mt-0.5">Reason: {{ $teamHold?->reason }} You can learn and practise, but you can't start or submit work until the hold ends. Questions? <a class="underline" href="{{ route('help.index') }}">Write to the team</a>.</p>
        </div>
    @endif

    @if($today['total'])
        <ul class="mt-4 divide-y divide-dark-700/60">
            @foreach($today['tasks'] as $task)
                <li class="flex items-start sm:items-center gap-3 sm:gap-4 py-3.5">
                    <span class="w-8 h-8 shrink-0 rounded-full flex items-center justify-center {{ $task['done'] ? 'bg-green-500/20 text-green-400 font-bold' : 'bg-dark-800 text-lg' }}" aria-hidden="true">{{ $task['done'] ? '✓' : $task['icon'] }}</span>
                    <div class="flex-1 min-w-0 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4">
                    <div class="flex-1 min-w-0">
                        <p class="font-medium {{ $task['done'] ? 'text-dark-400' : 'text-white' }}">{{ $task['title'] }}@if($task['done'])<span class="sr-only"> (done)</span>@endif</p>
                        <p class="text-dark-400 text-sm">{{ $task['note'] }}@unless($task['done']) <span class="whitespace-nowrap">About {{ $task['minutes'] }} min.</span>@endunless</p>
                    </div>
                    <a href="{{ $task['url'] }}" class="btn {{ $today['next'] && $task['key'] === $today['next']['key'] ? 'btn-primary' : 'btn-secondary' }} btn-sm self-start sm:self-auto shrink-0 whitespace-nowrap" aria-label="{{ $task['cta'] }}: {{ $task['title'] }}">{{ $task['cta'] }}</a>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if($week)
        @php
            $tone = ['met' => 'text-green-400', 'ok' => 'text-dark-200', 'tight' => 'text-amber-300', 'missed' => 'text-red-300'][$week['state']];
            $until = $week['days_left'] === 1 ? 'Today is the last day' : $week['days_left'] . ' days left';
        @endphp
        <div class="mt-3 pt-4 border-t border-dark-700/60 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <p class="text-sm {{ $tone }}">
                @switch($week['state'])
                    @case('met') 📏 Weekly bar: done for this week. @break
                    @case('ok') 📏 This week you still need {{ $week['text'] }}. {{ $until }}. @break
                    @case('tight') ⚠️ You still need {{ $week['text'] }} this week. {{ $until }}. Missing it means {{ $week['stake'] }}. @break
                    @case('missed') ⚠️ This week's bar can't be met any more. That means {{ $week['stake'] }}. If you had a serious reason, tell the team now. @break
                @endswitch
            </p>
            @if($week['state'] === 'missed')
                <a href="{{ route('help.index') }}" class="text-primary-400 hover:text-primary-300 text-sm whitespace-nowrap">Write to the team →</a>
            @else
                <a href="{{ route('standing.show') }}" class="text-primary-400 hover:text-primary-300 text-sm whitespace-nowrap">My weekly bar →</a>
            @endif
        </div>
    @endif
</section>
