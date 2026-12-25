{{-- A line of colours that wipes in from the left. With $ball, a football rolls along with it. --}}
<div class="stripe" data-in aria-hidden="true">
    <div class="stripe__in">@foreach($colours as $c)<i style="--s:{{ $c }}"></i>@endforeach</div>
    @if($ball ?? false)
        <div class="stripe__run"><svg viewBox="0 0 30 30"><defs><radialGradient id="ball" cx=".35" cy=".28" r=".85"><stop offset="0" stop-color="#fff"/><stop offset=".7" stop-color="#ebf0f9"/><stop offset="1" stop-color="#aab6ce"/></radialGradient></defs><circle cx="15" cy="15" r="13.500" fill="url(#ball)" stroke="#04174a" stroke-width="1"/><path d="M15 9.800l5 3.600-1.900 5.800h-6.200L10 13.400z" fill="#04174a"/><path d="M15 9.800V4.200M20 13.400l5.200-1.700M18.100 19.200l3.300 4.500M11.900 19.200l-3.300 4.500M10 13.400l-5.200-1.700" stroke="#04174a" stroke-width="1.100"/><path d="M11.500 2.200h7L15 4.800zM27.600 9l1 6.500-3-2.700zM23.800 25.300l-5.600 3 1.200-4zM6.200 25.300l5.600 3-1.200-4zM2.400 9l-1 6.500 3-2.700z" fill="#04174a"/></svg></div>
    @endif
</div>
