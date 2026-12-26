{{-- What the check says: right (points, Nova), or not yet (what came out, a hint, how close the explanation is). --}}
<p class="tells is-no" x-show="lost" x-cloak role="alert">@include('portal.i', ['i' => 'alert'])<span x-text="lost"></span></p>
<div x-ref="says" role="status">
    <template x-if="says === 'right'"><div class="verdict is-ok"><span class="verdict__k">@include('landing.kick', ['id' => 'right', 'full' => true])</span><div><b x-text="xp ? `Correct. ${xp} XP for you.` : 'Correct.'"></b><p x-show="!xp">You solved this one before, so it gives no new points.</p><p x-show="xp && why">Read below why it works: that is what stays with you.</p></div></div></template>
    <template x-if="says === 'wrong'"><div class="verdict is-no"><div>
        <b>Not yet</b>
        <p x-show="came" x-text="`${came} Compare that with what the task asks for.`"></p>
        <p x-show="hint"><b>Hint:</b> <span x-text="hint"></span></p>
        <div class="verdict__b">
            <button type="button" class="b b--s" @click="askHint()">Ask {{ $mentor['short'] }}</button>
            <button type="button" class="text-link" x-show="can && !why" @click="reveal()">Show me why, without points</button>
            <span class="faint verdict__n" x-show="!can"><i :class="tries >= 1 && 'is-set'"></i><i :class="tries >= 2 && 'is-set'"></i><i></i><span x-text="`After ${left} more ${left === 1 ? 'try' : 'tries'} the explanation opens`"></span></span>
        </div>
    </div></div></template>
</div>
