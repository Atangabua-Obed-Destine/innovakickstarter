@extends('layouts.door')

@section('title', 'Check an attestation')
@section('description', 'Check that an I-NNOVA internship attestation is real, with its reference and verification code.')
@section('side') @guest<a class="btn btn--s btn--soft" href="{{ route('login') }}">Sign in</a>@endguest @endsection

@section('content')
<div class="solo">
    <h1 class="h2 words" data-in>@foreach(['Check', 'an', 'attestation'] as $i => $w)<span style="--w:{{ $i }}">{{ $w }}</span>@if($i < 2) @endif @endforeach</h1>
    <div class="perched">
        @include('door.kick')
        <form class="card" method="POST" action="{{ route('attestation.find') }}" data-send="Checking…">
            @csrf
            <p>Both are printed beside the QR code on the document.<br><span lang="fr" class="hint">Les deux sont imprimés à côté du QR code sur le document.</span></p>
            @include('door.field', ['name' => 'reference', 'label' => 'Reference / Référence', 'value' => old('reference'), 'required' => true, 'max' => 30, 'placeholder' => 'IKS-ATT-2026-0001', 'class' => 'field--code', 'autocomplete' => 'off'])
            @include('door.field', ['name' => 'code', 'label' => 'Verification code / Code de vérification', 'value' => old('code'), 'required' => true, 'max' => 12, 'placeholder' => 'XXXX-XXXX', 'class' => 'field--code', 'autocomplete' => 'off'])
            <button type="submit" class="btn btn--main btn--wide">Check / Vérifier</button>
        </form>
    </div>
</div>
@endsection
