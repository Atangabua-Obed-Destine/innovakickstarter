{{-- A classmate's work at the left, what the lesson asked for and your review at the right. --}}
@extends('layouts.app')

@php
    $a = $progress->curriculumActivity;
    $first = explode(' ', trim($progress->fellow->name ?? 'your classmate'))[0];
    $kind = \App\Support\LessonShape::kind($a);
    $asks = collect((array) $a->evaluation_rubric)->map(fn ($c) => ['name' => trim((string) ($c['criterion'] ?? '')), 'says' => $c['description'] ?? null])->filter(fn ($c) => $c['name'] !== '');
    $says = [1 => 'Not there yet', 2 => 'Nearly', 3 => 'Good: it does what was asked', 4 => 'Strong', 5 => 'Excellent'];
@endphp

@section('title', "Review {$first}'s work")

@section('content')
<div class="page" x-data="{ rating: {{ (int) old('rating', 0) }}, says: {{ Js::from($says) }}, text: {{ Js::from((string) old('feedback', '')) }},
        start(t) { this.text = (this.text.trim() ? this.text.trimEnd() + '\n' : '') + t; this.$nextTick(() => { const f = this.$refs.f; f.focus(); f.setSelectionRange(f.value.length, f.value.length); }); } }">
    <header class="ph"><div><h1>Review {{ $first }}'s work</h1><p>{{ $a->title }}. {{ $kind['name'] }}, sent {{ $progress->submitted_at?->diffForHumans() }}. Fifteen honest minutes help {{ $first }}, and seeing how someone else solved it helps you.</p></div></header>

    <div class="two two--read">
        <div>
            <section class="box"><div class="box__head"><h2>What {{ $first }} sent</h2><a class="text-link end" href="{{ route('curriculum.activity.show', $a) }}">Open the lesson</a></div>
                <div class="box__in">@include('partials.curriculum.submission', ['submission' => $progress, 'activity' => $a, 'kind' => 'progress', 'fileId' => $progress->id, 'peer' => true])</div></section>
        </div>
        <aside>
            <form class="box box__in review" action="{{ route('curriculum.peer-review.submit', $progress) }}" method="POST">
                @csrf
                @if($asks->isNotEmpty())
                    <details class="review__asks"><summary class="ends"><b>What the lesson asks for</b>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary><ul class="dots-in">@foreach($asks as $c)<li><b>{{ $c['name'] }}</b>@if($c['says'])<small>{{ $c['says'] }}</small>@endif</li>@endforeach</ul></details>
                @endif
                <fieldset><legend>How good is it?</legend>
                    <div class="rate">@foreach($says as $n => $s)<label :class="rating >= {{ $n }} && 'is-on'" title="{{ $s }}"><input type="radio" class="sr" name="rating" value="{{ $n }}" x-model.number="rating" required><span>{{ $n }}</span></label>@endforeach</div>
                    <p class="faint" x-text="says[rating] ?? 'Three means it does what was asked.'">Three means it does what was asked.</p>
                </fieldset>
                <label><b>Tell {{ $first }} what you saw</b>
                    <textarea class="field" name="feedback" rows="6" maxlength="2000" x-ref="f" x-model="text" placeholder="Name one thing that works and one thing to do better."></textarea></label>
                <div class="chips" style="margin-top:8px"><button type="button" class="chip" @click="start('What works well: ')">What works</button><button type="button" class="chip" @click="start('I did not understand ')">What I did not understand</button><button type="button" class="chip" @click="start('Next time, try to ')">What to do better</button></div>
                @error('feedback')<p class="tells is-no">{{ $message }}</p>@enderror
                <button type="submit" class="b b--main b--l" style="width:100%;margin-top:16px" :disabled="!rating">Send my review</button>
            </form>
        </aside>
    </div>
</div>
@endsection
