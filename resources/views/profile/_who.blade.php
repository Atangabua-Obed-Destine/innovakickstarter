{{-- Who this is: photo, name, level, story and links. Used by the fellow's own page and by the page employers see. --}}
@php
    $me = $fellow;
    $net = ['LinkedIn' => 'link', 'GitHub' => 'code', 'Website' => 'pin'];
    $short = fn ($u) => rtrim(preg_replace('#^https?://(www\.)?#i', '', $u), '/');
@endphp
<div class="who__top">
    <span class="face who__face">@include('portal.face')@if($mine)<a class="who__cam" href="{{ route('profile.edit') }}#f-photo" aria-label="{{ $fellow->avatar ? 'Change your photo' : 'Add a photo' }}" data-tip="{{ $fellow->avatar ? 'Change your photo' : 'Add a photo' }}">@include('portal.i', ['i' => 'camera'])</a>@endif</span>
    <div><h1>{{ $fellow->name }}</h1>@if($fellow->headline)<p class="who__line">{{ $fellow->headline }}</p>@endif</div>
</div>
@if($track)<p class="who__level"><span class="tcard__i">@include('portal.i', ['i' => \App\Support\Portal::sign($track->name)])</span><span><b>{{ $levelTitle }}</b><small>{{ $track->name }}</small></span></p>@endif
@if($fellow->bio)<p class="who__bio">{{ $fellow->bio }}</p>@elseif($mine)<p class="muted">Two or three sentences about you go here.</p>@endif
@if($mine)
    <div class="acts who__acts"><a class="b" href="{{ route('profile.edit') }}">@include('portal.i', ['i' => 'pencil'])Edit my profile</a>
        <div class="menu" data-menu><button type="button" class="b" aria-expanded="false">@include('portal.i', ['i' => 'send'])Share</button>
            <div class="menu__box who__share" hidden>
                <button type="button" class="row" @click="copy()">@include('portal.i', ['i' => 'link'])<span x-text="copied ? 'Copied' : 'Copy the link'">Copy the link</span></button>
                <a class="row" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode('Have a look at my portfolio: ' . $address) }}">@include('portal.i', ['i' => 'phone'])WhatsApp</a>
                <a class="row" target="_blank" rel="noopener" href="https://www.linkedin.com/sharing/share-offsite/?url={{ rawurlencode($address) }}">@include('portal.i', ['i' => 'users'])LinkedIn</a>
                <a class="row" target="_blank" href="{{ route('public.profile.show', $fellow) }}">@include('portal.i', ['i' => 'eye'])See it as an employer</a>
            </div></div></div>
    <button type="button" class="tick who__open" role="switch" :aria-checked="String(open)" aria-checked="{{ $fellow->is_public ? 'true' : 'false' }}" @click="flip()"><i></i><span x-text="open ? 'Employers can see this page' : 'Only you can see this page'">{{ $fellow->is_public ? 'Employers can see this page' : 'Only you can see this page' }}</span></button>
    <p class="err" x-show="error" x-text="error" x-cloak role="alert"></p>
@endif
<ul class="who__facts">
    @if($fellow->location)<li>@include('portal.i', ['i' => 'pin']){{ $fellow->location }}</li>@endif
    @if($start && $fellow->open_to_opportunities)<li>@include('portal.i', ['i' => 'calendar']){{ $start }}</li>@endif
    @foreach($links as $label => $url)<li>@include('portal.i', ['i' => $net[$label] ?? 'link'])<a class="text-link cut" href="{{ $url }}" target="_blank" rel="noopener noreferrer nofollow" aria-label="{{ $label }}">{{ $short($url) }}</a></li>@endforeach
    <li>@include('portal.i', ['i' => 'clock'])Here since {{ $fellow->created_at->format('F Y') }}</li>
</ul>
@if($can)<div><h2 class="who__h">Can do</h2><p class="chips">@foreach($can as $c)<span class="chip chip--still">{{ $c }}</span>@endforeach</p></div>@endif
@if($medals)<div><h2 class="who__h">@if($mine)<a href="{{ route('curriculum.badges') }}">Chapters finished</a>@else Chapters finished @endif</h2><p class="who__medals">@foreach($medals as $m)<span class="is-won" data-tip="{{ $m['name'] }}" tabindex="0"><span class="medal medal--s" style="--v: 1"><b>{{ $m['number'] ?? '★' }}</b></span></span>@endforeach</p></div>@endif
