{{-- How professionals talk: a rule, how a beginner says it, and the professional version after a try. --}}
@extends('layouts.app')

@php $guide = $content['guide'] ?? []; $title = $guide['title'] ?? 'How professionals talk'; @endphp

@section('title', $title)
@section('crumb', $title)

@section('content')
<div class="page read-page">
    <header class="ph"><div><h1>{{ $title }}</h1><p>{{ $content['intro'] ?? '' }}</p></div></header>

    @foreach($guide['sections'] ?? [] as $s)
        <section class="box box__in rule" x-data="{ pro: false }">
            <h2>{{ $s['heading'] }}</h2>
            <p class="muted">{{ $s['body'] }}</p>
            <div class="sayings"><p class="saying is-weak"><small>A beginner</small>{{ $s['weak'] }}</p>
                <button type="button" class="b" x-show="!pro" @click="pro = true">How would you say it? Then press</button>
                <p class="saying is-strong" x-show="pro" x-cloak><small>A professional</small>{{ $s['strong'] }}</p></div>
        </section>
    @endforeach

    @if(!empty($guide['habits']))<section class="box box__in"><h2 class="h2">Small habits that make a big difference</h2><ul class="dots-in" style="margin-top:10px">@foreach($guide['habits'] as $h)<li>{{ $h }}</li>@endforeach</ul></section>@endif

    <section>
        <h2 class="h2">What your speaking is rated on</h2>
        <p class="muted small-t" style="margin:2px 0 12px">Six parts, each from 1 ({{ mb_strtolower($content['rating_labels']['1'] ?? 'not yet') }}) to 4 ({{ mb_strtolower($content['rating_labels']['4'] ?? 'strong') }}). Reviewers use the same six for the communication score of your chapter projects.</p>
        <div class="box parts">@foreach($content['standard'] ?? [] as $d)<details {{ $loop->first ? 'open' : '' }}><summary><b>{{ $d['label'] }}</b><span class="parts__q">{{ $d['question'] }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'turn'])</summary><div class="parts__in"><p>{{ $d['what_it_means'] }}</p>@if(!empty($d['levels']))<ol class="levels">@foreach($d['levels'] as $n => $t)<li><i>{{ $n }}</i>{{ $t }}</li>@endforeach</ol>@endif</div></details>@endforeach</div>
    </section>
    @if(!empty($content['example_note']))<p class="faint small-t">{{ $content['example_note'] }}</p>@endif
    @include('portal.parts.onward', ['go' => ['icon' => 'mic', 'small' => 'Now you', 'title' => 'Say a moment out loud', 'note' => 'Your chapter has one waiting. The structure walks along while you speak.', 'url' => route('language.index'), 'cta' => 'Speak']])
</div>
@endsection
