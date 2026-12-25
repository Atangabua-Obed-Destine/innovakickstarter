{{-- The portfolio an employer opens: only work a person of the team reviewed and approved. --}}
@extends('layouts.page')

@php
    $about = trim(($fellow->headline ? rtrim($fellow->headline, '.') . '. ' : '') . ($track ? "{$levelTitle} in {$track->name}. " : '') . 'Every project here was reviewed by the I-NNOVA team.');
    $name = explode(' ', trim($fellow->name))[0];
@endphp

@section('title', $fellow->name)
@section('tone', $tone)
@section('meta')
    <meta name="description" content="{{ $about }}">
    <link rel="canonical" href="{{ $address }}">
    <meta property="og:title" content="{{ $fellow->name }}{{ $levelTitle ? ', ' . $levelTitle : '' }}">
    <meta property="og:description" content="{{ $about }}">
    <meta property="og:type" content="profile">
    <meta property="og:url" content="{{ $address }}">
    @if($fellow->avatar)<meta property="og:image" content="{{ $fellow->avatar }}">@endif
    @unless($fellow->is_public)<meta name="robots" content="noindex">@endunless
@endsection
@section('top')@if(auth()->id() === $fellow->id)<a class="b b--s" href="{{ \App\Support\Portals::fromSite(route('profile.show')) }}">Back to my profile</a>@endif @endsection

@section('content')
@unless($fellow->is_public)<div class="note">@include('portal.i', ['i' => 'lock'])<div><p>Only you can see this page. Open it to employers on your profile.</p></div></div>@endunless
<div class="profile">
    <aside class="who">@include('profile._who')</aside>
    <div class="deeds">@include('profile._work')
        @if($projects->isEmpty())<div class="box empty"><h2>{{ $name }} is at the beginning</h2><p>Projects appear here when the I-NNOVA team approves them.</p></div>@endif</div>
</div>
@endsection
@section('end')<p>Projects, talks and certificates on this page were checked by the I-NNOVA team. To reach {{ $name }}, {{ isset($links['LinkedIn']) ? 'write on LinkedIn or ' : '' }}<a class="text-link" href="mailto:{{ \App\Models\AdminSetting::get('attestation_org_email', 'contact@i-nnovacmr.com') }}?subject={{ rawurlencode('About ' . $fellow->name) }}">write to us</a>.</p>@endsection
