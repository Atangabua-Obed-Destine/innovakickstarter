{{-- How strong teams work, with where it is written. @param ?array $pro text, url, source --}}
@if($pro)<p class="ws__pro">@include('portal.i', ['i' => 'bag'])<span>{{ $pro['text'] }} <a class="text-link" href="{{ $pro['url'] }}" target="_blank" rel="noopener noreferrer">{{ $pro['source'] }}</a></span></p>@endif
