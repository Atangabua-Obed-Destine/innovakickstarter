{{-- How many questions, and the queries to keep --}}
<p class="ws__sum"><b x-text="steps.filter((x) => x.kind !== 'message').length"></b> questions answered with a query<span x-show="grown.length" x-text="', and ' + grown.length + ' more'"></span>, and one {{ $writing }} that says it all.</p>
