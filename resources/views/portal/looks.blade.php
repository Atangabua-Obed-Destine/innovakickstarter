<div class="looks" role="group" aria-label="How the portal looks">
    @foreach(['dark' => ['moon', 'Dark'], 'light' => ['sun', 'Light'], 'auto' => ['auto', 'Auto']] as $k => [$icon, $label])
        <button type="button" data-look-set="{{ $k }}" aria-pressed="{{ $look === $k ? 'true' : 'false' }}">@include('portal.i', ['i' => $icon]){{ $label }}</button>
    @endforeach
</div>
