{{-- The work is right. What does it mean? --}}
<template x-if="judges"><div class="ws__verdict">
    <p><b x-text="s.verdict.ask"></b></p>
    <template x-for="(o, i) in s.verdict.options" :key="i"><button type="button" :disabled="noes.includes(i)" :class="noes.includes(i) && 'is-off'" @click="rules(i)" x-text="o[0]"></button></template>
    <p x-show="told2" x-html="tagged(told2)" role="status"></p>
</div></template>
