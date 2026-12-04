@extends('layouts.app')
@section('title', 'Change password')
@section('content')
@php $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500'; @endphp
<div class="max-w-md space-y-4">
    <h1 class="text-2xl font-bold text-white">Change password</h1>
    @include('readiness._flash')
    <form method="POST" action="{{ route('readiness.password.update') }}" class="card p-6 space-y-3">
        @csrf
        <label class="block text-dark-300 text-sm">Current password (the temporary one you received)<input type="password" name="current_password" class="{{ $input }} mt-1" required autocomplete="current-password"></label>
        <label class="block text-dark-300 text-sm">New password (8+ characters, letters and numbers)<input type="password" name="password" class="{{ $input }} mt-1" required minlength="8" autocomplete="new-password"></label>
        <label class="block text-dark-300 text-sm">New password again<input type="password" name="password_confirmation" class="{{ $input }} mt-1" required autocomplete="new-password"></label>
        <button class="btn btn-primary">Save</button>
    </form>
</div>
@endsection
