{{--
    Questions one at a time, inside a component from resources/js/portal/ask.js that has questions, answers, n, say() and check().
    @param string $button what the last button says (an Alpine expression)
    @param bool|null $html the questions and options are HTML made on the server; a question then also has a label
--}}
<div>
    <div class="quizz__dots">
        <template x-for="(x, i) in questions" :key="x.key"><button type="button" :class="{ 'is-now': i === n, 'is-set': said(x) }" :aria-label="`Question ${i + 1}${said(x) ? ', answered' : ''}`" :aria-current="i === n" @click="n = i"></button></template>
    </div>
    <template x-for="(x, i) in questions" :key="x.key"><div x-show="i === n">
        <p class="faint quizz__n" x-text="`Question ${i + 1} of ${questions.length}`{{ !empty($html) ? ' + (x.label ? `: ${x.label.toLowerCase()}` : ``)' : '' }}"></p>
        @if(!empty($html))<div class="quizz__q lesson-md" x-html="x.question"></div>@else<h2 class="quizz__q" x-html="$code(x.question)"></h2>@endif
        <div class="quizz__o {{ !empty($html) ? 'quizz__o--one' : '' }}"><template x-for="(o, k) in x.options" :key="k"><button type="button" class="opt" :class="answers[x.key] === k && 'is-on'" :aria-pressed="answers[x.key] === k" @click="say(k)"><i x-text="'ABCDEF'[k]"></i>@if(!empty($html))<span class="lesson-md" x-html="o"></span>@else<span x-html="$code(o)"></span>@endif</button></template></div>
    </div></template>
    <p class="tells is-no" x-show="error" x-cloak>@include('portal.i', ['i' => 'alert'])<span x-text="error"></span></p>
    <div class="quizz__low">
        <button type="button" class="b" x-show="n > 0" @click="n--">Back</button>
        <span class="faint only-wide" x-show="!all">Press A, B, C or D, or click an answer.</span>
        <button type="button" class="b b--main" x-show="all" x-cloak :disabled="busy" @click="check()" x-text="busy ? 'One moment' : {{ $button }}"></button>
    </div>
</div>
