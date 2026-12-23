{{-- What the portal measured itself and sent along with the work: the typing test, the Base Camp check. @param array $results evidence.portal --}}
<ul class="space-y-1 text-sm">
    @foreach($results as $r)
        <li class="text-dark-200"><b>{{ $r['name'] }}:</b> {{ $r['text'] }} <span class="text-dark-500">({{ \Carbon\Carbon::parse($r['at'])->format('j F Y') }})</span></li>
    @endforeach
</ul>
