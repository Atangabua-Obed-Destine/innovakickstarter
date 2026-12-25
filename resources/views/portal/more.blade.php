{{-- On phones: everything that is not in the bottom bar. --}}
<dialog class="win sheet" id="more" aria-label="All pages">
    <div class="sheet__grip"></div>
    <div class="sheet__in">
        <a class="row" href="{{ route('profile.show') }}"><span class="face face--l">@include('portal.face')</span><span style="min-width:0"><b class="block truncate">{{ $me->name }}</b><small>See my profile</small></span><span class="end">@include('portal.i', ['i' => 'right'])</span></a>
        <div style="margin-top:8px">@include('portal.looks')</div>
        @if($guide)<button type="button" class="row" style="margin-top:8px" data-close data-open="guide">@include('portal.i', ['i' => 'help'])How this page works</button>@endif
        @foreach(['career', 'people', 'me', 'learn', 'practice'] as $k)
            <h4>{{ $places[$k]['name'] }}</h4>
            <div class="sheet__grid">@foreach($places[$k]['pages'] as $p)<a href="{{ $p['url'] }}">@include('portal.i', ['i' => $p['icon']]){{ $p['name'] }}@if($p['note'])<span class="num">{{ $p['note'] }}</span>@endif</a>@endforeach</div>
        @endforeach
        @if(isset($fellowTracks) && $fellowTracks->count() > 1)<div style="margin-top:16px">@include('portal.tracks')</div>@endif
        <div style="margin-top:14px">@include('portal.install')
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="row">@include('portal.i', ['i' => 'out'])Sign out</button></form></div>
    </div>
</dialog>
@if(config('pwa.enabled'))
<dialog class="win" id="install-how" aria-labelledby="install-how-t" style="width:440px">
    <div class="box__in">
        <h2 id="install-how-t" style="font-size:20px;font-weight:600">How to install the app</h2>
        <ol data-for-ios hidden class="mt-4 list-decimal pl-5 space-y-2 muted"><li>Tap the Share button of your browser (the square with an arrow). If you do not see it, tap the three dots beside the address first, then "Share".</li><li>Choose "Add to Home Screen". If it is not in the list, tap "View More" first.</li><li>Tap "Add". The IKS icon appears with your other apps.</li></ol>
        <ol data-for-rest class="mt-4 list-decimal pl-5 space-y-2 muted"><li>Open this site in Chrome or Edge.</li><li>Open the browser's menu (the three dots at the top).</li><li>Choose "Install app" or "Add to Home screen". On a computer with Chrome it is under "Cast, save and share". On a Mac with Safari: open "File" at the top and choose "Add to Dock".</li></ol>
        <form method="dialog" style="display:flex;justify-content:flex-end;margin-top:20px"><button class="b b--main">Got it</button></form>
    </div>
</dialog>
@endif
