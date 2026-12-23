<a class="row" href="{{ route('profile.show') }}"><span class="face face--l">@include('portal.face')</span><span style="min-width:0"><b class="block truncate">{{ $me->name }}</b><small class="truncate">{{ $me->email }}</small></span></a>
<div style="padding:8px 0 0">@include('portal.looks')</div>
<div class="menu__line"></div>
<a class="row" href="{{ route('profile.edit') }}">@include('portal.i', ['i' => 'pencil'])Edit my profile</a>
<a class="row" href="{{ route('growth.index') }}">@include('portal.i', ['i' => 'growth'])My growth</a>
<a class="row" href="{{ route('fees.index') }}">@include('portal.i', ['i' => 'wallet'])My fees</a>
<a class="row" href="{{ route('tracks.index') }}">@include('portal.i', ['i' => 'route'])Tracks</a>
@include('portal.install')
<div class="menu__line"></div>
<form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="row">@include('portal.i', ['i' => 'out'])Sign out</button></form>
