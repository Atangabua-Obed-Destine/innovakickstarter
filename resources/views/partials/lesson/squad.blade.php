{{-- Squad chapters: the fellow's squad (or a "being formed" note). Expects $squad (?Squad) and $squadWaiting (int). --}}
@if($squad)
    <section class="box" id="squad">
        <div class="box__head">@include('portal.i', ['i' => 'group'])<h2>{{ $squad->name }}</h2><span class="end">Your squad</span></div>
        <p class="steps__say">You build this chapter as a team. Agree on a plan, share one repository, review each other's work, and keep your own commits and reviews visible: you are marked on your part and on the team result.</p>
        <ul class="team">
            @foreach($squad->members as $m)
                <li><span class="face">{{ collect(explode(' ', (string) $m->fellow?->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}</span>
                    <span><b>{{ $m->fellow?->name }}{{ $m->fellow_id === auth()->id() ? ' (you)' : '' }}</b><small>{{ app(\App\Services\PathwayService::class)->title($squad->track, $m->pathway) ?? 'Pathway not chosen' }}@if($m->fellow?->github_url) · <a class="text-link" href="{{ $m->fellow->github_url }}" target="_blank" rel="noopener">GitHub</a>@endif</small></span></li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('curriculum.squad.repo', $squad) }}" class="ask box__in">
            @csrf
            <input type="url" name="repo_url" value="{{ $squad->repo_url }}" placeholder="Your squad's repository: https://github.com/…" maxlength="300" class="field" aria-label="Squad repository">
            <button type="submit" class="b">Save</button>
            @if($squad->repo_url)<a href="{{ $squad->repo_url }}" target="_blank" rel="noopener" class="b">Open it</a>@endif
        </form>
    </section>
@else
    <div class="note" id="squad">@include('portal.i', ['i' => 'group'])<div><p><b>Your squad is being formed</b></p>
        <p class="muted">This chapter is team work. The I-NNOVA team groups fellows who reach it into small squads that mix pathways, and you get a message with the names.@if($squadWaiting > 1) {{ $squadWaiting }} fellows are waiting for a squad right now.@endif Until then, read the lessons of this chapter and set up your tools.</p></div></div>
@endif
