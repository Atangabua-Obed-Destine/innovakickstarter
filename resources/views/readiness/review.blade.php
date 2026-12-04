@extends('layouts.app')
@section('title', 'Confirm checklists · ' . $programme->name)
@section('content')
@php $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500'; @endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'review'])
    <p class="text-dark-400 text-sm">Confirm an item only when you saw the person do it, or the proof clearly shows it. Send it back with a short note if not.</p>

    @forelse($checks->groupBy('status') as $status => $group)
        <h2 class="text-white font-semibold">{{ ['submitted' => '⏳ Waiting for you', 'returned' => '↩️ Sent back', 'confirmed' => '✅ Confirmed'][$status] ?? $status }} ({{ $group->count() }})</h2>
        <div class="space-y-3">
            @foreach($group as $c)
                <div class="card p-4" x-data="{ back: false }">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-white">{{ $c->item->title }} @if($c->item->is_gate)<span class="badge badge-warning">launch gate</span>@endif</p>
                            <p class="text-dark-400 text-xs">{{ $c->member->user->name }} · {{ $c->member->role?->name }}{{ $c->member->organisation ? ' · ' . $c->member->organisation : '' }} · {{ $c->submitted_at?->diffForHumans() }}</p>
                            @if($c->note)<p class="text-dark-200 text-sm mt-2" style="white-space: pre-line">{{ $c->note }}</p>@endif
                            @if($c->evidence_path)
                                <a href="{{ route('readiness.file', [$programme, $c->evidence_path]) }}" target="_blank" rel="noopener" class="inline-block mt-2">
                                    @if(preg_match('/\.(png|jpe?g|webp|gif)$/i', $c->evidence_path))<img src="{{ route('readiness.file', [$programme, $c->evidence_path]) }}" alt="Proof" style="max-height: 160px; border-radius: .5rem">@else<span class="btn btn-secondary text-xs">📎 Open proof</span>@endif
                                </a>
                            @endif
                            @if($c->review_note)<p class="text-dark-400 text-xs mt-2">Note: {{ $c->review_note }}</p>@endif
                        </div>
                        @if($status === 'submitted')
                            <div class="flex gap-2">
                                <form method="POST" action="{{ route('readiness.check.review', [$programme, $c]) }}">@csrf<input type="hidden" name="decision" value="confirm"><button class="btn btn-primary text-sm">✅ Confirm</button></form>
                                <button type="button" class="btn btn-secondary text-sm" @click="back = !back">Send back</button>
                            </div>
                        @endif
                    </div>
                    <form x-show="back" x-cloak method="POST" action="{{ route('readiness.check.review', [$programme, $c]) }}" class="mt-3 flex gap-2">
                        @csrf<input type="hidden" name="decision" value="return">
                        <input name="review_note" class="{{ $input }}" required maxlength="1000" placeholder="What's missing?">
                        <button class="btn btn-secondary text-sm">Send</button>
                    </form>
                </div>
            @endforeach
        </div>
    @empty
        <div class="card p-6 text-dark-400">Nothing submitted yet.</div>
    @endforelse
</div>
@endsection
