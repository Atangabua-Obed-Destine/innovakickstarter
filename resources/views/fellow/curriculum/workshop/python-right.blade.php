{{-- The step is done: what it shows, and what the others say to it --}}
<template x-if="ok"><div class="ws__right">@include('portal.i', ['i' => 'check'])<div>
    <p><b>That is right.</b> <span x-html="tagged(fact.found)"></span></p>
    <template x-if="fact.reply"><p class="ws__reply"><span class="ava" x-text="who(fact.reply.who).sign"></span><span><b x-text="who(fact.reply.who).name + ':'"></b> <span x-text="fact.reply.says"></span></span></p></template>
</div></div></template>
