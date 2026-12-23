{{-- Questions of a lesson with what the fellow answered, for the reviewer and for the fellow. @param array $answers from App\Support\LessonAnswers::pack() --}}
<div class="bg-dark-800 rounded-lg p-4 text-sm space-y-5">
    @foreach($answers as $part)
        @php $open = collect($part['items'])->filter(fn ($i) => ($i['text'] ?? null) === null)->count(); @endphp
        <div>
            <p class="text-white font-semibold">{{ $part['title'] }}@if($open) <span class="text-dark-500 font-normal">{{ count($part['items']) - $open }} of {{ count($part['items']) }} answered</span>@endif</p>
            <ol class="mt-2 space-y-3" style="list-style: none; padding: 0;">
                @foreach($part['items'] as $i)
                    <li>
                        <p class="text-dark-400">{{ count($part['items']) > 1 ? $i['n'] . '. ' : '' }}{{ $i['q'] }}</p>
                        <p class="text-dark-200 mt-1" style="overflow-wrap: anywhere;">@isset($i['rate'])<b>{{ $i['rate'] }} of 5.</b> @endisset @if($i['text'] ?? null){!! nl2br(e($i['text'])) !!}@else<span class="text-dark-500 italic">No answer</span>@endif</p>
                    </li>
                @endforeach
            </ol>
        </div>
    @endforeach
</div>
