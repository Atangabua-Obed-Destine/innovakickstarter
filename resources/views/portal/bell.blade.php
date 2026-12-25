@php $news = $me->notifications()->latest()->limit(6)->get(); @endphp
<div class="menu__head"><span>Notifications</span>@if($unread)<form action="{{ route('notifications.mark-all-read') }}" method="POST">@csrf<button type="submit" class="text-link" style="font-size:13px">Mark all as read</button></form>@endif</div>
@forelse($news as $n)
    <a class="row" style="align-items:flex-start" href="{{ $n->action_url ? route('notifications.open', $n) : route('notifications.index') }}">
        <span style="width:8px;height:8px;margin-top:7px;border-radius:50%;flex:none;background:{{ $n->read_at ? 'transparent' : 'var(--violet)' }}"></span>
        <span style="min-width:0"><b style="font-weight:{{ $n->read_at ? 500 : 640 }}">{{ $n->title }}</b><small class="line-clamp-2">{{ $n->message }}</small><small>{{ $n->created_at->diffForHumans() }}</small></span></a>
@empty
    <div class="empty" style="padding:16px 12px 24px"><div class="empty__kick">@include('landing.kick', ['id' => 'bell'])</div><p>All read. I will tell you when something happens.</p></div>
@endforelse
@if($news->isNotEmpty())<div class="menu__line"></div><a class="row" style="justify-content:center;color:var(--link);font-weight:560" href="{{ route('notifications.index') }}">See all</a>@endif
