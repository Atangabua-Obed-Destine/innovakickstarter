{{-- The database is on its way (about 340 KB, once) --}}
<section class="ws__hello ws__wait" x-show="screen === 'wait'" x-cloak aria-live="polite">
    <div class="ws__kick">@include('landing.kick', ['id' => 'wk-wait'])</div>
    <div x-show="!broken"><h2>Getting the database ready</h2><p class="muted">This happens only once. After that, everything runs on your device.</p>
        <p class="ws__load" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="loaded"><i :style="'width:' + Math.max(loaded, 6) + '%'"></i></p></div>
    <div x-show="broken" x-cloak><h2>The database did not arrive</h2><p class="muted">Your connection may be slow or away. Nothing is lost.</p><p><button type="button" class="b b--main" @click="load()">Try again</button></p></div>
</section>
