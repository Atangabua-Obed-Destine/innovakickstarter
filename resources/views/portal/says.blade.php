{{-- Messages after an action. Nova brings them; they leave by themselves, except mistakes, which stay until closed. --}}
<div class="says" role="status" aria-live="polite">
    @foreach(['success' => 7, 'info' => 7, 'warning' => 12, 'error' => 0] as $kind => $stay)
        @if(session($kind) && !session('verdict'))
            <div class="say" data-stay="{{ $stay }}"><div class="face-kick">@include('landing.kick', ['id' => "say-{$kind}"])</div><div>@if($kind === 'error')<b>That did not work</b>@endif{{ session($kind) }}</div><button type="button" data-gone aria-label="Close">@include('portal.i', ['i' => 'x'])</button></div>
        @endif
    @endforeach
    @if($errors->any())
        <div class="say" data-stay="0" role="alert"><div class="face-kick">@include('landing.kick', ['id' => 'say-check'])</div><div><b>Please check {{ $errors->count() === 1 ? 'one thing' : 'these' }}</b>@foreach(array_unique($errors->all()) as $e)<span class="block">{{ $e }}</span>@endforeach</div><button type="button" data-gone aria-label="Close">@include('portal.i', ['i' => 'x'])</button></div>
    @endif
</div>
