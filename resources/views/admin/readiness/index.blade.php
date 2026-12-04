@extends('layouts.app')
@section('title', 'Client readiness')
@section('content')
@php $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500'; @endphp
<div class="space-y-5" x-data="{ add: false }">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-white">Client readiness</h1>
            <p class="text-dark-400 text-sm">Training, app testing, reports and sign-off for client launches (e.g. E-Ride). Client staff only see their programme.</p>
        </div>
        <button type="button" class="btn btn-primary" @click="add = !add">+ New programme</button>
    </div>
    @include('readiness._flash')

    <form x-show="add" x-cloak method="POST" action="{{ route('admin.readiness.store') }}" class="card p-5 grid gap-3 sm:grid-cols-2">
        @csrf
        <input name="name" class="{{ $input }}" required maxlength="160" placeholder="Programme name (e.g. E-Ride launch readiness)">
        <input name="client_name" class="{{ $input }}" required maxlength="160" placeholder="Client (e.g. E-RIDE)">
        <input name="slug" class="{{ $input }}" maxlength="80" placeholder="Short id (e.g. eride) — must match the content file">
        <input name="launch_target_on" type="date" class="{{ $input }}">
        <textarea name="description" rows="2" class="{{ $input }} sm:col-span-2" maxlength="3000" placeholder="What this programme is for"></textarea>
        <div><button class="btn btn-primary text-sm">Create</button></div>
    </form>

    <div class="grid gap-3">
        @forelse($programmes as $p)
            <a href="{{ route('admin.readiness.show', $p) }}" class="card p-5 hover:bg-dark-800 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-white font-semibold">{{ $p->name }} <span class="text-dark-500 text-sm font-normal">· {{ $p->client_name }} · {{ $p->slug }}</span></p>
                    <p class="text-dark-400 text-xs">{{ $p->roles_count }} roles · {{ $p->members_count }} people · {{ $p->reports_count }} reports{{ $p->launch_target_on ? ' · launch ' . $p->launch_target_on->format('j M Y') : '' }}</p>
                </div>
                <span class="badge {{ $p->status === 'active' ? 'badge-success' : ($p->status === 'signed_off' ? 'badge-primary' : 'badge-warning') }}">{{ \App\Models\Readiness\Programme::STATUSES[$p->status] }}</span>
            </a>
        @empty
            <div class="card p-6 text-dark-400">No programmes yet.</div>
        @endforelse
    </div>
</div>
@endsection
