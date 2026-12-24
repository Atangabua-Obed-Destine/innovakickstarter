{{-- The program, run while it is typed --}}
<section class="ws__code box" aria-label="Your program" x-show="screen === 'step'">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'code']){{ $workshop['file'] }}</span>
        <button type="button" x-show="trace === null" :disabled="!long" @click="walk(0)">Line by line</button>
        <button type="button" x-show="trace === null" @click="again()" :disabled="!changed">Start this step again</button></div>
    <div class="ws__scroll" x-ref="scroll"><div class="ws__paper">
        <div class="ws__ink" x-ref="ink" aria-hidden="true" x-html="ink"></div>
        <textarea x-ref="ed" :value="code" @input="wrote($event)" @keydown.enter="if (!$event.ctrlKey && !$event.metaKey) enter($event)" @focus="typing = true; if (trace !== null) halt()" @blur="away()"
            spellcheck="false" autocapitalize="off" autocomplete="off" autocorrect="off" wrap="soft" aria-label="Your Python program"></textarea>
    </div></div>
    <div class="ws__words" :class="trace !== null && 'is-walk'"><b x-text="trace === null ? 'In words' : walked"></b><p x-html="words ? tagged(words) : 'Choose a line to read what it does.'" :class="!words && 'faint'" :aria-live="trace === null ? 'off' : 'polite'"></p>
        <p class="ws__now" x-show="trace !== null && now" x-cloak><small>It prints</small> <span x-text="now"></span></p>
        <div class="ws__walk" x-show="trace !== null" x-cloak><button type="button" class="b" @click="walk(-1)" :disabled="trace === 0">Back</button><button type="button" class="b b--main" @click="walk(1)" x-text="walkEnds ? 'Done' : 'Next line'"></button><button type="button" class="text-link" @click="halt()" x-show="!walkEnds">Stop</button></div></div>
</section>

{{-- At the end: the same program for the next customer --}}
<div class="ws__work" x-show="screen === 'end'">
    @isset($workshop['end']['form'])@php $form = $workshop['end']['form']; @endphp
    <template x-if="fields.length"><section class="ws__form box"><h2>{{ $form['title'] }}</h2><p>{{ $form['says'] }}</p>
        <div class="ws__fields"><template x-for="f in fields" :key="f.name"><label><span x-text="f.label"></span><input class="field" type="text" maxlength="60" x-model="form[f.name]" @input="serve()" autocomplete="off" autocapitalize="off" spellcheck="false"></label></template></div>
        <div class="chips">@foreach($form['names'] as $n => $name)<button type="button" class="chip" @click="other({{ $n }})">{{ $name }}</button>@endforeach</div>
        <p class="ws__later" x-show="fault || look" x-cloak x-text="fault ? {{ Js::from($form['stops']) }} : look"></p></section></template>
    @endisset
    <section class="ws__mine box"><h2>Your program</h2><pre class="ws__whole" x-html="screen === 'end' ? colour(code.trimEnd()) : ''" tabindex="0" aria-label="Your whole program"></pre></section>
</div>

<div class="ws__side">
    {{-- What it prints --}}
    <section class="ws__prints box" aria-label="What it prints" x-ref="answer" :class="stale && 'is-stale'">
        <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'paper'])What it prints</span><span class="ws__half" x-show="half && !fault && trace === null" x-cloak x-text="'Line ' + half + ' is not complete yet'"></span></div>
        <div class="ws__roll">
            <div class="ws__receipt" x-show="paper.length" x-cloak><template x-for="(l, i) in paper" :key="i"><p :class="l.on && 'is-on'" x-text="l.text || ' '"></p></template></div>
            <div class="ws__stops" x-show="fault" x-cloak role="status"><b x-text="fault ? 'Python stops in line ' + fault.line : ''"></b><code x-show="fault?.text" x-text="fault?.text"></code><p x-show="!meant" x-html="fault ? tagged(fault.say) : ''"></p></div>
            <p class="ws__empty" x-show="!paper.length && !fault">@include('portal.i', ['i' => 'paper'])<span x-text="extra ? 'Your program prints nothing yet.' : 'The receipt appears here while you type.'"></span></p>
        </div>
    </section>

    {{-- What it remembers --}}
    <section class="ws__memory box" aria-label="What Python remembers" x-show="screen === 'step'" :class="stale && 'is-stale'">
        <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'cards'])What Python remembers</span></div>
        <ul x-ref="memory" x-show="memory.length" x-cloak><template x-for="m in memory" :key="m.name"><li :class="m.on && 'is-on'">
            <button type="button" @pointerdown.prevent @click="name(m.name)" x-text="m.name" :title="'Write ' + m.name + ' where the cursor stands'"></button>
            <span class="ws__value"><template x-for="old in m.was" :key="old"><s x-html="old"></s></template> <span x-html="m.html"></span></span><small><span x-text="m.kind"></span> <code x-text="m.type"></code></small>
        </li></template></ul>
        <p class="ws__none faint" x-show="!memory.length">As soon as a value has a name, you see it here.</p>
    </section>
</div>
