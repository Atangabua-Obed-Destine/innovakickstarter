{{-- A message from the team: stands on the next page until the fellow presses "I've read this" (the team sees who read it).
     Not shown while an admin views the account, so nobody ticks it for the fellow. --}}
@php
    $news = app(\App\Services\AnnouncementService::class);
    $told = session()->has('impersonate_original_id') ? null : $news->pendingFor(auth()->user());
    $msg = $told?->announcement;
    if ($msg) {
        $news->markSeen($told);
        $after = $news->pendingCount(auth()->user()) - 1;
    }
@endphp
@if($msg)
<dialog class="win guide" id="team-message" data-auto data-stay aria-labelledby="team-message-title">
    <div class="guide__top"><span class="face face--l" aria-hidden="true">@if($msg->sender)@include('portal.face', ['me' => $msg->sender])@endif</span><div><h2 id="team-message-title">{{ $msg->title }}</h2><p class="muted">{{ $msg->sender?->name ?? 'The I-NNOVA team' }}, {{ $msg->created_at->format('j F') }}</p></div></div>
    @if($msg->kind !== 'message')<div class="note {{ $msg->kind === 'sanction' ? 'note--bad' : 'note--warn' }}">@include('portal.i', ['i' => 'alert'])<div><p>This one is important. Read it to the end.</p></div></div>@endif
    <p class="told">{{ $msg->body }}</p>
    <form method="POST" action="{{ route('announcements.acknowledge', $told) }}">@csrf
        <footer>@if($after > 0)<span class="faint">{{ $after }} more after this one</span>@endif
            @if(\App\Services\Bubble\Bubble::side(auth()->user(), request()))<button type="button" class="b" data-write-back="msg:{{ $told->id }}">Write back</button>@endif
            <button class="b {{ $msg->action_url ? '' : 'b--main' }}">I've read this</button>@if($msg->action_url)<button class="b b--main" name="open" value="1">{{ $msg->action_label ?: 'Open it' }}</button>@endif</footer></form>
</dialog>
@endif
