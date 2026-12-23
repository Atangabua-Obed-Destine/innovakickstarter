{{-- The fellow's tracks: the pages show one at a time. --}}
<p class="menu__head">Your tracks</p>
@foreach($fellowTracks as $ft)
    <form method="POST" action="{{ route('tracks.switch-active') }}">@csrf<input type="hidden" name="track_id" value="{{ $ft->track_id }}">
        <button type="submit" class="row {{ \App\Support\Portal::tone($ft->track?->name) }}" @disabled($ft->track_id === $myTrack?->id)><span class="dot" style="width:10px;height:10px;border-radius:3px;background:var(--c)"></span>{{ $ft->track?->name }}@if($ft->track_id === $myTrack?->id)<span class="end">@include('portal.i', ['i' => 'check'])</span>@endif</button></form>
@endforeach
<div class="menu__line"></div>
<a class="row" href="{{ route('tracks.index') }}">@include('portal.i', ['i' => 'route'])All my tracks</a>
