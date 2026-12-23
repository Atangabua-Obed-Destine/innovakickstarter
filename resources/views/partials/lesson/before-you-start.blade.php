{{-- Base Camp: foundations this lesson leans on that the fellow has not made ready yet. Expects $needs (FoundationLinkService::forFellow). --}}
@php $checkedAny = collect($needs)->contains('checked', true); @endphp
<p class="muted">You can start the lesson now. If one of these feels weak, a short refresher first makes the lesson much easier. Nobody else sees this.</p>
<div class="needs">
    @foreach($needs as $n)
        <div>
            <p><b>{{ $n['title'] }}</b> <span class="state {{ $n['checked'] ? 's-go' : '' }}">{{ !$n['checked'] ? 'Not checked yet' : ($n['best'] ? 'Your best: ' . $n['best'] : 'Needs a boost') }}</span></p>
            @if($n['why'])<p class="faint">{{ Str::ucfirst(implode('; ', array_slice($n['why'], 0, 2))) }}.</p>@endif
            @foreach(array_slice($n['lessons'], 0, 3) as $l)
                <a class="row" href="{{ $l['url'] }}">@include('portal.i', ['i' => $l['done'] ? 'check' : 'book'])<span>{{ $l['title'] }}</span><span class="end">{{ $l['minutes'] }} min</span></a>
            @endforeach
        </div>
    @endforeach
</div>
@unless($checkedAny)<p><a class="text-link" href="{{ route('base-camp.check') }}">Not sure? The 15-minute Base Camp check shows which ones you need</a></p>@endunless
