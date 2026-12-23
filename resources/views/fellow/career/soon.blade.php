@extends('layouts.app')

@section('title', 'Job Market')

@section('content')
<div class="page"><div class="box empty"><div class="empty__kick">@include('landing.kick', ['id' => 'soon', 'full' => true])</div>
    <h1>We are still reading adverts for {{ $track->name }}</h1><p>Soon you see here what employers ask for and how much of it you can prove. Approved projects are the proof they all look for.</p>
    <a class="b b--main" href="{{ route('curriculum.index') }}">Open my Curriculum</a></div></div>
@endsection
