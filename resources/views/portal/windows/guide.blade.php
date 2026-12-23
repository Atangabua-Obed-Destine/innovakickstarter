{{-- How this page works: opens by itself on the first visit, and behind the "?" in the header. @param array $guide from PageGuides; @param bool $auto --}}
<dialog class="win guide" id="guide" {{ $auto ? 'data-auto' : '' }} aria-labelledby="guide-t">
    <div class="guide__top"><span class="face-kick" aria-hidden="true">@include('landing.kick', ['id' => 'guide'])</span><h2 id="guide-t">{{ $guide['title'] }}</h2></div>
    <ul>@foreach($guide['steps'] as $s)<li><i>@include('portal.i', ['i' => $s['icon']])</i><div><b>{{ $s['title'] }}</b><p>{{ $s['text'] }}</p></div></li>@endforeach</ul>
    <footer><p class="faint only-wide">Press ? at the top to see this again.</p><button type="button" class="b b--main" data-close autofocus>Got it</button></footer>
</dialog>
