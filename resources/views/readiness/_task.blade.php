{{-- One test task with its form. Expects $task, $programme, $done (bool). --}}
@php $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500'; @endphp
<div class="p-4 rounded-lg bg-dark-800" x-data="{ open: {{ $done ? 'false' : 'true' }}, result: '' }">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <p class="text-dark-400 text-xs">{{ $task->app->is_play ? 'Day ' . $task->day : strtoupper($task->key) }}{{ $task->involves_payment ? ' · 💳 real Mobile Money payment' : '' }}</p>
            <p class="text-white font-medium">{{ $done ? '✅ ' : '' }}{{ $task->title }}</p>
        </div>
        @if($done)<button type="button" class="text-primary-400 text-xs" @click="open = !open" x-text="open ? 'Hide' : 'Do it again'"></button>@endif
    </div>
    <div x-show="open" x-cloak>
        @if($task->steps)<div class="lesson-md readiness-md text-sm mt-2">{!! Str::markdown($task->steps, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>@endif
        @if($task->expected)<p class="text-sm mt-2"><span class="text-primary-300">What should happen:</span> <span class="text-dark-300">{{ $task->expected }}</span></p>@endif

        @if($task->kind === 'survey')
            <form method="POST" action="{{ route('readiness.testing.run', [$programme, $task]) }}" class="mt-3 space-y-2">
                @csrf
                <label class="block text-dark-300 text-sm">Overall, how good is the app? (1 = poor, 5 = excellent)
                    <select name="rating" class="{{ $input }} mt-1" required><option value="">Choose…</option>@for($i = 5; $i >= 1; $i--)<option value="{{ $i }}">{{ $i }}</option>@endfor</select>
                </label>
                <textarea name="overall" rows="3" class="{{ $input }}" required maxlength="3000" placeholder="Your overall feedback after 14 days"></textarea>
                <textarea name="problems" rows="3" class="{{ $input }}" required maxlength="3000" placeholder="Your top three problems (most serious first)"></textarea>
                <textarea name="liked" rows="2" class="{{ $input }}" maxlength="3000" placeholder="What you liked"></textarea>
                <button class="btn btn-primary text-sm">Send survey</button>
            </form>
        @else
            <form method="POST" action="{{ route('readiness.testing.run', [$programme, $task]) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                @csrf
                <div class="flex flex-wrap gap-2">
                    @foreach(['pass' => '✅ It worked', 'fail' => '❌ It did not work', 'blocked' => '⛔ I could not try'] as $k => $label)
                        <label class="px-3 py-2 rounded-lg text-sm cursor-pointer" :class="result === '{{ $k }}' ? 'bg-primary-600 text-white' : 'bg-dark-700 text-dark-300'">
                            <input type="radio" name="result" value="{{ $k }}" x-model="result" class="sr-only" required> {{ $label }}
                        </label>
                    @endforeach
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <input name="device" class="{{ $input }}" maxlength="120" placeholder="Phone and Android version (e.g. Tecno Spark 10, Android 13)">
                    <select name="network" class="{{ $input }}"><option value="">Network…</option>@foreach(\App\Models\Readiness\TestRun::NETWORKS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                </div>
                <textarea name="note" rows="2" class="{{ $input }}" maxlength="3000" :required="result && result !== 'pass'" :placeholder="result && result !== 'pass' ? 'What happened? (required)' : 'Anything worth noting? (optional)'"></textarea>
                <input type="file" name="evidence" accept="image/*,video/mp4,application/pdf" class="text-dark-300 text-sm">
                <p class="text-dark-500 text-xs" x-show="result && result !== 'pass'">After saving you'll describe the problem as a defect, so it gets fixed.</p>
                <button class="btn btn-primary text-sm">Save result</button>
            </form>
        @endif
    </div>
</div>
