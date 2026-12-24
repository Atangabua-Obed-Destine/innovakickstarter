{{-- What was built, and the same page with a style --}}
<p class="ws__sum"><b x-text="rows"></b> lines of code, <b x-text="kinds.length"></b> kinds of tags:</p>
<p class="ws__kinds"><template x-for="k in kinds" :key="k"><code x-text="'<' + k + '>'"></code></template></p>
<button type="button" class="b" x-show="!styled" @click="dress(true); if (matchMedia('(max-width: 899px)').matches) $refs.page.scrollIntoView({ block: 'center', behavior: 'smooth' })">@include('portal.i', ['i' => 'spark'])See your page with a style</button>
<p class="note" x-show="styled" x-cloak>@include('portal.i', ['i' => 'info'])<span>{{ $workshop['end']['look'] }}</span></p>
