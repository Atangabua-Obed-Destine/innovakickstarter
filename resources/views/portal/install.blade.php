{{-- "Install the app": the browser's own window when it offers one, else the steps (the window is in portal.more). --}}
@if(config('pwa.enabled'))<button type="button" class="row" data-app-install hidden>@include('portal.i', ['i' => 'phone'])Install the app</button>@endif
