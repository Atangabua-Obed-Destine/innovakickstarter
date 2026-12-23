{{--
    The box under a question of the lesson. It is kept while the fellow types (resources/js/portal/answers.js) and the
    question ticks itself. Used in the steps and on the page that sends the work.
    @param string $key    the step it belongs to
    @param string $asks   answer | rating
    @param string $name   how the step is called ("Part 2, question 3"), for screen readers
    @param bool $dunno    "I don't know" is welcome here
    @param bool $alone    without AI or a search: the working is what counts
    @param bool $next     there is a next question to go to (in the lesson)
--}}
@php $rating = $asks === 'rating'; @endphp
<div class="reply {{ $rating ? 'reply--rate' : '' }}" x-show="cfg.answers.open" x-cloak>
    @if($rating)
        <div class="reply__rate" role="radiogroup" aria-label="{{ $name }}: from 1, never done it, to 5, I could teach it">
            @foreach(\App\Support\LessonAnswers::RATES as $n => $says)<button type="button" role="radio" :aria-checked="ans['{{ $key }}'].rate === {{ $n }} ? 'true' : 'false'" :class="ans['{{ $key }}'].rate === {{ $n }} && 'is-on'" aria-label="{{ $n }}: {{ $says }}" @click="rated('{{ $key }}', {{ $n }})">{{ $n }}</button>@endforeach
            <span aria-hidden="true" x-text="{{ Js::from((object) \App\Support\LessonAnswers::RATES) }}[ans['{{ $key }}'].rate] ?? '1: never done it. 5: I could teach it.'"></span>
        </div>
    @endif
    <textarea class="field" rows="{{ $rating ? 1 : 3 }}" maxlength="{{ \App\Support\LessonAnswers::MAX }}" x-model="ans['{{ $key }}'].text" @input="wrote('{{ $key }}')" @focus="writing = '{{ $key }}'" @if($next) @keydown.ctrl.enter="next('{{ $key }}', $el)" @endif
        aria-label="Your answer to {{ $name }}" placeholder="{{ $rating ? 'One sentence that shows it' : ($alone ? 'Answer, and how you got it' : 'Write your answer here') }}"></textarea>
    <p class="reply__need" x-show="need === '{{ $key }}'" x-cloak role="alert" @if($rating) x-text="ans['{{ $key }}'].rate ? 'Add one sentence that shows it.' : 'Tap a number first.'" @endif>@unless($rating){{ $dunno ? 'Write something first. "I don\'t know" is fine here.' : 'Write your answer first.' }}@endunless</p>
    <div class="reply__low">
        @if($next)<button type="button" class="b b--s reply__next" @click="next('{{ $key }}', $el)">Next @include('portal.i', ['i' => 'arrow', 'ic' => 'i-go'])</button>@endif
        @if($dunno && !$rating)<button type="button" class="chip" x-show="!ans['{{ $key }}'].text.trim()" @click="dontKnow('{{ $key }}')">I don't know yet</button>@endif
        <span class="reply__said" :class="said['{{ $key }}'] === 'away' && 'is-away'" role="status" x-text="saying('{{ $key }}')"></span>
        <button type="button" class="text-link" x-show="said['{{ $key }}'] === 'away'" x-cloak @click="keepAnswer('{{ $key }}')">Try again</button>
    </div>
</div>
<p class="reply__read" x-show="!cfg.answers.open && brief('{{ $key }}')" x-cloak x-text="brief('{{ $key }}')"></p>
