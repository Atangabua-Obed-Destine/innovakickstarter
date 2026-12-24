@php $w = $workshop['world']; @endphp
{{-- The policy, compared with every request while it is typed --}}
<section class="ws__code box" aria-label="Your policy" x-show="screen === 'step' && !writes">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'paper'])<span x-text="'Policy of ' + (s.doc === 'bucket' ? 'the bucket' : owner)"></span><span class="only-wide" x-show="s.doc === 'bucket'">{{ $w['bucket'] }}</span></span>
        <button type="button" x-show="!s.kind" @click="neat()">Tidy</button>
        <button type="button" x-show="!s.kind" @click="again()" :disabled="!changed">Start <span class="only-wide">this step </span>again</button></div>
    <template x-if="s.keys && !ok"><div class="ws__cols">
        <template x-for="k in s.keys" :key="k"><button type="button" class="is-table" @pointerdown.prevent @click="put(k, true)" x-text="k" :aria-label="'Write ' + k + ' into the policy'"></button></template>
        <template x-for="v in s.values ?? []" :key="v"><button type="button" @pointerdown.prevent @click="put(v)" x-text="v" :aria-label="'Write ' + v + ' into the policy'"></button></template></div></template>
    <div class="ws__scroll" x-ref="scroll"><div class="ws__paper">
        <div class="ws__ink" x-ref="ink" aria-hidden="true" x-html="ink"></div>
        <textarea x-ref="ed" :value="writes ? '' : code" :readonly="!!s.kind && touch" @beforeinput="if (s.kind) $event.preventDefault()" @input="wrote($event)" @keydown.enter="if (!s.kind && !$event.ctrlKey && !$event.metaKey) enter($event)" @keydown.tab="if (!s.kind && !$event.shiftKey && !free) { $event.preventDefault(); type('  ') }" @keydown.escape="free = true"
            @focus="typing = !s.kind; free = false" @blur="away()" spellcheck="false" autocapitalize="off" autocomplete="off" autocorrect="off" wrap="soft" aria-label="Your policy, in JSON. Press Escape, then Tab, to leave the editor."></textarea>
    </div></div>
    <div class="ws__words" :class="fault && 'is-no1'"><b x-text="fault ? 'Not complete' : 'In words'"></b><div>
        <template x-if="fault"><p role="status"><button type="button" class="ws__line" @click="reveal(fault.line)" x-text="'Line ' + fault.line"></button> <span x-html="tagged(fault.say)"></span></p></template>
        <p x-show="!fault" x-html="words || also ? tagged(words || also) : stale ? 'Write on. The doors wait until it is complete.' : 'Choose a line to read what it does.'" :class="!words && !also && 'faint'"></p>
        <p class="ws__also" x-show="!fault && words && also" x-html="tagged(also)"></p>
        <button type="button" class="b ws__whole1" x-show="s.cut && inOne" x-cloak @pointerdown.prevent @click="whole()">Mark this whole statement</button></div></div>
</section>
@include('fellow.curriculum.workshop.letter')

{{-- At the end: what was written --}}
<div class="ws__work" x-show="screen === 'end'">
    <section class="ws__mine box"><h2>The policy of {{ $w['persons'][$w['person']]['name'] }}</h2><pre class="ws__whole" x-html="mine('policy')" tabindex="0" aria-label="The whole policy"></pre>
        <h2>The policy of the bucket</h2><pre class="ws__whole" x-html="mine('bucket')" tabindex="0" aria-label="The policy of the bucket"></pre>
        <template x-if="letter"><div><h2>Your {{ $writing }}</h2><blockquote x-text="letter"></blockquote></div></template></section>
</div>

