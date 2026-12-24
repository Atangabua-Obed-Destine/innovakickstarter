{{-- Everything is in the message: it goes only when they send it --}}
<template x-if="ok && writes"><div class="ws__right">@include('portal.i', ['i' => 'check'])<div>
    <p x-show="!sent">Everything is in it. Read it once more, then send it.</p>
    <template x-if="sent"><p class="ws__reply ws__reply--only"><span class="ava" x-text="who(fact.reply.who).sign"></span><span><b x-text="who(fact.reply.who).name + ':'"></b> <span x-text="fact.reply.says"></span></span></p></template>
</div></div></template>
