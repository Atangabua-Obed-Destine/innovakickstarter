{{-- The internship attestation: four steps to it, then the document, its link and LinkedIn. --}}
@extends('layouts.app')

@section('title', 'My attestation')

@php
    $ended = $eligibility['checks'][0]['passed'] ?? false;
    $clear = $eligibility['checks'][1]['passed'] ?? false;
    $end = $profile?->approved_end_date;
    $steps = [
        ['Your internship ends', $ended, $ended ? 'It ended on ' . $end->format('j F Y') . '.' : ($end ? 'On ' . $end->format('j F Y') . '.' : 'The team sets the date.')],
        ['Your fees are settled', $ended && $clear, $clear ? 'Nothing is open.' : ($eligibility['checks'][1]['detail'] ?? 'Something is still open') . '.'],
        ['The team reads your work', (bool) $issued, $issued ? 'They read it and signed.' : 'They look at everything you did and choose the mention.'],
        ['You get the document', (bool) $issued, $issued ? 'On ' . $issued->issued_at->format('j F Y') . '.' : 'You get a notification, and it stands on this page.'],
    ];
    $at = collect($steps)->search(fn ($s) => !$s[1]);
@endphp

@section('content')
<div class="page page--mid">
    <header class="ph"><div><h1>My attestation</h1><p>The signed paper about your internship, in English and French. Anyone can check that it is real.</p></div></header>

    @if(!$profile)
        <div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'att', 'full' => true])</div><h2>No internship here</h2><p>There is no internship on your account, so there is no attestation to prepare. Is that wrong? Write to the team.</p><a class="b b--main" href="{{ route('help.index') }}">Ask the team</a></div>
    @else
        @if($issued)
            <section class="box paper-c" data-cheer="attestation-{{ $issued->id }}">
                <div class="paper-c__t"><div><p class="faint small-t">Attestation of internship</p><h2>{{ auth()->user()->name }}</h2><p>{{ $issued->mention_en }} <span class="faint">/ {{ $issued->mention_fr }}</span></p><p class="faint small-t fig">{{ $issued->reference }}</p></div><span aria-hidden="true">@include('landing.kick', ['id' => 'att', 'full' => true])</span></div>
                <div class="acts"><a class="b b--main b--l" href="{{ route('fellow.attestation.download') }}">@include('portal.i', ['i' => 'down'])Download it</a>
                    <a class="b b--l" target="_blank" rel="noopener" href="https://www.linkedin.com/profile/add?{{ http_build_query(['startTask' => 'CERTIFICATION_NAME', 'name' => 'Internship attestation', 'organizationName' => 'I-NNOVA CMR', 'issueYear' => $issued->issued_at->format('Y'), 'issueMonth' => $issued->issued_at->format('n'), 'certUrl' => $issued->verify_url, 'certId' => $issued->reference]) }}">Add it to LinkedIn</a></div>
                <div class="paper-c__l" x-data="{ done: false }"><p class="muted">Send this link to your school or an employer. It shows the same record as the QR code on the paper.</p>
                    <div class="ask"><input class="field" readonly value="{{ $issued->verify_url }}" aria-label="The link to check it" x-ref="at" @focus="$el.select()"><button type="button" class="b" @click="navigator.clipboard?.writeText($refs.at.value).then(() => { done = true; setTimeout(() => done = false, 2200) }) ?? $refs.at.select()" x-text="done ? 'Copied' : 'Copy the link'">Copy the link</button></div></div>
            </section>
        @elseif($current && $current->isRevoked())
            <div class="note note--bad">@include('portal.i', ['i' => 'alert'])<div><p><b>Attestation {{ $current->reference }} is not valid any more</b></p><p>{{ $current->revocation_reason }}</p><p><a class="text-link" href="{{ route('help.index') }}">Write to the team</a> if this is not right.</p></div></div>
        @endif

        @if($ended && !$clear)
            <section class="box callout"><span class="rows__i">@include('portal.i', ['i' => 'wallet'])</span><div><h2>One thing stands in the way</h2><p>Your attestation is on hold until your outstanding fees are settled.</p></div><a class="b b--main" href="{{ route('fees.index') }}">See my fees</a></section>
        @endif

        @if(!$issued)
            <ol class="box loop steps-to">@foreach($steps as $n => [$name, $done, $says])
                <li class="{{ $done ? 'is-passed' : ($n === $at ? 'is-practising' : '') }}"><span class="loop__n">@if($done)@include('portal.i', ['i' => 'check'])@else{{ $n + 1 }}@endif</span><div><h3>{{ $name }}</h3><p>{{ $says }}</p></div></li>
            @endforeach</ol>
            @if(!$ended)<p class="faint">The more approved projects you have by then, the stronger the paper. <a class="text-link" href="{{ route('curriculum.index') }}">Open my Curriculum</a></p>@endif
        @endif
    @endif
</div>
@endsection
