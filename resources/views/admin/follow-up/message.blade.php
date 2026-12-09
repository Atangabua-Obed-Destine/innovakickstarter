@extends('layouts.app')

@section('title', 'Message: ' . $a->title)

@section('content')
<div class="space-y-6">
    <nav class="text-sm text-dark-400"><a href="{{ route('admin.follow-up.index', ['tab' => 'messages']) }}" class="hover:text-white">Follow-up › Messages</a></nav>

    <div class="card p-6">
        <p class="text-dark-500 text-xs">{{ $a->created_at->format('j M Y, H:i') }} · {{ $a->audience_label }} · by {{ $a->sender?->name ?? 'team' }}</p>
        <h1 class="text-xl font-bold text-white mt-1">{{ $a->kind !== 'message' ? '⚠️ ' : '' }}{{ $a->title }}</h1>
        <p class="text-dark-200 mt-3 whitespace-pre-line">{{ $a->body }}</p>
        @if($a->action_url)<p class="mt-3 text-sm"><a href="{{ $a->action_url }}" class="text-primary-400" target="_blank" rel="noopener">{{ $a->action_label ?: 'Open' }} → {{ $a->action_url }}</a></p>@endif
    </div>

    <div class="grid grid-cols-3 gap-4">
        <div class="card p-4 text-center"><p class="text-2xl font-bold text-white">{{ $receipts['total'] }}</p><p class="text-dark-400 text-xs">sent to</p></div>
        <div class="card p-4 text-center"><p class="text-2xl font-bold text-amber-400">{{ $receipts['seen'] }}</p><p class="text-dark-400 text-xs">have seen it</p></div>
        <div class="card p-4 text-center"><p class="text-2xl font-bold text-green-400">{{ $receipts['acknowledged'] }}</p><p class="text-dark-400 text-xs">pressed "I've read this"</p></div>
    </div>

    <div class="card p-5">
        <h3 class="text-white font-semibold mb-3">Who has read it</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-dark-400 text-left"><tr><th class="py-2 pr-3 font-medium">Fellow</th><th class="py-2 pr-3 font-medium">Seen</th><th class="py-2 font-medium">Read</th></tr></thead>
                <tbody class="divide-y divide-dark-700/60">
                    @foreach($receipts['rows'] as $r)
                        <tr>
                            <td class="py-2 pr-3"><a href="{{ route('admin.fellows.show', $r->user_id) }}" class="text-dark-200 hover:text-primary-400">{{ $r->user?->name ?? 'Deleted user' }}</a></td>
                            <td class="py-2 pr-3 text-dark-400 text-xs">{{ $r->seen_at ? $r->seen_at->format('j M, H:i') : '—' }}</td>
                            <td class="py-2 text-xs {{ $r->acknowledged_at ? 'text-green-400' : 'text-amber-400' }}">{{ $r->acknowledged_at ? '✓ ' . $r->acknowledged_at->format('j M, H:i') : 'Not yet' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