{{-- Every file, and what may be done with it --}}
<section class="ws__doors box" aria-label="The doors" x-ref="answer" x-show="['step', 'end'].includes(screen)" :class="stale && 'is-stale'">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'lock'])<span x-text="'What ' + seenAs + ' may do'"></span></span><span class="ws__half" x-show="stale" x-cloak>Before you began this line</span></div>
    <div class="ws__roll">
        <div class="ws__as" x-show="persons.length > 1 || signs || screen === 'end'" x-cloak>
            <template x-if="screen === 'end'"><p class="ws__seg" role="group" aria-label="Which policy"><button type="button" :aria-pressed="!quick ? 'true' : 'false'" @click="compareQuick(false)">Your policy</button><button type="button" :aria-pressed="quick ? 'true' : 'false'" @click="compareQuick(true)">The quick fix</button></p></template>
            <template x-if="persons.length > 1"><p class="ws__seg" role="group" aria-label="Who asks"><template x-for="p in persons" :key="p.key"><button type="button" :aria-pressed="person === p.key ? 'true' : 'false'" @click="be(p.key)" x-text="p.name"></button></template></p></template>
            <template x-if="signs"><p class="ws__seg" role="group" aria-label="Signed in with"><button type="button" :aria-pressed="!signed ? 'true' : 'false'" @click="be(person, false)">Password</button><button type="button" :aria-pressed="signed ? 'true' : 'false'" @click="be(person, true)">Password + code</button></p></template>
        </div>
        <table class="ws__grid"><thead><tr><th scope="col"><span class="sr">File</span></th><th scope="col">Open</th><th scope="col">Save</th><th scope="col">Delete</th></tr></thead>
            <tbody><template x-for="r in doors" :key="r.key"><tr :class="r.soon && 'is-next'">
                <th scope="row"><template x-if="r.key === 'list'"><span>The list of files</span></template><template x-if="r.key !== 'list'"><span><i x-text="r.key.split('/')[0] + '/'"></i><wbr><span x-text="r.key.split('/')[1]"></span><small x-text="r.says"></small></span></template></th>
                <template x-for="c in r.cells" :key="c.what"><td><button type="button" class="ws__lock" :class="{ 'is-open': c.state === 'open', 'is-stop': c.state === 'stop', 'is-much': c.much, 'is-wanted': isWanted(c.text), 'is-on': picked === c.text }" @click="knock(c.text, $el)" :aria-label="(c.what === 'list' ? 'See the list of files' : c.what[0].toUpperCase() + c.what.slice(1) + ' ' + r.key) + ': ' + says(c)">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path class="ws__bow" d="M8.500 11.500V8a3.500 3.500 0 0 1 7 0v3.500"/><rect x="5.500" y="11" width="13" height="9.500" rx="2.200"/><path class="ws__no" d="M10 13.800l4 4M14 13.800l-4 4"/></svg></button></td></template>
            </tr></template></tbody></table>
        <p class="ws__legend"><span class="is-open">open</span><span>shut</span><span class="is-stop" x-show="doors.some((r) => r.cells.some((c) => c.state === 'stop'))">shut by a Deny</span><span class="is-much" x-show="count.much">open, and should not be</span></p>
        <p class="ws__none faint" x-show="!reply">Tap a lock: you send the request, and AWS answers.</p>
        <template x-if="reply"><div class="ws__asked" x-ref="reply" :class="reply.open ? 'is-open' : reply.stop ? 'is-stop' : ''">
            <p class="ws__req"><span><b x-text="reply.who"></b> <span x-text="reply.does"></span> <code x-show="reply.q.file" x-text="reply.q.file"></code></span><strong x-text="reply.open ? 'Allowed' : 'Access Denied'"></strong></p>
            <p x-show="compares" x-html="tagged(reply.why)"></p>
            <template x-if="reply.says"><p class="ws__aws"><small>AWS answers</small><code x-text="reply.says"></code></p></template>
            <template x-if="compares"><div><table class="ws__fits"><thead><tr><th scope="col">Does it fit?</th><th scope="col" x-show="reply.asked.who">Who</th><th scope="col">Action</th><th scope="col">Resource</th><th scope="col" x-show="reply.asked.condition">Condition</th></tr></thead>
                <tbody><template x-for="r in reply.rows" :key="r.on + r.i"><tr :class="r.all && (r.effect === 'Deny' ? 'is-all is-deny' : 'is-all')">
                    <th scope="row"><span x-text="r.sid"></span> <small :class="r.effect === 'Deny' && 'is-no'" x-text="r.effect"></small><small class="ws__says1"><span x-text="r.says[0]"></span> · <span x-text="r.says[1]"></span></small></th>
                    <template x-for="k in ['who', 'action', 'resource', 'condition']" :key="k"><td x-show="reply.asked[k]"><i :class="r[k] === null ? 'is-any' : r[k] ? 'is-yes' : 'is-no'"></i><span class="sr" x-text="r[k] === null ? 'not asked' : r[k] ? 'fits' : 'does not fit'"></span></td></template>
                </tr></template></tbody></table></div></template>
        </div></template>
    </div>
</section>
