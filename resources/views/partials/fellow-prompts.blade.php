{{-- Guide for this page ("?" in the header, or by itself on the first visit) and the once-a-day "today" window.
     Never more than one window per page, and never opened or ticked while an admin views the account. --}}
@php
    $promptUser = auth()->user();
    $promptRoute = request()->route()?->getName();
    $guide = \App\Support\PageGuides::for($promptRoute);
    $opened = $guide && !session()->has('impersonate_original_id')
        ? app(\App\Services\FellowPromptService::class)->open($promptUser, $promptRoute, (request()->attributes->get('activeTrack') ?? $promptUser->activeTrack())?->track)
        : null;
@endphp
@if($guide)
    <div x-data="{ open: {{ ($opened['type'] ?? null) === 'guide' ? 'true' : 'false' }} }" x-show="open" x-cloak
         @page-guide.window="open = true; $nextTick(() => $refs.ok.focus())" @keydown.escape.window="open = false"
         class="fixed inset-0 z-[55] flex items-end sm:items-center justify-center p-3 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="page-guide-title">
        <div class="absolute inset-0 bg-black/70" @click="open = false"></div>
        <div class="relative w-full max-w-lg rounded-2xl border border-dark-600 bg-dark-900 p-5 sm:p-6 shadow-2xl max-h-[88vh] overflow-y-auto">
            <h2 id="page-guide-title" class="text-xl font-bold text-white">{{ $guide['title'] }}</h2>
            <ul class="mt-4 space-y-4">
                @foreach($guide['steps'] as $step)
                    <li class="flex gap-3">
                        <span class="w-9 h-9 shrink-0 rounded-lg bg-dark-800 flex items-center justify-center text-lg" aria-hidden="true">{{ $step['icon'] }}</span>
                        <div>
                            <p class="text-white font-medium">{{ $step['title'] }}</p>
                            <p class="text-dark-300 text-sm leading-relaxed">{{ $step['text'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-6 flex items-center justify-between gap-3">
                <p class="text-dark-400 text-xs">Press <span class="text-dark-200 font-semibold">?</span> at the top to see this again.</p>
                <button type="button" x-ref="ok" class="btn btn-primary whitespace-nowrap" @click="open = false">Got it</button>
            </div>
        </div>
    </div>
@endif
@if(($opened['type'] ?? null) === 'today')
    @php
        $plan = $opened['plan'];
        $hour = (int) now('Africa/Douala')->format('G');
        $hello = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $openTasks = array_filter($plan['tasks'], fn ($t) => !$t['done']);
        $week = $plan['week'];
    @endphp
    <div x-data="{ open: true }" x-show="open" @keydown.escape.window="open = false"
         class="fixed inset-0 z-[55] flex items-end sm:items-center justify-center p-3 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="today-window-title">
        <div class="absolute inset-0 bg-black/70" @click="open = false"></div>
        <div class="relative w-full max-w-md rounded-2xl border border-dark-600 bg-dark-900 p-5 sm:p-6 shadow-2xl max-h-[88vh] overflow-y-auto">
            <h2 id="today-window-title" class="text-xl font-bold text-white">{{ $hello }}, {{ explode(' ', trim($promptUser->name))[0] }}</h2>
            @if(!empty($opened['yesterday']))
                <div class="mt-3">@include('partials.yesterday-note', ['yesterday' => $opened['yesterday']])</div>
            @endif
            <p class="text-dark-300 {{ empty($opened['yesterday']) ? 'mt-1' : 'mt-4' }}">{{ $plan['left'] }} {{ Str::plural('thing', $plan['left']) }} for today, about {{ $plan['minutes'] }} minutes.</p>
            <ul class="mt-4 space-y-2.5">
                @foreach($openTasks as $task)
                    <li class="flex gap-3 text-dark-100"><span aria-hidden="true">{{ $task['icon'] }}</span><span>{{ $task['title'] }}</span></li>
                @endforeach
            </ul>
            @if($plan['hold'] === 'penalty')
                <p class="mt-4 rounded-lg bg-red-500/10 text-red-300 text-sm p-3">Your progress is on hold because of an unpaid weekly-bar fee. <a class="underline" href="{{ route('standing.show') }}">See what to do</a></p>
            @elseif($week && in_array($week['state'], ['tight', 'missed'], true))
                <p class="mt-4 rounded-lg bg-amber-500/10 text-amber-200 text-sm p-3">
                    @if($week['state'] === 'tight')
                        Weekly bar: you still need {{ $week['text'] }} this week. Missing it means {{ $week['stake'] }}.
                    @else
                        This week's bar can't be met any more. If you had a serious reason, <a class="underline" href="{{ route('help.index') }}">tell the team now</a>.
                    @endif
                </p>
            @endif
            <div class="mt-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <button type="button" class="btn btn-secondary" @click="open = false">Later</button>
                <a href="{{ $plan['next']['url'] }}" class="btn btn-primary">Start with the first one</a>
            </div>
        </div>
    </div>
@endif
