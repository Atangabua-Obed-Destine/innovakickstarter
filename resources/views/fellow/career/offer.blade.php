@extends('layouts.app')

@section('title', 'Your mock job offer')
@section('crumb', 'Your mock job offer')
@section('deep', '1')

@section('content')
@php
    $fellow = auth()->user();
    $first = explode(' ', trim($fellow->name))[0];
    $company = $experience?->company() ?? 'I-NNOVA Kickstarter';
    $manager = $experience?->manager();
    $strengths = collect($ready['taught'])->filter(fn ($s) => $s['p']['proof'] >= 0.75)->pluck('label')->take(6);
    $passed = collect($hiringLoop)->where('status', 'passed')->pluck('name');
@endphp
<style>
    .of-paper { position: relative; max-width: 760px; background: #fff; color: #221c31; border-radius: 6px; padding: 48px 56px; box-shadow: var(--shade); overflow: hidden; line-height: 1.6; }
    .of-paper::before { content: 'MOCK OFFER'; position: absolute; top: 42%; left: 50%; transform: translate(-50%, -50%) rotate(-24deg); font-size: 96px; font-weight: 800; color: rgba(124, 58, 237, .06); white-space: nowrap; pointer-events: none; }
    .of-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; border-bottom: 2px solid #7c3aed; padding-bottom: 14px; }
    .of-sig { font-family: 'Segoe Script', 'Brush Script MT', cursive; font-size: 26px; color: #1e3a8a; }
    .of-paper h2 { font-size: 18px; font-weight: 700; margin-top: 20px; } .of-paper li { margin: 3px 0; } .of-paper a { color: #6d28d9; text-decoration: underline; }
    @media print { body > :not(main), .bar, .of-noprint { display: none !important; } .of-paper { box-shadow: none; } }
    @media (max-width: 640px) { .of-paper { padding: 28px 20px; } .of-paper::before { font-size: 52px; } }
</style>
<div class="page">
    <header class="ph of-noprint" data-cheer="offer-{{ $track->id }}"><div><h1>You are ready for this job</h1><p>This letter is practice. The work behind it is real, and so are the next steps in it.</p></div>
        <div class="ph__go"><button type="button" class="b" onclick="window.print()">Print or save as PDF</button></div></header>

    <div class="of-paper">
        <div class="of-head">
            <div>
                <p style="font-size: 22px; font-weight: 700; color: #6d28d9">{{ $company }}</p>
                <p style="font-size: 12px; color: #6b7280">{{ $experience?->team() ?? $track->name }}, a training company of I-NNOVA Kickstarter</p>
            </div>
            <p style="font-size: 13px; color: #6b7280; text-align: right">{{ $enrolment->offer_unlocked_at->format('j F Y') }}<br>Ref. MOCK-{{ str_pad((string) $fellow->id, 4, '0', STR_PAD_LEFT) }}</p>
        </div>

        <p style="margin-top: 22px">Dear {{ $first }},</p>
        <p style="margin-top: 12px">We are delighted to offer you the role of <strong>{{ $role['title'] }}</strong> in our {{ $experience?->team() ?? 'team' }}. This is a <strong>mock offer</strong>: it celebrates that you now have reviewed proof for <strong>{{ $ready['percent'] }}%</strong> of what real {{ $role['title'] }} adverts ask for, and that you passed the key stages of a real hiring process.</p>

        <h2>Why we would hire you</h2>
        <ul style="list-style: disc; padding-left: 20px">
            @foreach($strengths as $s)<li>{{ $s }}: proven with reviewed work</li>@endforeach
        </ul>

        <h2>Interview stages you passed</h2>
        <ul style="list-style: disc; padding-left: 20px">
            @foreach($passed as $p)<li>{{ $p }}</li>@endforeach
        </ul>

        <h2>Your next steps (the real ones)</h2>
        <ol style="list-style: decimal; padding-left: 20px">
            <li>Make your <a href="{{ route('profile.show') }}">portfolio</a> public and add its link to your CV and LinkedIn.</li>
            <li>Find 5 real junior adverts and check each with <a href="{{ route('career.index', ['tab' => 'advert']) }}">You vs a job advert</a>; apply to the ones above 70%.</li>
            <li>Close the gaps that remain{{ $ready['gap'] ? ', starting with ' . $ready['gap']['label'] : '' }}.</li>
            <li>Ask the I-NNOVA team for a referral or a recruiter introduction.</li>
        </ol>

        <p style="margin-top: 22px">We are proud of how far you have come. Now go and get the real one.</p>
        <p style="margin-top: 18px">Warm regards,</p>
        <p class="of-sig">{{ $manager['name'] ?? 'The I-NNOVA team' }}</p>
        <p style="font-size: 13px; color: #6b7280">{{ $manager['title'] ?? 'I-NNOVA Kickstarter' }}</p>
        <p style="margin-top: 26px; font-size: 11px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 8px">This is not an employment contract. {{ $company }} is the fictional company of the I-NNOVA Kickstarter {{ $track->name }} track; this letter recognises job-readiness, measured against real job adverts.</p>
    </div>
</div>
@endsection
