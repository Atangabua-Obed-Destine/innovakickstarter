{{-- The query is right. What does it show? --}}
<template x-if="judges"><div class="ws__verdict">
    <p><b x-text="s.verdict.ask"></b></p>
    <template x-for="(o, i) in s.verdict.options" :key="i"><button type="button" :disabled="noes.includes(i)" :class="noes.includes(i) && 'is-off'" @click="rules(i)" x-text="o[0]"></button></template>
    <p x-show="told2" x-text="told2" role="status"></p>
</div></template>
{{-- The answer is right: what it tells us, and what the others say to it --}}
<template x-if="ok && !writes"><div class="ws__right">@include('portal.i', ['i' => 'check'])<div>
    <p><b x-text="fact?.found ? 'You found:' : 'That is right.'"></b> <span x-text="fact?.found ?? ''"></span></p>
    <p class="ws__tip" x-show="tip" x-html="tagged(tip ?? '')"></p>
    <template x-if="fact?.reply"><p class="ws__reply"><span class="ava" x-text="who(fact.reply.who).sign"></span><span><b x-text="who(fact.reply.who).name + ':'"></b> <span x-text="fact.reply.says"></span></span></p></template>
</div></div></template>
<template x-if="ok && writes"><div class="ws__right">@include('portal.i', ['i' => 'check'])<div>
    <p x-show="!sent">Everything is in it. Read it once more, then send it.</p>
    <template x-if="sent"><p class="ws__reply ws__reply--only"><span class="ava" x-text="who(fact.reply.who).sign"></span><span><b x-text="who(fact.reply.who).name + ':'"></b> <span x-text="fact.reply.says"></span></span></p></template>
</div></div></template>
