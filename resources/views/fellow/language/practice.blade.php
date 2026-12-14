@extends('layouts.app')
@section('title', "Today's words")
@section('content')
@include('fellow.language._styles')
@php
    $typeLabels = ['meaning' => 'What it means', 'context' => 'Use it right', 'pick' => 'Pick the right word', 'confuse' => "Don't mix them up", 'polish' => 'Say it like a pro'];
@endphp
<div class="max-w-2xl mx-auto space-y-5" x-data="wordPractice(@js($items))">
    <div>
        <a href="{{ route('language.index') }}" class="text-primary-400 text-sm">← Speak like a pro</a>
        <h1 class="text-2xl font-bold text-white mt-1">🔤 Today's words</h1>
        <p class="text-dark-400 mt-1">Each time a word comes back, the question goes one step deeper: what it means, how to use it, when to choose it, and how a professional says it.</p>
    </div>

    <template x-if="items.length && i < items.length">
        <div class="space-y-4">
            <div class="flex gap-2">
                <template x-for="(it, n) in items" :key="n"><span class="sp-bar" style="flex: 1; height: 5px;"><span :style="'width:' + (n < i || (n === i && result) ? 100 : 0) + '%'"></span></span></template>
            </div>
            <div class="sp-card sp-card-accent">
                <div class="flex items-center justify-between gap-2">
                    <p class="sp-type" x-text="labels[item().type] + ' · ' + item().term"></p>
                    <span class="sp-pill" :class="item().state === 'new' ? 'sp-pill-new' : 'sp-pill-todo'" x-text="item().state === 'new' ? 'new word' : 'coming back'"></span>
                </div>
                <div class="lesson-md text-white mt-2" style="font-size: 1rem;" x-html="item().question_html"></div>
                <div class="space-y-2 mt-4">
                    <template x-for="(opt, n) in item().options_html" :key="n">
                        <button type="button" class="sp-opt" :disabled="!!result || busy" @click="picked = n" :aria-pressed="picked === n"
                                :class="result ? (n === result.answer_index ? 'is-right' : (n === picked ? 'is-wrong' : '')) : (n === picked ? 'is-picked' : '')">
                            <span class="text-dark-400 text-sm" x-text="String.fromCharCode(65 + n) + '.'"></span>
                            <span class="lesson-md text-sm" x-html="opt"></span>
                        </button>
                    </template>
                </div>
                <div class="mt-4" x-show="!result">
                    <button type="button" class="btn btn-primary" :disabled="picked === null || busy" @click="answer()"
                            x-text="busy ? 'Checking…' : (picked === null ? 'Choose an answer' : 'Check answer')"></button>
                </div>
                <p class="text-amber-300 text-sm mt-3" x-show="error" x-text="error"></p>

                <template x-if="result">
                    <div class="mt-4 space-y-3">
                        <p class="font-semibold" :class="result.correct ? 'text-green-400' : 'text-amber-300'"
                           x-text="result.correct ? (result.became_owned ? '🎉 Right, and “' + item().term + '” is now one of your words!' : 'Right! It comes back in ' + days(result.next_due) + ', one step deeper.') : 'Not this time. Read the card: it comes back tomorrow.'"></p>
                        <div class="lesson-md text-dark-200 text-sm" x-show="result.explanation_html" x-html="result.explanation_html"></div>
                        <div class="sp-word">
                            <p class="text-white font-semibold" x-text="item().card.term"></p>
                            <p class="sp-muted mt-1" x-text="item().card.definition"></p>
                            <dl>
                                <template x-if="item().card.use_when"><div><dt>When to use it</dt><dd x-text="item().card.use_when"></dd></div></template>
                                <template x-if="item().card.pro_says"><div><dt>How a professional says it</dt><dd class="sp-quote sp-quote-strong" x-text="'“' + item().card.pro_says + '”'"></dd></div></template>
                                <template x-if="item().card.mistake"><div><dt>Common mistake</dt><dd class="sp-quote sp-quote-weak" x-text="item().card.mistake"></dd></div></template>
                            </dl>
                        </div>
                        <button type="button" class="btn btn-primary" @click="next()" x-text="i + 1 < items.length ? 'Next word' : 'Finish'"></button>
                    </div>
                </template>
            </div>
        </div>
    </template>

    <template x-if="!items.length || i >= items.length">
        <div class="sp-card sp-card-accent text-center space-y-3">
            <p class="text-4xl">✅</p>
            <p class="text-white font-semibold text-lg">Today's words are done.</p>
            <p class="sp-muted" x-show="items.length" x-text="right + ' of ' + items.length + ' right' + (owned ? ' · ' + owned + ' new word' + (owned > 1 ? 's' : '') + ' owned' : '') + '.'"></p>
            <p class="sp-muted">You own {{ $growth['owned'] }} of {{ $growth['total'] }} words so far. Come back tomorrow: little and often is how words become yours.</p>
            <div class="flex flex-wrap justify-center gap-2">
                <a href="{{ route('language.index') }}" class="btn btn-secondary">See your growth</a>
                <a href="{{ route('language.words') }}" class="btn btn-secondary">Word bank</a>
            </div>
        </div>
    </template>
</div>

<script>
function wordPractice(items) {
    return {
        items, i: 0, result: null, picked: null, busy: false, error: '', right: 0, owned: 0,
        labels: @json($typeLabels),
        item() { return this.items[this.i]; },
        days(d) { if (!d) return 'a few days'; const n = Math.round((new Date(d) - new Date(new Date().toDateString())) / 864e5); return n <= 1 ? '1 day' : n + ' days'; },
        // A tap only selects (it can be changed); "Check answer" submits it.
        async answer() {
            const n = this.picked;
            if (n === null || this.result || this.busy) return;
            this.busy = true; this.error = '';
            try {
                const r = await fetch(this.item().url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body: JSON.stringify({ option: n }) });
                const d = await r.json();
                if (!r.ok) throw new Error(d.message || 'Try again.');
                this.result = d; if (d.correct) this.right++; if (d.became_owned) this.owned++;
            } catch (e) { this.error = e.message || 'No connection. Try again.'; }
            this.busy = false;
        },
        next() { this.i++; this.result = null; this.picked = null; window.scrollTo({ top: 0, behavior: 'smooth' }); },
    };
}
</script>
@endsection
