{{-- 2. The code --}}
<section class="ws__code box" aria-label="Your code" x-show="screen === 'step'">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'code']){{ $workshop['file'] }}</span>
        <button type="button" @click="neat()" data-tip="Every line starts where it belongs">Tidy</button>
        <button type="button" @click="again()" :disabled="!changed">Start this step again</button></div>
    <div class="ws__scroll" x-ref="scroll"><div class="ws__paper">
        <div class="ws__ink" x-ref="ink" aria-hidden="true" x-html="ink"></div>
        <textarea x-ref="ed" :value="code" @input="wrote($event)" @keydown.enter="if (!$event.ctrlKey && !$event.metaKey) enter($event)" @keydown.tab="if (!$event.shiftKey && !free) { $event.preventDefault(); type('  ') }" @keydown.escape="free = true"
            @focus="typing = true; free = false" @blur="away()" spellcheck="false" autocapitalize="off" autocomplete="off" autocorrect="off" wrap="soft" aria-label="Your HTML. Press Escape, then Tab, to leave the editor."></textarea>
    </div></div>
</section>

{{-- 3. The page it makes --}}
<section class="ws__page box" aria-label="Your page">
    <div class="ws__bar ws__bar--tab"><span class="ws__tab"><i></i><b x-text="tab || 'No name yet'"></b></span><span class="faint only-wide" x-show="screen === 'step'">Your page, live</span>
        <span class="tabs-in" x-show="screen === 'end'"><button type="button" :aria-selected="styled ? 'false' : 'true'" @click="dress(false)">As you wrote it</button><button type="button" :aria-selected="styled ? 'true' : 'false'" @click="dress(true)">With a style</button></span></div>
    <iframe x-ref="page" sandbox="allow-scripts" title="Your page"></iframe>
    <p class="ws__did" x-show="pageSays" x-text="pageSays" x-cloak role="status"></p>
</section>
