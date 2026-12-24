{{-- The step works: look at the page --}}
<template x-if="ok"><p class="ws__right">@include('portal.i', ['i' => 'check'])<span>That works. <span class="only-wide">Look at your page.</span><button type="button" class="text-link only-small" x-show="pane === 'code'" @click="pane = 'page'">Look at your page</button></span></p></template>
