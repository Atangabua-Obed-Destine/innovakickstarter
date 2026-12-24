{{-- The query, run while it is typed --}}
<section class="ws__code box" aria-label="Your query" x-show="screen === 'step' && !writes">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'data'])Your query</span>
        <button type="button" @click="neat()">Tidy</button>
        <button type="button" @click="again()" :disabled="!changed">Start this step again</button></div>
    <div class="ws__cols"><button type="button" class="is-table" @pointerdown.prevent @click="name('{{ $workshop['table']['name'] }}')">{{ $workshop['table']['name'] }}</button>
        @foreach($workshop['table']['columns'] as $c)<button type="button" @pointerdown.prevent @click="name('{{ $c['name'] }}')" title="{{ $c['says'] }}">{{ $c['name'] }}</button>@endforeach
        <button type="button" class="ws__about" @click="about = !about" :aria-expanded="about ? 'true' : 'false'" aria-label="What the columns mean">@include('portal.i', ['i' => 'info'])</button></div>
    <dl class="ws__means" x-show="about" x-cloak>@foreach($workshop['table']['columns'] as $c)<div><dt>{{ $c['name'] }}</dt><dd>{{ $c['says'] }}</dd></div>@endforeach</dl>
    <div class="ws__scroll" x-ref="scroll"><div class="ws__paper">
        <div class="ws__ink" x-ref="ink" aria-hidden="true" x-html="ink"></div>
        <textarea x-ref="ed" :value="writes ? '' : code" @input="wrote($event)" @keydown.enter="if (!$event.ctrlKey && !$event.metaKey) enter($event)" @keydown.tab="if (!$event.shiftKey && !free) { $event.preventDefault(); type('  ') }" @keydown.escape="free = true"
            @focus="typing = true; free = false" @blur="away()" spellcheck="false" autocapitalize="off" autocomplete="off" autocorrect="off" wrap="soft" aria-label="Your SQL query. Press Escape, then Tab, to leave the editor."></textarea>
    </div></div>
    <p class="ws__words"><b>In words</b><span x-text="words || 'Your query is not complete yet.'" :class="!words && 'faint'"></span></p>
</section>

{{-- The answer --}}
<section class="ws__result box" aria-label="The answer" x-ref="answer" x-show="screen === 'step' && !writes" :class="stale && sheet + (big ? 1 : '') && 'is-stale'">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'grid'])Answer</span>
        <template x-if="flow && !stale"><span class="ws__flow"><span x-text="flow.all + ' {{ $workshop['table']['many'] }}'"></span><template x-if="flow.fit !== null"><span><i aria-hidden="true">›</i><b x-text="flow.fit"></b> fit</span></template><template x-if="flow.shown !== null"><span><i aria-hidden="true">›</i><b x-text="flow.shown"></b> shown</span></template></span></template>
        <button type="button" x-show="behind" :aria-pressed="peek ? 'true' : 'false'" :class="peek && 'is-on'" @click="look(!peek)" x-text="peek ? 'Only the answer' : 'See what you left out'"></button></div>
    <p class="ws__note" x-show="note && !stale" x-cloak x-html="tagged(note)" role="status"></p>
    <template x-if="big"><div class="ws__big"><template x-for="b in big" :key="b.name"><p><small x-text="b.name"></small><b x-text="b.value"></b><span class="faint" x-text="b.says"></span></p></template></div></template>
    <p class="ws__under" x-show="big && flow" x-text="big && flow ? under : ''"></p>
    <div class="ws__table" x-ref="sheet" x-html="sheet" @click="pickRow($event)" @keydown.enter="pickRow($event)" @keydown.space.prevent="pickRow($event)" tabindex="-1"></div>
    <p class="ws__empty" x-show="!sheet && !big">@include('portal.i', ['i' => 'data'])<span>The answer appears here while you type.</span></p>
</section>

{{-- The message to the person who asked --}}
<section class="ws__letter box" aria-label="Your message" x-show="screen === 'step' && writes">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'mail'])<span x-text="'To ' + who(s.to ?? s.ask?.[0] ?? '{{ array_key_first($workshop['people']) }}').name"></span></span></div>
    <textarea x-ref="letter" :value="writes ? code : ''" @input="wrote($event)" @focus="typing = true" @blur="away()" :readonly="sent" maxlength="3000" placeholder="Write here" aria-label="Your message"></textarea>
</section>
<section class="ws__board box" aria-label="What you know so far" x-show="screen === 'step' && writes">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'notebook'])What you know so far</span></div>
    <ol><template x-for="k in known" :key="k.key"><li x-text="k.text"></li></template></ol>
</section>

{{-- At the end: the whole case on one page --}}
<section class="ws__case box" aria-label="Your work" x-show="screen === 'end'">
    <div><h2>What you found out</h2><ol class="ws__facts"><template x-for="k in known" :key="k.key"><li><span x-text="k.text"></span><button type="button" class="text-link" @click="told = ''; open(k.n)" x-text="'Step ' + (k.n + 1)"></button></li></template></ol></div>
    <div class="ws__then"><h2>Your first query, and your last</h2><pre x-html="first('{{ $workshop['steps'][0]['key'] }}')"></pre><pre x-html="first('{{ collect($workshop['steps'])->where('kind', '!=', 'message')->last()['key'] }}')"></pre></div>
    <template x-if="letter"><div><h2>Your message</h2><blockquote x-text="letter"></blockquote></div></template>
</section>
