{{-- The fellow's presentations, what to present next, and five minutes that work for their track. --}}
@extends('layouts.app')

@section('title', 'Presentations')

@php $done = $presentations->where('status', \App\Models\Presentation::STATUS_APPROVED); $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 1), '0'), '.'); @endphp

@section('content')
@php $hold = \App\Support\Portal::hold(auth()->user()); @endphp
<div class="page">
    <header class="ph"><div><h1>Presentations</h1><p>You showed your work to people: a demo, a talk or a workshop. The team reviews it, and what they approve lifts your Career Capital and goes on your profile.</p></div>
        @if($presentations->isNotEmpty() && !$hold)<div class="ph__go"><a class="b b--main" href="{{ route('presentations.create') }}">@include('portal.i', ['i' => 'plus'])Add a presentation</a></div>@endif</header>

    @include('portal.parts.hold')
    <div class="two">
        <div>
            @if($presentations->isEmpty())
                <section class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'pr', 'full' => true])</div>
                    <h2>Your first five minutes on stage</h2>
                    <p>Show a project on Presentation Day, in your school or to your team. Then add it here with a photo, your slides or a recording.</p>
                    @unless($hold)<a class="b b--main" href="{{ route('presentations.create') }}">Add a presentation</a>@endunless</section>
            @else
                <section class="box"><ul class="rows">
                    @foreach($presentations as $p)
                        <li><a class="rows__r" href="{{ route('presentations.show', $p) }}"><span class="rows__i {{ $p->status === 'approved' ? 'is-done' : '' }}">@include('portal.i', ['i' => ['approved' => 'check', 'changes_requested' => 'back'][$p->status] ?? 'play'])</span>
                            <span class="rows__t"><b>{{ $p->title }}</b><small>{{ $p->kindLabel() }} at {{ $p->event_name }}, {{ $p->presented_at?->format('j M Y') }}</small></span>
                            @if($p->status === 'approved' && $p->category_boosts)<span class="rows__e only-wide"><b>+{{ $num(array_sum($p->category_boosts)) }}</b></span>@endif
                            <span class="state {{ $p->tone() }}">{{ $p->statusLabel() }}</span></a></li>
                    @endforeach
                </ul></section>
            @endif
            @if($next && !$hold)
                <a class="box onward onward--big is-still" href="{{ route('presentations.create', ['about' => $next->curriculum_activity_id]) }}">
                    <span class="onward__i">@include('portal.i', ['i' => 'spark', 'ic' => 'i--l'])</span>
                    <span class="onward__t"><small>Ready to present, approved with {{ $next->score_awarded }} out of 100</small><b>{{ $next->curriculumActivity->title }}</b><span>Show it to people, then add it here.</span></span>
                    <span class="onward__go">Use it @include('portal.i', ['i' => 'arrow'])</span></a>
            @endif
        </div>
        <aside>
            <section class="box box__in">
                <h2 class="h2">Five minutes, five things</h2>
                <ol class="numbered">@foreach(\App\Support\Portal::demo($track?->slug) as $line)<li>{{ $line }}</li>@endforeach</ol>
                @if($speaks)<p class="muted small-t" style="margin-top:12px">Say it out loud once before the day. <a class="text-link" href="{{ route('language.index') }}">Practise speaking</a></p>@endif
            </section>
        </aside>
    </div>
</div>
@endsection
