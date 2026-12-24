{{-- How much of it they wrote, and with what --}}
<p class="ws__sum"><b x-text="rows"></b> lines of Python, all typed by you<span x-show="grown.length" x-text="', and ' + grown.length + (grown.length === 1 ? ' more question' : ' more questions')"></span>. You used:</p>
<p class="ws__kinds"><template x-for="k in kinds" :key="k"><code x-text="k"></code></template></p>
