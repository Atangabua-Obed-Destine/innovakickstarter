{{-- The AI mentor on a page of its own: the talk, good first questions for this fellow, and the way to a person. --}}
@extends('layouts.app')

@section('title', $persona['name'])
@section('crumb', 'AI mentor')

@section('content')
<div class="page">
    <header class="ph"><div><h1>Ask {{ $persona['name'] }}</h1><p>{{ $persona['title'] }}, and your AI mentor. Knows your lessons, your work and what came back. Gives hints and good questions, not the answers to graded work.</p></div></header>
    @if($live)<div class="note note--info">@include('portal.i', ['i' => 'flag'])<div>You are in <a class="text-link" href="{{ route('rounds.show', $live) }}">{{ $live->title }}</a>. {{ $persona['short'] }} comes back when it ends. Good luck!</div></div>@endif
    <div class="two">
        <div>
            @include('partials.mentor.chat', ['track' => $track, 'contextType' => 'general', 'contextId' => null, 'inline' => true, 'draft' => $ask])
            <p class="faint small-t">The mentor is an AI and can be wrong, so check what matters. The talk is saved, and the team may read it to make the mentor better.</p>
        </div>
        <aside>
            <section class="box side"><div class="box__head"><h2>Start with one of these</h2></div><ul class="starts">
                @foreach($starters as $s)<li><button type="button" @click="$dispatch('mentor-{{ $s['open'] ? 'draft' : 'ask' }}', { message: {{ Js::from($s['ask']) }} })"><span>{{ $s['label'] }}</span>@include('portal.i', ['i' => $s['open'] ? 'pencil' : 'arrow'])</button></li>@endforeach
            </ul></section>
            <section class="box side"><div class="box__head"><h2>Better answers</h2></div><div class="box__in"><ul class="dots-in">
                <li>In a lesson or a challenge, use the button there. {{ $persona['short'] }} then sees what you see.</li>
                <li>Copy the error message whole, not only its last line.</li>
                <li>Say what you tried. The answer starts from there.</li>
            </ul></div></section>
            <section class="box side"><div class="box__head"><h2>Rather a person?</h2></div><div class="box__in"><p class="muted small-t">Somebody from the team answers, usually within a day.</p><div class="acts"><button type="button" class="b" @click="$dispatch('ask-human', { question: '' })">Ask a person</button></div></div></section>
        </aside>
    </div>
</div>
@endsection
