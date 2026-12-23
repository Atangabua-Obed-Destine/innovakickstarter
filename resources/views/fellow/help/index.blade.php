{{-- Ask a person from the team, and every question so far with its answer. --}}
@extends('layouts.app')

@section('title', 'Ask a person')

@section('content')
<div class="page">
    <header class="ph"><div><h1>Ask a person</h1><p>Hints are not enough, or it is not about a lesson at all? Write to the team. The clearer you say it, the faster you go on.</p></div></header>
    <div class="two">
        <div>
            <section class="box askbox">@include('partials.help.ask', ['inline' => true, 'about' => $about])</section>
            <section>
                <h2 class="h2">My questions</h2>
                @if($requests->isEmpty())
                    <div class="box empty"><h3>No question yet</h3><p>Asking in time is what professionals do. Twenty minutes stuck is the moment, not two days.</p></div>
                @else
                    <ul class="box talks">
                        @foreach($requests as $r)
                            <li>
                                <p class="talks__h"><span class="faint">{{ $r->created_at->format('j F, H:i') }}</span>@if($r->activity)<a class="text-link" href="{{ route('curriculum.activity.show', $r->activity) }}">{{ $r->activity->title }}</a>@endif<span class="state {{ $r->status === 'answered' ? 's-done' : 's-wait' }}">{{ $r->status === 'answered' ? 'Answered' : 'With the team' }}</span></p>
                                <div class="mc-msg mc-user"><span>{{ $r->question }}</span></div>
                                @if($r->answer)<div class="talks__a"><span class="face" aria-hidden="true">{{ $r->answerer ? collect(explode(' ', $r->answerer->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->join('') : 'IK' }}</span><div class="mc-msg mc-bot"><div class="lesson-md">{{ \App\Support\LessonMarkdown::render($r->answer) }}</div></div></div><p class="faint small-t talks__w">{{ $r->answerer?->name ?? 'The team' }}, {{ $r->answered_at?->diffForHumans() }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
        <aside>
            @if($mentor)<section class="box side"><div class="box__head"><h2>Faster, for lessons</h2></div><div class="box__in"><div class="meet"><span class="face face--l" aria-hidden="true">{{ $mentor['initials'] }}</span><div><b>{{ $mentor['name'] }}</b><small>AI mentor, answers at once</small></div></div><div class="acts"><a class="b" href="{{ route('ai-mentor.index') }}">Ask {{ $mentor['short'] }}</a></div></div></section>@endif
            <section class="box side"><div class="box__head"><h2>What to write here</h2></div><div class="box__in"><ul class="dots-in">
                <li>You are stuck, and the hints did not help.</li>
                <li>You think a review or a mark is not right.</li>
                <li>Fees, attendance, a certificate, or a week you cannot work.</li>
                <li>Something in the portal is broken.</li>
            </ul></div></section>
        </aside>
    </div>
</div>
@endsection
