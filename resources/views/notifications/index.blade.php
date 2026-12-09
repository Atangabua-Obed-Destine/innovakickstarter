@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <h1 class="text-2xl font-bold text-white">Notifications</h1>

    @if($messages->isNotEmpty())
        <div class="card p-5">
            <h2 class="text-white font-semibold mb-3">💬 Messages from the team</h2>
            @foreach($messages as $r)
                @php $a = $r->announcement; @endphp
                @continue(!$a)
                <div class="py-3 border-b border-dark-700/60 last:border-0" x-data="{ more: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <button type="button" class="text-left text-white font-medium hover:text-primary-400" @click="more = !more">{{ $a->kind !== 'message' ? '⚠️ ' : '' }}{{ $a->title }}</button>
                        <span class="text-xs text-dark-500">{{ $a->created_at->format('j M Y') }}{{ $r->acknowledged_at ? '' : ' · not confirmed yet' }}</span>
                    </div>
                    <div x-show="more" x-cloak class="mt-2 text-sm text-dark-200 whitespace-pre-line">{{ $a->body }}@if($a->action_url)

<a href="{{ $a->action_url }}" class="text-primary-400">{{ $a->action_label ?: 'Open' }} →</a>@endif</div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="card p-5">
        <h2 class="text-white font-semibold mb-3">🔔 All notifications</h2>
        @forelse($notifications as $n)
            <div class="py-3 border-b border-dark-700/60 last:border-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-white text-sm font-medium">{{ $n->title }}</p>
                    <span class="text-xs text-dark-500">{{ $n->created_at->diffForHumans() }}</span>
                </div>
                @if($n->message)<p class="text-sm text-dark-300 mt-1">{{ $n->message }}</p>@endif
                @if($n->action_url)<a href="{{ $n->action_url }}" class="text-xs text-primary-400 hover:text-primary-300">{{ $n->action_text ?: 'Open' }} →</a>@endif
            </div>
        @empty
            <p class="text-dark-400 text-sm">You're all caught up.</p>
        @endforelse
        <div class="mt-3">{{ $notifications->links() }}</div>
    </div>
</div>
@endsection
