{{--
    One input of a problem (small or large): locked, ready to download, running with its clock, or judged.
    @param \App\Models\KickstartTestSet $set  @param array $c what the page's script knows of it  @param int $n its number in the list
    @param array|null $rs the result in the round, shown while practising  @param string|null $verdict just judged: correct, wrong, submitted
--}}
@php
    $name = Str::lower($set->label());
    $won = $c['solved']; $sent = $c['used'] && $c['sent'];
    $run = $csv ? null : 'node solution.js';
@endphp
<li id="set-{{ $set->id }}" class="{{ $won ? 'is-done' : '' }}" x-data="{ get s() { return this.sets['{{ $set->id }}'] } }" :class="s.open && 'is-on'">
    <i>@if($won)@include('portal.i', ['i' => 'check'])@elseif($c['locked'])@include('portal.i', ['i' => 'lock'])@else<span>{{ $n }}</span>@endif</i>
    <div>
        <div class="asks__t"><b>{{ $set->label() }} input</b><span class="faint">{{ $set->points }} points, {{ $set->minutes }} minutes</span></div>

        @if($verdict === 'correct')
            <div class="verdict is-ok" role="status"><span class="verdict__k">@include('landing.kick', ['id' => 'won'])</span><div><b>Right!</b><p>{{ $practiceMode ? 'That would be' : 'You have' }} {{ $set->points }} points{{ $practiceMode ? ' in a round' : ' more' }}. {{ !$set->isLarge() && $p->testSets->count() > 1 ? 'The large input is open now. Test the edge cases first: ' . ($practiceMode ? 'they are in there.' : 'you get only one.') : '' }}</p></div></div>
        @elseif($verdict === 'wrong')
            <div class="verdict is-no" role="status"><span class="verdict__k">@include('landing.kick', ['id' => 'no'])</span><div><b>Not right yet</b><p>{{ $csv ? 'Check the cleaning rules in the task again, and that you ran the notebook on the new file.' : 'Think of an edge case that the sample does not show: zero, one, equal values, very long names.' }} Then download a new input.</p></div></div>
        @elseif($won)
            <p class="asks__ok">{{ $practiceMode ? 'Solved' : "Solved, {$set->points} points" }}</p>
        @endif
        @if($rs && !$verdict)<p class="faint small-t">In the round: {{ $rs['solved'] ? 'solved' : ($rs['attempts'] ? 'not solved' : 'not tried') }}</p>@endif

        @if($won)
        @elseif($c['locked'])
            <p class="muted small-t">Solve the small one first. It opens this one.</p>
        @elseif($c['used'])
            <p class="muted small-t">{{ $sent ? 'It is in. Large inputs are judged when the round ends.' : 'The clock ran out before an upload. There is only one large input for each problem.' }}</p>
        @else
            <p class="faint small-t" x-show="s.wrong && !s.open" x-text="`${s.wrong} wrong ${s.wrong === 1 ? 'try' : 'tries'} so far{{ $practiceMode ? '' : '. Each adds 4 minutes if you solve it' }}`" @unless($c['wrong']) x-cloak @endunless></p>

            {{-- Before the download --}}
            <div x-show="!s.open && !s.used">
                <p class="tells is-no" x-show="s.ended" x-cloak>@include('portal.i', ['i' => 'clock'])<span>The clock ran out. Take a breath, then get a new one: it is a different file.</span></p>
                <button type="button" class="b {{ $set->isLarge() ? '' : 'b--main' }}" x-show="!s.asked" @click="s.asked = true">@include('portal.i', ['i' => 'save'])Get my {{ $name }} input</button>
                <div class="sure-in" x-show="s.asked" x-cloak>
                    <p x-text="ready('{{ $p->letter }}') ? 'Your sample is right. The clock of {{ $set->minutes }} minutes starts with the download.' : 'The clock of {{ $set->minutes }} minutes starts with the download. Does your code print the sample right?'"></p>
                    @if($c['once'])<p><b>You get one large input.</b> Test big numbers and edge cases before.</p>@endif
                    <div class="acts"><button type="button" class="b b--main" @click="start(s)" :disabled="s.busy" x-text="s.busy ? 'One moment…' : 'Start the clock'"></button><button type="button" class="b" @click="s.asked = false">Not yet</button></div>
                </div>
                <details class="peek"><summary>What happens when I download?</summary><ol class="numbered">
                    <li>You get your own file, and {{ $set->minutes }} minutes on the clock.</li>
                    <li>{{ $csv ? 'Put its name into your notebook and run it at once.' : 'Run your code on it at once and write the output to a file.' }}</li>
                    <li>Give back two things here: the output, and the {{ $csv ? 'notebook or script' : 'code' }} you ran.</li>
                    <li>{{ $c['once'] ? 'It is judged when the round ends. Until the clock stops you can send a better one.' : 'You know at once if it is right. If not, you can get a new input.' }}</li>
                </ol></details>
            </div>

            {{-- The clock is running --}}
            <template x-if="s.open"><div class="going">
                <div class="going__c"><span class="ringed" :style="{ '--v': part(s) }" :class="seconds(s) < 60 && 'is-low'"><svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="18"/><circle class="ringed__v" cx="22" cy="22" r="18"/></svg></span>
                    <div role="timer"><b x-text="time(s)"></b><small x-text="seconds(s) ? 'left for this input' : 'Send now: a few seconds more'"></small></div>
                    <a class="text-link" :href="s.open.download" :download="s.open.file">Download again</a></div>
                <div class="going__f"><span>Run your code on <b x-text="s.open.file"></b></span>
                    @if($csv)<code x-text="`pd.read_csv('${s.open.file}')`"></code>@else<code x-text="`{{ $run }} ${s.open.file} > output.txt`"></code>@endif
                    <button type="button" class="text-link" x-data="{ ok: false }" @click="navigator.clipboard?.writeText($el.previousElementSibling.textContent).then(() => { ok = true; setTimeout(() => ok = false, 1600) })" x-text="ok ? 'Copied' : 'Copy'"></button></div>
                <p class="tells is-ok" x-show="s.open.sent">@include('portal.i', ['i' => 'check'])<span>It is in. Until the clock stops you can send a better one: the last one counts.</span></p>
                <form method="POST" :action="s.open.submit" enctype="multipart/form-data" @submit="send(s, $event)">
                    @csrf
                    <label class="dropbox dropbox--s" :class="[s.over === 'out' && 'is-over', s.outName && 'is-in']" @dragover.prevent="s.over = 'out'" @dragleave="s.over = ''" @drop.prevent="put(s, 'output', $event)" x-show="!s.paste"><input type="file" class="sr" name="output_file" @change="take(s, 'output', $event.target)">@include('portal.i', ['i' => 'paper', 'ic' => 'i--l'])<span><b x-text="s.outName || 'The output'"></b><small x-text="s.outName ? 'Press to choose another file' : '{{ $csv ? 'The file with your answers' : 'The file your code wrote' }}'"></small></span></label>
                    <template x-if="s.paste"><textarea class="field field--code" name="output_text" rows="4" x-model="s.out" @input="s.sure = false" placeholder="{{ $csv ? 'Q1: ...' : 'Case #1: ...' }}" aria-label="Your output"></textarea></template>
                    <button type="button" class="text-link" @click="s.paste = !s.paste; s.out = s.outName = ''; s.sure = false; $root.querySelectorAll('[name=output_file]').forEach((f) => f.value = '')" x-text="s.paste ? 'Choose a file instead' : 'Paste it instead'"></button>
                    <label class="dropbox dropbox--s" :class="[s.over === 'src' && 'is-over', s.srcName && 'is-in']" @dragover.prevent="s.over = 'src'" @dragleave="s.over = ''" @drop.prevent="put(s, 'source', $event)"><input type="file" class="sr" name="source" @change="take(s, 'source', $event.target)">@include('portal.i', ['i' => 'code', 'ic' => 'i--l'])<span><b x-text="s.srcName || 'The {{ $csv ? 'notebook or script' : 'code' }} you ran'"></b><small x-text="s.srcName ? 'Press to choose another file' : '{{ $csv ? 'For example answers.ipynb' : 'For example solution.js' }}'"></small></span></label>
                    <p class="tells is-no" x-show="odd(s)" role="status">@include('portal.i', ['i' => 'alert'])<span x-text="odd(s)"></span></p>
                    <button class="b b--main" :disabled="s.sending" x-text="s.sending ? 'Sending…' : (s.sure ? 'Send it anyway' : '{{ $c['once'] ? 'Send' : 'Send and see' }}')"></button>
                </form>
            </div></template>
            <p class="tells is-no" x-show="s.error" x-cloak role="alert">@include('portal.i', ['i' => 'alert'])<span x-text="s.error"></span></p>
        @endif
    </div>
</li>
